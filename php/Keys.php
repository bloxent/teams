<?php

declare(strict_types=1);

namespace Teams;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;

/**
 * A key is 256 bits of chance. Only its SHA-256 is stored, so nobody can read it out of the database or a backup of it. A slow hash is for words people
 * think of; here there is nothing to guess.
 */
final class Keys
{
    public static function make(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function hash(string $key): string
    {
        return hash('sha256', $key);
    }

    /** The key behind a link, if it still opens something. A wrong one, an old one and one that is over all look the same from outside. */
    public static function find(string $key): ?object
    {
        if (! Options::get('keys') || preg_match('/^[\w-]{43}$/D', $key) !== 1) {
            return null;
        }

        return DB::table('teams_keys as k')->join('teams_owners as o', 'o.user_id', '=', 'k.owner_id')->where('k.hash', self::hash($key))->whereNull('k.ended_at')->whereNull('o.stopped_at')
            ->where('k.ends_at', '>', time())->first(['k.*']);
    }

    /** The open keys of a server, also those of a group it is in. */
    public static function on(Server $server): Builder
    {
        return DB::table('teams_keys as k')->leftJoin('teams_groups as g', 'g.id', '=', 'k.group_id')->whereNull('k.ended_at')->where('k.ends_at', '>', time())
            ->where(fn (Builder $any) => $any->where('k.server_id', $server->id)
                ->orWhere(fn (Builder $every) => $every->where('g.every', true)->where('g.owner_id', $server->owner_id))
                ->orWhereExists(fn (Builder $place) => $place->from('teams_places as s')->whereColumn('s.group_id', 'g.id')->where('s.server_id', $server->id)));
    }
}
