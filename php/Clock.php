<?php

declare(strict_types=1);

namespace Teams;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\User;
use Throwable;

/** What ends, ends by itself. Once a minute from the scheduler, and before any answer about servers as soon as something is due. */
final class Clock
{
    /** One small question to our own tables, before anything starts. */
    public static function waits(): bool
    {
        try {
            $now = time();

            return self::due() || Options::get('rested') || self::shut()->exists()
                || DB::table('teams_todo')->where('try_at', '<=', $now)->exists()
                || DB::table('teams_people')->whereNull('told_at')->where('until', '<=', $now + 3 * 86400)->exists()
                || (now()->format('H:i') === '03:41' && Cache::add('teams:night', 1, 3600));
        } catch (Throwable) {
            // The tables are not there yet, or not any more.
            return false;
        }
    }

    /** What a plan of the server stood against, a few minutes later. Plans does not say when it opens something. */
    private static function shut(): Builder
    {
        return DB::table('teams_held')->whereIn('trouble', ['closed', 'full'])->where('looked_at', '<=', time() - 300)->orderBy('looked_at');
    }

    public static function due(): bool
    {
        $now = time();

        return DB::table('teams_keys')->whereNull('ended_at')->where('ends_at', '<=', $now)->exists()
            || DB::table('teams_people')->where('until', '<=', $now)->exists()
            || DB::table('teams_held')->where('ends_at', '<=', $now)->exists();
    }

    public static function minute(): void
    {
        if (Options::get('rested')) {
            Todo::passing();
            Options::save(['rested' => false]);
        }
        self::end();
        self::soon();
        Todo::add(self::shut()->limit(500)->get(['server_id', 'user_id'])->map(fn (object $one): array => [(int) $one->server_id, (int) $one->user_id]));
        now()->format('H:i') === '03:41' && self::night();
        Engine::run(8);
    }

    /** Between the end and the next minute nobody gets in either: asked before the panel looks at a server. */
    public static function before(): void
    {
        if (self::due()) {
            self::end();
            Engine::run(2);
        }
    }

    public static function end(): void
    {
        $now = time();
        foreach (DB::table('teams_keys')->whereNull('ended_at')->where('ends_at', '<=', $now)->limit(200)->get() as $key) {
            DB::transaction(function () use ($key, $now): void {
                Todo::key((int) $key->id, null, true);
                // Two at the same moment: one of them says it.
                if (DB::table('teams_keys')->where('id', $key->id)->whereNull('ended_at')->where('ends_at', '<=', $now)->update(['ended_at' => $now]) === 1) {
                    Log::add((int) $key->owner_id, null, 'key_over', ['key' => $key->name]);
                    Log::key('over', $key, null);
                    (int) $key->used > 0 && DB::afterCommit(fn () => Tell::over((int) $key->owner_id, (string) $key->name));
                }
            });
        }
        foreach (DB::table('teams_people as p')->join('teams_teams as t', 't.id', '=', 'p.team_id')->where('p.until', '<=', $now)->limit(200)->get(['p.id as row', 'p.user_id', 't.*']) as $one) {
            DB::transaction(function () use ($one, $now): void {
                Todo::team((int) $one->id, null, true, (int) $one->user_id);
                if (DB::table('teams_people')->where('id', $one->row)->where('until', '<=', $now)->delete() === 1) {
                    $one->solo && DB::table('teams_teams')->where('id', $one->id)->delete();
                    Log::add((int) $one->owner_id, null, 'over', ['who' => DB::table('users')->where('id', $one->user_id)->value('username') ?? '?', 'team' => $one->solo ? null : $one->name]);
                    DB::afterCommit(fn () => Tell::out((int) $one->user_id, $one));
                }
            });
        }
        // Anything else with an end that is over, whatever the reason.
        Todo::add(DB::table('teams_held')->where('ends_at', '<=', $now)->limit(1000)->get(['server_id', 'user_id'])->map(fn (object $one): array => [(int) $one->server_id, (int) $one->user_id]), takes: true);
    }

    /** A word before the end: three days, and for a short time when a quarter of it is left. */
    private static function soon(): void
    {
        $now = time();
        foreach (DB::table('teams_people as p')->join('teams_teams as t', 't.id', '=', 'p.team_id')->whereNull('p.told_at')->where('p.until', '<=', $now + 3 * 86400)->limit(200)->get(['p.id as row', 'p.user_id', 'p.until', 'p.added_at', 't.*']) as $one) {
            if ($one->until - $now > min(3 * 86400, ($one->until - $one->added_at) / 4)) {
                continue;
            }
            DB::table('teams_people')->where('id', $one->row)->whereNull('told_at')->update(['told_at' => $now]) === 1 && Tell::soon((int) $one->user_id, $one, (int) $one->until);
        }
    }

    /** Once a night: what was missed is found, what is old goes. */
    public static function night(): void
    {
        $now = time();
        foreach (DB::table('teams_owners')->pluck('user_id') as $owner) {
            if (! User::query()->whereKey($owner)->exists()) {
                self::gone((int) $owner);

                continue;
            }
            Todo::add(Todo::reach((int) $owner)->filter(fn (array $pair): bool => ! DB::table('teams_held')->where(['server_id' => $pair[0], 'user_id' => $pair[1]])->exists()));
        }
        Todo::add(DB::table('teams_held')->orderBy('looked_at')->limit(3000)->get(['server_id', 'user_id'])->map(fn (object $one): array => [(int) $one->server_id, (int) $one->user_id]));
        DB::table('teams_places')->whereNotExists(fn ($query) => $query->from('servers')->whereColumn('servers.id', 'teams_places.server_id'))->delete();
        DB::table('teams_log')->where('at', '<', $now - (int) Options::get('keep') * 86400)->delete();
        DB::table('teams_keys')->where('ended_at', '<', $now - 90 * 86400)->delete();
        DB::table('teams_guests')->whereNotExists(fn ($query) => $query->from('teams_keys')->whereColumn('teams_keys.id', 'teams_guests.key_id'))->delete();
    }

    /** The owner of a map is gone, and with them everything it gave. */
    public static function gone(int $owner): void
    {
        Todo::owner($owner, null, true);
        $of = fn (string $table) => DB::table("teams_$table")->where('owner_id', $owner)->select('id');
        DB::table('teams_guests')->whereIn('key_id', $of('keys'))->delete();
        DB::table('teams_lines')->whereIn('team_id', $of('teams'))->delete();
        DB::table('teams_people')->whereIn('team_id', $of('teams'))->delete();
        DB::table('teams_places')->whereIn('group_id', $of('groups'))->delete();
        foreach (['keys', 'teams', 'groups', 'owners'] as $table) {
            DB::table("teams_$table")->where($table === 'owners' ? 'user_id' : 'owner_id', $owner)->delete();
        }
    }
}
