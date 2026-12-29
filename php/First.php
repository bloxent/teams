<?php

declare(strict_types=1);

namespace Teams;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Rows;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Symfony\Component\HttpFoundation\Response;

/** A change that reaches hundreds of servers is worked off in the queue. For the one who asks now it is done first, so that nothing opens that was already taken away. */
final class First
{
    /** @var list<int> left out of the list of the one who asks */
    private static array $lost = [];

    private static int $who = 0;

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            return $next($request);
        }
        $server = $request->route('server');
        // A list of servers: hundreds of them can not be worked off while somebody waits, so what is lost is left out of it.
        if ($server === null && $request->isMethodSafe() && ! $user->root_admin) {
            self::$lost = rescue(static fn (): array => self::marked($user->id)->where('takes', true)->pluck('server_id')->all(), []);
        } else {
            rescue(static fn () => self::of($user->id, $server));
        }
        if (self::$lost !== [] && ! Server::hasGlobalScope(self::class)) {
            Server::addGlobalScope(self::class, static function (Builder $servers): void {
                self::$lost === [] || $servers->where(static fn (Builder $any) => $any->whereNotIn('servers.id', self::$lost)->orWhere('servers.owner_id', self::$who));
            });
        }
        self::$who = $user->id;
        try {
            return $next($request);
        } finally {
            self::$lost = [];
        }
    }

    /** The node asks with "name.server" in the place of a name. */
    public static function sftp(string $login): void
    {
        $at = strrpos($login, '.');
        if ($at !== false && DB::table('teams_todo')->exists()) {
            $user = User::query()->where('username', substr($login, 0, $at))->value('id');
            $user === null || self::of((int) $user, substr($login, $at + 1));
        }
    }

    private static function marked(int $user): Rows
    {
        return DB::table('teams_todo')->where('user_id', $user);
    }

    /** One server, or a few of all that this person has lost. */
    private static function of(int $user, mixed $server): void
    {
        $rows = self::marked($user)->where('try_at', '<=', time());
        if (! (clone $rows)->exists()) {
            return;
        }
        if ($server === null) {
            Engine::run(3, rows: $rows->where('takes', true));

            return;
        }
        $id = $server instanceof Server ? $server->id : DB::table('servers')->where('uuid', (string) $server)->orWhere('uuidShort', (string) $server)->value('id');
        Engine::run(10, rows: $rows->where('server_id', $id));
    }
}
