<?php

declare(strict_types=1);

namespace Teams;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which people on which servers have to be looked at after a change. One mark too many does no harm: Engine works out each of them from the beginning.
 * What takes something away is marked before the change as well, when the way from the person to the server can still be seen.
 */
final class Todo
{
    /** @param iterable<array{0: int, 1: int}> $pairs server and person */
    public static function add(iterable $pairs, ?int $actor = null, bool $takes = false): void
    {
        $rows = [];
        foreach ($pairs as [$server, $user]) {
            $rows["$server-$user"] = ['server_id' => $server, 'user_id' => $user, 'actor_id' => $actor, 'takes' => $takes, 'turn' => 1, 'tries' => 0, 'try_at' => time()];
        }
        foreach (array_chunk(array_values($rows), 500) as $some) {
            // What takes something away stays marked as that until it is done.
            // "turn" tells one who is just working on it that there is something new.
            DB::table('teams_todo')->upsert($some, ['server_id', 'user_id'], [...($takes ? ['takes'] : []), 'actor_id', 'tries', 'try_at', 'turn' => DB::raw('turn + 1')]);
        }
    }

    /** Everybody in a team, on every server it reaches. */
    public static function team(int $team, ?int $actor, bool $takes = false, ?int $user = null): void
    {
        $people = $user === null ? DB::table('teams_people')->where('team_id', $team)->pluck('user_id')->all() : [$user];
        $servers = DB::table('teams_lines')->where('team_id', $team)->pluck('group_id')->flatMap(self::servers(...))->unique();
        self::add(self::cross($servers, $people), $actor, $takes);
    }

    /** Everybody who reaches a group. @param list<int>|null $only these servers of it */
    public static function group(int $group, ?int $actor, bool $takes = false, ?array $only = null): void
    {
        self::add(self::cross($only ?? self::servers($group), self::people($group)), $actor, $takes);
    }

    public static function line(int $team, int $group, ?int $actor, bool $takes = false): void
    {
        self::add(self::cross(self::servers($group), DB::table('teams_people')->where('team_id', $team)->pluck('user_id')), $actor, $takes);
    }

    public static function key(int $key, ?int $actor, bool $takes = false, ?int $user = null): void
    {
        $row = DB::table('teams_keys')->where('id', $key)->first(['group_id', 'server_id']);
        if ($row === null) {
            return;
        }
        $people = $user === null ? DB::table('teams_guests')->where('key_id', $key)->whereNull('gone_at')->pluck('user_id')->all() : [$user];
        self::add(self::cross($row->server_id !== null ? [(int) $row->server_id] : self::servers((int) $row->group_id), $people), $actor, $takes);
    }

    /** Everybody who has something from here on a server, or could have. */
    public static function server(int $server, ?int $actor = null, bool $takes = false): void
    {
        $owner = (int) DB::table('servers')->where('id', $server)->value('owner_id');
        $groups = DB::table('teams_places')->where('server_id', $server)->pluck('group_id')
            ->merge(DB::table('teams_groups')->where(['owner_id' => $owner, 'every' => true])->pluck('id'))->unique();
        $people = DB::table('teams_held')->where('server_id', $server)->pluck('user_id')
            ->merge($groups->flatMap(fn (mixed $group): Collection => self::people((int) $group)))
            ->merge(DB::table('teams_guests as p')->join('teams_keys as k', 'k.id', '=', 'p.key_id')->where('k.server_id', $server)->whereNull('p.gone_at')->pluck('p.user_id'))->unique();
        self::add(self::cross([$server], $people), $actor, $takes);
    }

    /** Everything the map of a person gives. @param int|null $server only there */
    public static function owner(int $owner, ?int $actor = null, bool $takes = false, ?int $server = null): void
    {
        self::add(self::reach($owner)->filter(fn (array $pair): bool => $server === null || $pair[0] === $server), $actor, $takes);
    }

    /** Everything one person has from here. */
    public static function person(int $user, ?int $actor = null): void
    {
        foreach (DB::table('teams_people')->where('user_id', $user)->pluck('team_id') as $team) {
            self::team((int) $team, $actor, user: $user);
        }
        foreach (DB::table('teams_guests')->where('user_id', $user)->whereNull('gone_at')->pluck('key_id') as $key) {
            self::key((int) $key, $actor, user: $user);
        }
        self::add(DB::table('teams_held')->where('user_id', $user)->pluck('server_id')->map(fn (mixed $server): array => [(int) $server, $user]), $actor);
    }

    /** What ends by itself, for the time while Teams is switched off. */
    public static function passing(): void
    {
        foreach (DB::table('teams_people')->whereNotNull('until')->get(['team_id', 'user_id']) as $one) {
            self::team((int) $one->team_id, null, true, (int) $one->user_id);
        }
        foreach (DB::table('teams_keys')->whereNull('ended_at')->pluck('id') as $key) {
            self::key((int) $key, null, true);
        }
        self::add(DB::table('teams_held')->whereNotNull('ends_at')->get(['server_id', 'user_id'])->map(fn (object $one): array => [(int) $one->server_id, (int) $one->user_id]), takes: true);
    }

    /** Every pair a map reaches. @return Collection<int, array{0: int, 1: int}> */
    public static function reach(int $owner): Collection
    {
        $pairs = collect();
        foreach (DB::table('teams_groups')->where('owner_id', $owner)->pluck('id') as $group) {
            $pairs = $pairs->concat(self::cross(self::servers((int) $group), self::people((int) $group)));
        }
        foreach (DB::table('teams_guests as p')->join('teams_keys as k', 'k.id', '=', 'p.key_id')->where('k.owner_id', $owner)->whereNotNull('k.server_id')->whereNull('p.gone_at')->whereNull('k.ended_at')->get(['k.server_id', 'p.user_id']) as $one) {
            $pairs->push([(int) $one->server_id, (int) $one->user_id]);
        }

        return $pairs->unique(fn (array $pair): string => implode('-', $pair))->values();
    }

    /** @return list<int> the servers of a group, as they are now */
    public static function servers(int $group): array
    {
        $row = DB::table('teams_groups')->where('id', $group)->first(['every', 'owner_id']);
        if ($row === null) {
            return [];
        }
        $servers = $row->every ? DB::table('servers')->where('owner_id', $row->owner_id)->pluck('id') : collect();

        return $servers->merge(DB::table('teams_places')->where('group_id', $group)->pluck('server_id'))->map(intval(...))->unique()->values()->all();
    }

    /** @return Collection<int, int> */
    private static function people(int $group): Collection
    {
        return DB::table('teams_people as p')->join('teams_lines as l', 'l.team_id', '=', 'p.team_id')->where('l.group_id', $group)->pluck('p.user_id')
            ->merge(DB::table('teams_guests as p')->join('teams_keys as k', 'k.id', '=', 'p.key_id')->where('k.group_id', $group)->whereNull('k.ended_at')->whereNull('p.gone_at')->pluck('p.user_id'))
            ->map(intval(...))->unique()->values();
    }

    /**
     * @param  iterable<int>  $servers
     * @param  iterable<int>  $people
     * @return list<array{0: int, 1: int}>
     */
    private static function cross(iterable $servers, iterable $people): array
    {
        $pairs = [];
        foreach ($servers as $server) {
            foreach ($people as $user) {
                $pairs[] = [(int) $server, (int) $user];
            }
        }

        return $pairs;
    }
}
