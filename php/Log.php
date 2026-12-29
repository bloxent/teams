<?php

declare(strict_types=1);

namespace Teams;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** Who gave what to whom. Never a key in it, only the name of its card. */
final class Log
{
    /** @param array<string, mixed> $facts */
    public static function add(int $owner, ?User $actor, string $what, array $facts = []): void
    {
        DB::table('teams_log')->insert([
            'owner_id' => $owner, 'actor_id' => $actor?->id, 'actor' => $actor?->username, 'what' => $what,
            'facts' => json_encode($facts, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'at' => time(),
        ]);
    }

    /**
     * A key also stands in the panel's activity log of its servers: made, used, ended by somebody, over. The extension Hooks is told
     * as well.
     *
     * @param  object  $key  a row of teams_keys
     */
    public static function key(string $kind, object $key, ?User $actor, ?User $guest = null): void
    {
        rescue(function () use ($kind, $key, $actor, $guest): void {
            $servers = Server::query()->whereKey(array_slice($key->server_id !== null ? [(int) $key->server_id] : Todo::servers((int) $key->group_id), 0, 50))->get()->all();
            if ($servers === []) {
                return;
            }
            $about = ['key' => $key->name] + ($guest === null ? [] : ['user' => $guest->username]);
            foreach ($servers as $server) {
                Hooked::tell("teams:key.$kind", $server, $about);
            }
            $entry = Activity::event("server:teams.key-$kind")->subject(...$servers)->property($about);
            ($actor === null ? $entry->anonymous() : $entry->actor($actor))->log();
        });
    }

    /**
     * Newest first, forty at a time.
     *
     * @param  int|null  $owner  null: of everybody, for administrators
     * @return array{rows: list<array<string, mixed>>, more: int|null}
     */
    public static function read(?int $owner, ?int $before = null, ?string $about = null): array
    {
        $rows = DB::table('teams_log')->when($owner !== null, fn ($query) => $query->where('owner_id', $owner))->when($before !== null, fn ($query) => $query->where('id', '<', $before))
            ->when($about !== null, fn ($query) => $query->where(fn ($any) => $any->where('actor', $about)->orWhereJsonContains('facts->who', $about)))
            ->orderByDesc('id')->limit(41)->get();
        $owners = $owner !== null ? collect() : DB::table('users')->whereIn('id', $rows->pluck('owner_id')->unique())->pluck('username', 'id');

        return [
            'rows' => $rows->take(40)->map(fn (object $row): array => ['id' => (int) $row->id, 'at' => (int) $row->at, 'actor' => $row->actor, 'what' => $row->what, 'facts' => json_decode($row->facts, true)]
                + ($owner === null ? ['owner' => $owners[$row->owner_id] ?? null] : []))->values()->all(),
            'more' => $rows->count() > 40 ? (int) $rows[39]->id : null,
        ];
    }
}
