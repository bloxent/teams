<?php

declare(strict_types=1);

namespace Teams;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Contracts\Users\CreatesUsers;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** Somebody with a key in their hand. */
final class Guest
{
    /**
     * What the card says. Before the sign-in only its name, who gives it and until when.
     *
     * @return array<string, mixed>
     */
    public static function look(string $key, ?User $user): array
    {
        $row = Keys::find($key) ?? throw new Refused('key');
        $card = ['name' => $row->name, 'by' => (string) DB::table('users')->where('id', $row->owner_id)->value('username'), 'ends_at' => (int) $row->ends_at, 'now' => time()];
        if ($user === null) {
            return $card + ['accounts' => (bool) Options::get('accounts') && (int) $row->used < (int) $row->uses];
        }
        $in = DB::table('teams_guests')->where(['key_id' => $row->id, 'user_id' => $user->id])->first();
        $servers = Server::query()->withoutEagerLoads()->whereKey(self::servers($row))->orderBy('name')->get(['id', 'uuidShort', 'name', 'owner_id']);

        return $card + [
            'rights' => array_values(array_diff(Held::rights($row->rights), Rights::NEVER_FOR_GUESTS)),
            'servers' => $servers->take(12)->pluck('name')->all(), 'count' => $servers->count(),
            'state' => match (true) {
                (int) $row->owner_id === $user->id => 'yours',
                $in !== null && $in->gone_at !== null => 'out',
                $in !== null => 'in',
                (int) $row->used >= (int) $row->uses => 'full',
                $servers->isEmpty() => 'empty',
                $user->root_admin || $servers->every(fn (Server $server): bool => $server->owner_id === $user->id) => 'has',
                default => 'open',
            },
        ];
    }

    /** @return string|null the server to go to, if it is only one */
    public static function enter(string $key, User $user): ?string
    {
        $owner = (Keys::find($key) ?? throw new Refused('key'))->owner_id;
        $servers = DB::transaction(function () use ($key, $owner, $user): array {
            // The map stands still: two people with the last use are two in a row. Nothing may be asked before this, see Change::hold().
            DB::table('teams_owners')->where('user_id', $owner)->lockForUpdate()->first();
            $row = Keys::find($key) ?? throw new Refused('key');
            $state = self::look($key, $user)['state'];
            $servers = self::servers($row);
            if ($state === 'in') {
                return $servers;
            }
            if ($state !== 'open') {
                throw new Refused("key_$state");
            }
            DB::table('teams_guests')->insert(['key_id' => $row->id, 'user_id' => $user->id, 'came_at' => time()]);
            DB::table('teams_keys')->where('id', $row->id)->increment('used');
            // The panel's log says who let them in: whoever made the key.
            Todo::key((int) $row->id, (int) $row->owner_id, user: $user->id);
            Log::add((int) $row->owner_id, $user, 'guest', ['who' => $user->username, 'key' => $row->name]);
            Log::key('used', $row, $user, $user);
            DB::afterCommit(fn () => Tell::used((int) $row->owner_id, $user, (string) $row->name));

            return $servers;
        }, 3);
        Engine::run();

        return count($servers) === 1 ? (string) Server::query()->withoutEagerLoads()->whereKey($servers[0])->value('uuidShort') : null;
    }

    /** An account for somebody who has a key and none yet. The panel sends them its letter to choose a password; the key works after that, at the sign-in. */
    public static function join(string $key, string $email): void
    {
        $row = Keys::find($key) ?? throw new Refused('key');
        if (! Options::get('accounts') || (int) $row->used >= (int) $row->uses) {
            throw new Refused('key');
        }
        // Whether there is one already is not said.
        if (! User::query()->where('email', $email)->exists()) {
            self::account($email);
            Log::add((int) $row->owner_id, null, 'account', ['key' => $row->name]);
        }
    }

    /** As the panel makes one for its own page "Users". */
    public static function account(string $email): User
    {
        $name = mb_ltrim((string) preg_replace('/[^\w.-]+/', '', Str::ascii((string) strtok($email, '@'))), '_.-');

        return app(CreatesUsers::class)->create(['email' => $email, 'username' => mb_substr($name, 0, 60).Str::lower(Str::random(4)), 'name_first' => 'Server', 'name_last' => 'Subuser', 'root_admin' => false]);
    }

    /** Only those where the owner of the map still has something to say. @return list<int> */
    private static function servers(object $key): array
    {
        $owner = User::query()->find($key->owner_id);
        $all = $key->server_id !== null ? [(int) $key->server_id] : Todo::servers((int) $key->group_id);

        return $owner === null ? [] : Authority::servers($owner)->whereKey($all)->pluck('id')->map(intval(...))->all();
    }
}
