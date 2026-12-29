<?php

declare(strict_types=1);

namespace Teams;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionRepository;

/** What the pages show. Only reads. */
final class Page
{
    /** Most of the servers of a group are sent by name only so far; the number is always the whole one. */
    private const int NAMES = 300;

    /** @return array<string, mixed> */
    public static function map(User $owner, User $reader): array
    {
        $row = DB::table('teams_owners')->where('user_id', $owner->id)->first();
        $sorted = fn (Collection $rows): Collection => $rows->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
        $groups = $sorted(DB::table('teams_groups')->where('owner_id', $owner->id)->get());
        // People who stand alone come after the teams.
        $teams = $sorted(DB::table('teams_teams')->where('owner_id', $owner->id)->get())->sortBy('solo')->values();
        $keys = DB::table('teams_keys')->where('owner_id', $owner->id)->orderByRaw('ended_at is not null')->orderByDesc('id')->limit(100)->get();
        $in = $groups->mapWithKeys(fn (object $group): array => [(int) $group->id => Todo::servers((int) $group->id)]);
        $all = $in->flatten()->merge($keys->pluck('server_id')->filter())->map(intval(...))->unique()->values();
        $servers = self::servers($all->all());
        // Where the owner of the map has nothing to pass on any more. The server stays in its group and gives nothing.
        $may = $owner->root_admin ? $all : Authority::servers($owner)->whereKey($all)->pluck('id');
        $people = DB::table('teams_people')->whereIn('team_id', $teams->pluck('id'))->orderByDesc('leads')->orderBy('id')->get();
        $guests = DB::table('teams_guests')->whereIn('key_id', $keys->pluck('id'))->orderBy('id')->get();
        $users = self::users($people->pluck('user_id')->merge($guests->pluck('user_id')));

        return [
            'owner' => ['id' => $owner->id, 'username' => $owner->username, 'admin' => $owner->root_admin],
            'own' => $owner->id === $reader->id, 'admin' => $reader->root_admin,
            'open' => $row !== null || Options::get('who') === 'all' || $reader->root_admin,
            'stopped' => $row?->stopped_at !== null,
            'some' => $owner->root_admin || Authority::servers($owner)->exists(),
            'options' => ['keys' => (bool) Options::get('keys'), 'key_days' => (int) Options::get('key_days'), 'key_uses' => (int) Options::get('key_uses')],
            'rights' => Rights::groups(), 'may' => self::may($owner), 'never' => Rights::NEVER_FOR_GUESTS,
            'groups' => $groups->map(fn (object $group): array => [
                'id' => (int) $group->id, 'name' => $group->name, 'every' => (bool) $group->every, 'count' => count($in[$group->id]),
                'servers' => collect($in[$group->id])->map(fn (int $id): ?array => isset($servers[$id]) ? $servers[$id] + ['asleep' => ! $may->contains($id)] : null)->filter()->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->take(self::NAMES)->values()->all(),
            ])->all(),
            'teams' => $teams->map(fn (object $team): array => [
                'id' => (int) $team->id, 'name' => $team->name, 'solo' => (bool) $team->solo,
                'people' => $people->where('team_id', $team->id)->filter(fn (object $one): bool => isset($users[$one->user_id]))
                    ->map(fn (object $one): array => $users[$one->user_id] + ['leads' => (bool) $one->leads, 'until' => self::int($one->until)])->values()->all(),
            ])->all(),
            'lines' => DB::table('teams_lines')->whereIn('team_id', $teams->pluck('id'))->orderBy('id')->get()
                ->map(fn (object $line): array => ['team' => (int) $line->team_id, 'group' => (int) $line->group_id, 'rights' => Held::rights($line->rights), 'version' => (int) $line->version])->all(),
            'keys' => $keys->map(fn (object $key): array => [
                'id' => (int) $key->id, 'name' => $key->name, 'group' => self::int($key->group_id), 'server' => $key->server_id === null ? null : ($servers[(int) $key->server_id] ?? null),
                'rights' => Held::rights($key->rights), 'uses' => (int) $key->uses, 'used' => (int) $key->used, 'made_at' => (int) $key->made_at,
                'ends_at' => (int) $key->ends_at, 'ended_at' => self::int($key->ended_at) ?? ($key->ends_at <= time() ? (int) $key->ends_at : null),
                'guests' => $guests->where('key_id', $key->id)->filter(fn (object $one): bool => isset($users[$one->user_id]))
                    ->map(fn (object $one): array => $users[$one->user_id] + ['came_at' => (int) $one->came_at, 'gone_at' => self::int($one->gone_at)])->values()->all(),
            ])->all(),
            'notes' => self::notes($all, $users, $servers), 'left' => self::left($owner->id), 'now' => time(),
        ];
    }

    /** What one server gets from here, for whoever may see the people there. @return list<array<string, mixed>> */
    public static function server(Server $server, User $reader): array
    {
        $owners = [];

        return DB::table('teams_held')->where('server_id', $server->id)->orderBy('id')->limit(500)->get()->map(function (object $row) use ($server, $reader, &$owners): ?array {
            $user = User::query()->find($row->user_id);
            if ($user === null) {
                return null;
            }
            $held = Held::read($row);
            $from = array_map(function (array $one) use ($reader, &$owners): array {
                $owners[$one['owner']] ??= (string) DB::table('users')->where('id', $one['owner'])->value('username');

                return ['kind' => $one['kind'], 'name' => $one['name'], 'by' => $owners[$one['owner']], 'rights' => count(array_diff($one['rights'], [Rights::SEE])), 'until' => $one['until'],
                    'map' => $one['owner'] === $reader->id || $reader->root_admin ? $one['owner'] : null];
            }, Want::of($user, $server)->from);

            return $from === [] ? null : ['uuid' => $user->uuid, 'username' => $user->username, 'from' => $from, 'off' => count($held['off']), 'out' => $held['out'], 'hand' => $held['stood'] || array_diff($held['hand'], [Rights::SEE]) !== []];
        })->filter()->values()->all();
    }

    /** What others gave me. @return array<string, mixed> */
    public static function mine(User $user): array
    {
        $now = time();
        $teams = DB::table('teams_people as p')->join('teams_teams as t', 't.id', '=', 'p.team_id')->join('teams_owners as o', 'o.user_id', '=', 't.owner_id')
            ->where('p.user_id', $user->id)->where(fn ($time) => $time->whereNull('p.until')->orWhere('p.until', '>', $now))->orderBy('t.id')
            ->get(['t.id', 't.name', 't.solo', 't.owner_id', 'p.leads', 'p.until', 'o.stopped_at']);
        $keys = DB::table('teams_guests as p')->join('teams_keys as k', 'k.id', '=', 'p.key_id')->where('p.user_id', $user->id)->whereNull('p.gone_at')->whereNull('k.ended_at')->where('k.ends_at', '>', $now)
            ->orderBy('k.id')->get(['k.id', 'k.name', 'k.owner_id', 'k.ends_at', 'k.made_at']);
        $held = DB::table('teams_held')->where('user_id', $user->id)->whereNotNull('wrote')->limit(500)->get()->filter(fn (object $row): bool => Held::rights($row->given) !== [])->keyBy('server_id');
        $owners = DB::table('users')->whereIn('id', $teams->pluck('owner_id')->merge($keys->pluck('owner_id')))->pluck('username', 'id');
        $led = DB::table('teams_people')->whereIn('team_id', $teams->where('leads', true)->pluck('id'))->orderByDesc('leads')->orderBy('id')->get();
        $users = self::users($led->pluck('user_id'));

        return [
            // The page of the panel does not know its own number, and leaving a team needs it.
            'me' => $user->id,
            'teams' => $teams->map(fn (object $one): array => [
                'id' => (int) $one->id, 'name' => $one->solo ? null : $one->name, 'by' => $owners[$one->owner_id] ?? null, 'owner' => (int) $one->owner_id, 'leads' => (bool) $one->leads,
                'until' => self::int($one->until), 'stopped' => $one->stopped_at !== null,
                'people' => $led->where('team_id', $one->id)->filter(fn (object $each): bool => isset($users[$each->user_id]))
                    ->map(fn (object $each): array => $users[$each->user_id] + ['leads' => (bool) $each->leads, 'until' => self::int($each->until)])->values()->all(),
            ])->all(),
            'keys' => $keys->map(fn (object $one): array => ['id' => (int) $one->id, 'name' => $one->name, 'by' => $owners[$one->owner_id] ?? null, 'owner' => (int) $one->owner_id, 'made_at' => (int) $one->made_at, 'ends_at' => (int) $one->ends_at])->all(),
            'servers' => Server::query()->withoutEagerLoads()->whereKey($held->keys())->orderBy('name')->get(['id', 'uuid', 'uuidShort', 'name', 'status'])->map(fn (Server $server): array => [
                'id' => $server->uuidShort, 'name' => $server->name, 'suspended' => $server->isSuspended(),
                'rights' => array_values(array_diff(Held::rights($held[$server->id]->given), [Rights::SEE])),
            ])->all(),
            'now' => $now,
        ];
    }

    /** Servers that can be put on a map. @return array{rows: list<array<string, mixed>>, more: bool} */
    public static function pick(User $owner, string $text, int $page): array
    {
        $found = Authority::servers($owner)->when($text !== '', fn ($query) => $query->where(fn ($any) => $any->where('name', 'like', '%'.addcslashes($text, '%_\\').'%')->orWhere('uuidShort', $text)))
            // Their own first: an administrator could take every server of the panel.
            ->orderByRaw('owner_id = ? desc', [$owner->id])->orderBy('name')->orderBy('id')->offset(($page - 1) * 50)->limit(51)->get(['id', 'uuid', 'uuidShort', 'name', 'status', 'owner_id']);
        $owners = DB::table('users')->whereIn('id', $found->pluck('owner_id')->unique())->pluck('username', 'id');

        return ['rows' => $found->take(50)->map(fn (Server $server): array => self::plain($server) + ['by' => $server->owner_id === $owner->id ? null : ($owners[$server->owner_id] ?? null)])->values()->all(), 'more' => $found->count() > 50];
    }

    /** Groups of servers somebody has arranged in Roost, to start from. @return list<array{name: string, servers: list<string>}> */
    public static function folders(User $owner): array
    {
        return rescue(function () use ($owner): array {
            $extensions = app(ExtensionRepository::class);
            if (! $extensions->enabled()->has('roost')) {
                return [];
            }
            $folders = $extensions->settings('roost')->forUser($owner)->get('folders', []);
            $may = Authority::servers($owner)->whereIn('uuid', collect($folders)->pluck('servers')->flatten())->pluck('uuid');

            return collect($folders)->map(fn (array $one): array => ['name' => mb_substr((string) $one['name'], 0, 60), 'servers' => $may->intersect($one['servers'])->values()->all()])
                ->filter(fn (array $one): bool => $one['servers'] !== [])->values()->all();
        }, [], false);
    }

    /** What this person may pass on at all. Null: everything. @return list<string>|null */
    private static function may(User $owner): ?array
    {
        if ($owner->root_admin || Server::query()->where('owner_id', $owner->id)->exists()) {
            return null;
        }
        $may = Authority::servers($owner)->limit(100)->get()->flatMap(fn (Server $server): array => Authority::on($owner, $server))->unique()->values()->all();

        return $may;
    }

    /**
     * Where the panel is not as the map says, and why.
     *
     * @param  Collection<int, int>  $servers
     * @param  array<int, array<string, mixed>>  $users
     * @param  array<int, array<string, mixed>>  $names
     * @return list<array<string, mixed>>
     */
    private static function notes(Collection $servers, array $users, array $names): array
    {
        return DB::table('teams_held')->whereIn('server_id', $servers)->whereIn('user_id', array_keys($users))
            ->where(fn ($any) => $any->where('out', true)->orWhere('off', '!=', '[]')->orWhereNotNull('trouble'))->orderByDesc('id')->limit(50)->get()
            ->filter(fn (object $row): bool => isset($names[$row->server_id]))
            ->map(fn (object $row): array => ['server' => $names[$row->server_id], 'user' => $users[$row->user_id], 'off' => Held::rights($row->off), 'out' => (bool) $row->out, 'trouble' => $row->trouble])->values()->all();
    }

    private static function left(int $owner): int
    {
        $people = DB::table('teams_people as p')->join('teams_teams as t', 't.id', '=', 'p.team_id')->where('t.owner_id', $owner)->pluck('p.user_id');

        return $people->isEmpty() ? 0 : DB::table('teams_todo')->whereIn('user_id', $people->unique())->count();
    }

    /** @param Collection<int, mixed> $ids @return array<int, array<string, mixed>> */
    public static function users(Collection $ids): array
    {
        return User::query()->whereKey($ids->unique())->get()->mapWithKeys(fn (User $user): array => [$user->id => ['id' => $user->id, 'uuid' => $user->uuid, 'username' => $user->username, 'email' => $user->email, 'image' => $user->avatar_url]])->all();
    }

    /** @param list<int> $ids @return array<int, array<string, mixed>> */
    private static function servers(array $ids): array
    {
        return Server::query()->withoutEagerLoads()->whereKey($ids)->get(['id', 'uuid', 'uuidShort', 'name', 'status'])->mapWithKeys(fn (Server $server): array => [$server->id => self::plain($server)])->all();
    }

    /** @return array<string, mixed> */
    private static function plain(Server $server): array
    {
        return ['key' => $server->id, 'uuid' => $server->uuid, 'id' => $server->uuidShort, 'name' => $server->name, 'suspended' => $server->isSuspended()];
    }

    private static function int(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}
