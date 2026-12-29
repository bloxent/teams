<?php

declare(strict_types=1);

namespace Teams;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** A server got another owner. What the old one gave there goes with them; the new one begins with those who were let in by hand. */
final class Moved
{
    public static function server(Server $server): void
    {
        Todo::server($server->id, takes: true);
        foreach (DB::table('teams_places as s')->join('teams_groups as g', 'g.id', '=', 's.group_id')->where('s.server_id', $server->id)->get(['g.id', 'g.name', 'g.owner_id']) as $group) {
            if (self::stays((int) $group->owner_id, $server)) {
                continue;
            }
            // Taken out of the group for good: it would otherwise give everything again if the server ever came back.
            Todo::group((int) $group->id, null, true, [$server->id]);
            DB::table('teams_places')->where(['group_id' => $group->id, 'server_id' => $server->id])->delete();
            Log::add((int) $group->owner_id, null, 'moved', ['server' => $server->name, 'group' => $group->name]);
        }
        foreach (DB::table('teams_keys')->where('server_id', $server->id)->whereNull('ended_at')->get(['id', 'name', 'owner_id']) as $key) {
            if (! self::stays((int) $key->owner_id, $server)) {
                Todo::key((int) $key->id, null, true);
                DB::table('teams_keys')->where('id', $key->id)->update(['ended_at' => time()]);
                Log::add((int) $key->owner_id, null, 'key_over', ['key' => $key->name]);
            }
        }
    }

    private static function stays(int $owner, Server $server): bool
    {
        $user = User::query()->find($owner);

        return $user !== null && Authority::on($user, $server) !== [];
    }
}
