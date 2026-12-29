<?php

declare(strict_types=1);

namespace Teams;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * What a person may pass on about a server. Asked again each time rights are written, so a map never gives more than its owner has now.
 *
 * Owners and administrators may pass on everything. Somebody who was let in by hand and may manage the people there passes on what they were given
 * by hand. What came from a team or a key can not be passed on: two people could otherwise keep each other in after both were put out.
 */
final class Authority
{
    private const array MANAGES = ['user.create', 'user.update', 'user.delete'];

    /** @return list<string> nothing at all if the person may not pass on anything there */
    public static function on(User $user, Server $server): array
    {
        if ($user->root_admin || $server->owner_id === $user->id) {
            return Rights::all();
        }
        $hand = self::hand($user->id, $server->id);

        return array_diff(self::MANAGES, $hand) === [] ? array_values(array_intersect(Rights::all(), $hand)) : [];
    }

    /** The servers somebody may put on their map. @return Builder<Server> */
    public static function servers(User $user): Builder
    {
        // The panel fetches the port of a server with it each time, which nobody here needs.
        $query = Server::query()->withoutEagerLoads();
        if ($user->root_admin) {
            return $query;
        }
        $hand = DB::table('subusers')->where('user_id', $user->id)->pluck('server_id')
            ->filter(fn (mixed $server): bool => array_diff(self::MANAGES, self::hand($user->id, (int) $server)) === [])->all();

        return $query->where(fn (Builder $any) => $any->where('owner_id', $user->id)->orWhereIn('id', $hand));
    }

    /** @return list<string> */
    private static function hand(int $user, int $server): array
    {
        $entry = DB::table('subusers')->where(['user_id' => $user, 'server_id' => $server])->value('permissions');
        if ($entry === null) {
            return [];
        }

        return Hand::read(Held::rights($entry), Held::find($server, $user), Rights::all())->hand;
    }
}
