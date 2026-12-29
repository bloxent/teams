<?php

declare(strict_types=1);

namespace Teams;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** Administrators. The panel sees to it that nobody else gets here. */
final class AdminController
{
    use Answers;

    public function show(): JsonResponse
    {
        $now = time();
        $count = fn (string $table, callable $by) => $by(DB::table($table))->pluck('n', 'owner_id');
        $groups = $count('teams_groups', fn ($query) => $query->selectRaw('owner_id, count(*) as n')->groupBy('owner_id'));
        $teams = $count('teams_teams', fn ($query) => $query->selectRaw('owner_id, count(*) as n')->groupBy('owner_id'));
        $people = $count('teams_people as p', fn ($query) => $query->join('teams_teams as t', 't.id', '=', 'p.team_id')->selectRaw('t.owner_id, count(distinct p.user_id) as n')->groupBy('t.owner_id'));
        $keys = $count('teams_keys', fn ($query) => $query->whereNull('ended_at')->where('ends_at', '>', $now)->selectRaw('owner_id, count(*) as n')->groupBy('owner_id'));
        $owners = DB::table('teams_owners as o')->join('users as u', 'u.id', '=', 'o.user_id')->orderBy('u.username')->limit(1000)->get(['u.id', 'u.uuid', 'u.username', 'o.stopped_at']);

        return new JsonResponse([
            'owners' => $owners->map(fn (object $one): array => [
                'id' => (int) $one->id, 'uuid' => $one->uuid, 'username' => $one->username, 'stopped' => $one->stopped_at !== null,
                'groups' => (int) ($groups[$one->id] ?? 0), 'teams' => (int) ($teams[$one->id] ?? 0), 'people' => (int) ($people[$one->id] ?? 0), 'keys' => (int) ($keys[$one->id] ?? 0),
            ])->all(),
            'entries' => DB::table('teams_held')->whereNotNull('wrote')->count(),
            'left' => DB::table('teams_todo')->count(), 'stuck' => DB::table('teams_todo')->where('tries', '>', 2)->count(),
            'options' => array_diff_key(Options::all(), ['rested' => 0]),
        ]);
    }

    public function log(Request $request): JsonResponse
    {
        $asked = $request->validate(['before' => ['nullable', 'integer', 'min:1'], 'who' => ['nullable', 'string', 'max:191']]);

        return new JsonResponse(Log::read(null, isset($asked['before']) ? (int) $asked['before'] : null, $asked['who'] ?? null));
    }

    /** Where a person has something from here, and from whom. */
    public function person(Request $request): JsonResponse
    {
        $name = $request->validate(['who' => ['required', 'string', 'max:191']])['who'];
        $user = User::query()->where('username', $name)->orWhere('email', $name)->first();
        if ($user === null) {
            return new JsonResponse(['user' => null, 'servers' => []]);
        }
        $owners = [];

        return new JsonResponse([
            'user' => ['id' => $user->id, 'uuid' => $user->uuid, 'username' => $user->username],
            'servers' => Server::query()->whereKey(DB::table('teams_held')->where('user_id', $user->id)->limit(200)->pluck('server_id'))->orderBy('name')->get()->map(function (Server $server) use ($user, &$owners): array {
                $held = Held::find($server->id, $user->id);

                return ['id' => $server->uuidShort, 'name' => $server->name, 'out' => $held['out'] ?? false, 'rights' => count(array_diff($held['given'] ?? [], [Rights::SEE])),
                    'from' => array_map(fn (array $one): array => ['kind' => $one['kind'], 'name' => $one['name'], 'until' => $one['until'],
                        'by' => $owners[$one['owner']] ??= (string) DB::table('users')->where('id', $one['owner'])->value('username')], Want::of($user, $server)->from)];
            })->all(),
        ]);
    }

    public function stop(Request $request, int $id): JsonResponse
    {
        $stop = $request->validate(['stop' => ['required', 'boolean:strict']])['stop'];

        return $this->done(function () use ($request, $id, $stop): void {
            $owner = DB::table('teams_owners')->where('user_id', $id)->exists() ? User::query()->find($id) : null;
            (new Change($owner ?? throw new Refused('gone'), $request->user()))->stop($stop);
            Activity::event($stop ? 'admin:teams.stop' : 'admin:teams.go')->subject($owner)->property('user', $owner->username)->log();
        });
    }

    /** Everything is compared once more. */
    public function again(): JsonResponse
    {
        return $this->done(function (): void {
            Clock::night();
            DB::table('teams_todo')->update(['try_at' => time(), 'tries' => 0]);
            Engine::run(5);
        });
    }

    public function options(Request $request): JsonResponse
    {
        $new = $request->validate([
            'who' => ['required', Rule::in(['all', 'admins'])], 'keys' => ['required', 'boolean:strict'], 'key_days' => ['required', 'integer', 'between:1,365'], 'key_uses' => ['required', 'integer', 'between:1,1000'],
            'accounts' => ['required', 'boolean:strict'], 'keep' => ['required', 'integer', 'between:7,3650'], 'removed' => ['required', Rule::in(['take', 'leave'])],
        ]);

        return $this->done(function () use ($new): void {
            $had = Options::get('keys');
            Options::save($new);
            if ($had !== $new['keys']) {
                DB::table('teams_keys')->whereNull('ended_at')->pluck('id')->each(fn (mixed $key) => Todo::key((int) $key, null, ! $new['keys']));
                Engine::run();
            }
            Activity::event('admin:teams.options')->property($new)->log();
        });
    }
}
