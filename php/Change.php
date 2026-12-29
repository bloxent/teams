<?php

declare(strict_types=1);

namespace Teams;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * Every change of a map. Each holds the map for itself, writes down what was done and marks whom it concerns, all at once or not at all.
 * After that the panel is brought to it.
 */
final readonly class Change
{
    public const int MOST_GROUPS = 60;

    public const int MOST_TEAMS = 100;

    public const int MOST_PEOPLE = 200;

    /** @param User $owner whose map it is @param User $actor who changes it */
    public function __construct(private User $owner, private User $actor) {}

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @param  bool  $others  also for somebody who does not have the map: the work itself looks what they may
     * @return T
     */
    private function hold(callable $work, bool $others = false): mixed
    {
        $others || $this->order();
        $there = DB::table('teams_owners')->where('user_id', $this->owner->id)->exists();
        if (! $there && Options::get('who') !== 'all' && ! $this->actor->root_admin) {
            throw new Refused('closed');
        }
        $done = DB::transaction(function () use ($work, $there): mixed {
            $there || DB::table('teams_owners')->insertOrIgnore(['user_id' => $this->owner->id]);
            // The lock has to come before the first ordinary question: MariaDB goes on answering those as things stood at the first of them.
            DB::table('teams_owners')->where('user_id', $this->owner->id)->lockForUpdate()->first();
            $done = $work();
            DB::table('teams_owners')->where('user_id', $this->owner->id)->increment('version');

            return $done;
        }, 3);
        Engine::run();

        return $done;
    }

    /** @param array<string, mixed> $facts */
    private function log(string $what, array $facts): void
    {
        Log::add($this->owner->id, $this->actor, $what, $facts);
    }

    // Groups

    /** @param list<string>|null $servers uuids; null leaves them as they are */
    public function group(?int $id, string $name, ?bool $every, ?array $servers): int
    {
        return $this->hold(function () use ($id, $name, $every, $servers): int {
            if ($id === null) {
                $this->room('groups', self::MOST_GROUPS);
                $this->free('groups', $name, null);
                $id = (int) DB::table('teams_groups')->insertGetId(['owner_id' => $this->owner->id, 'name' => $name, 'every' => (bool) $every]);
                $this->log('group', ['group' => $name, 'every' => (bool) $every]);
            } else {
                $group = $this->mine('groups', $id);
                if ($group->name !== $name) {
                    $this->free('groups', $name, $id);
                    DB::table('teams_groups')->where('id', $id)->update(['name' => $name]);
                    $this->log('group_name', ['group' => $name, 'old' => $group->name]);
                }
                if ($every !== null && (bool) $group->every !== $every) {
                    Todo::group($id, $this->actor->id, ! $every);
                    DB::table('teams_groups')->where('id', $id)->update(['every' => $every]);
                    Todo::group($id, $this->actor->id, ! $every);
                    $this->log($every ? 'group_every' : 'group_some', ['group' => $name]);
                }
            }
            $servers === null || $this->place($id, $name, $servers);

            return $id;
        });
    }

    /** @param list<string> $servers */
    private function place(int $group, string $name, array $servers): void
    {
        $has = DB::table('teams_places')->where('group_id', $group)->pluck('server_id')->map(intval(...))->all();
        $asked = Server::query()->withoutEagerLoads()->whereIn('uuid', $servers)->get(['id', 'uuid', 'name', 'owner_id'])->keyBy('id');
        $new = $asked->reject(fn (Server $one): bool => in_array($one->id, $has, true));
        // Those already in stay, also when the owner of the map has nothing to say there at the moment. New ones have to be theirs.
        $may = Authority::servers($this->owner)->whereKey($new->keys())->pluck('id')->all();
        if (count($asked) !== count(array_unique($servers)) || count($may) !== count($new)) {
            throw new Refused('server');
        }
        $gone = array_values(array_diff($has, $asked->keys()->all()));
        if ($gone !== []) {
            Todo::group($group, $this->actor->id, true, $gone);
            $names = Server::query()->withoutEagerLoads()->whereKey($gone)->orderBy('name')->pluck('name')->all();
            DB::table('teams_places')->where('group_id', $group)->whereIn('server_id', $gone)->delete();
            $this->log('group_less', ['group' => $name, 'servers' => self::few($names), 'count' => count($names)]);
        }
        if ($new->isNotEmpty()) {
            DB::table('teams_places')->insert($new->keys()->map(fn (int $server): array => ['group_id' => $group, 'server_id' => $server])->all());
            Todo::group($group, $this->actor->id, false, $new->keys()->all());
            $this->log('group_more', ['group' => $name, 'servers' => self::few($new->pluck('name')->sort()->values()->all()), 'count' => $new->count()]);
        }
    }

    public function dropGroup(int $id): void
    {
        $this->hold(function () use ($id): void {
            $group = $this->mine('groups', $id);
            Todo::group($id, $this->actor->id, true);
            foreach (DB::table('teams_keys')->where('group_id', $id)->whereNull('ended_at')->get() as $key) {
                $this->end($key);
            }
            // The keys stay in the list of those that are over, without their group.
            DB::table('teams_keys')->where('group_id', $id)->update(['group_id' => null]);
            DB::table('teams_groups')->where('id', $id)->delete();
            $this->log('group_gone', ['group' => $group->name]);
        });
    }

    // Teams and people

    public function team(?int $id, string $name): int
    {
        return $this->hold(function () use ($id, $name): int {
            if ($id !== null) {
                $team = $this->mine('teams', $id);
                if ($team->solo) {
                    throw new Refused('solo');
                }
                if ($team->name !== $name) {
                    $this->free('teams', $name, $id);
                    DB::table('teams_teams')->where('id', $id)->update(['name' => $name]);
                    $this->log('team_name', ['team' => $name, 'old' => $team->name]);
                }

                return $id;
            }
            $this->room('teams', self::MOST_TEAMS);
            $this->free('teams', $name, null);
            $id = (int) DB::table('teams_teams')->insertGetId(['owner_id' => $this->owner->id, 'name' => $name]);
            $this->log('team', ['team' => $name]);

            return $id;
        });
    }

    /** One person who stands on the map alone. */
    public function alone(string $email, ?int $until): int
    {
        $this->order();
        $user = $this->user($email);

        return $this->hold(function () use ($user, $until): int {
            $this->room('teams', self::MOST_TEAMS);
            if (DB::table('teams_teams as t')->join('teams_people as p', 'p.team_id', '=', 't.id')->where(['t.owner_id' => $this->owner->id, 't.solo' => true, 'p.user_id' => $user->id])->exists()) {
                throw new Refused('there', ['user' => $user->username]);
            }
            $id = (int) DB::table('teams_teams')->insertGetId(['owner_id' => $this->owner->id, 'name' => mb_substr($user->username, 0, 60), 'solo' => true]);
            $this->put($id, $user, $until);
            $this->log('person', ['who' => $user->username, 'until' => $until]);

            return $id;
        });
    }

    public function dropTeam(int $id): void
    {
        $this->hold(function () use ($id): void {
            $team = $this->mine('teams', $id);
            Todo::team($id, $this->actor->id, true);
            $people = DB::table('teams_people')->where('team_id', $id)->pluck('user_id');
            $gave = DB::table('teams_lines')->where('team_id', $id)->exists();
            DB::table('teams_teams')->where('id', $id)->delete();
            $this->log($team->solo ? 'person_gone' : 'team_gone', $team->solo ? ['who' => $team->name] : ['team' => $team->name, 'count' => $people->count()]);
            $gave && DB::afterCommit(fn () => $people->each(fn (mixed $user) => Tell::out((int) $user, $team)));
        });
    }

    public function join(int $id, string $email, ?int $until, bool $leads): void
    {
        $team = $this->mine('teams', $id);
        $leads = $leads && $this->rules();
        $user = $this->user($email);
        $this->hold(function () use ($id, $team, $user, $until, $leads): void {
            // The team may be gone, or whoever adds may no longer lead it, since we looked.
            $this->mine('teams', $id);
            if ($team->solo) {
                throw new Refused('solo');
            }
            if (DB::table('teams_people')->where('team_id', $id)->count() >= self::MOST_PEOPLE) {
                throw new Refused('many', ['count' => self::MOST_PEOPLE]);
            }
            if (DB::table('teams_people')->where(['team_id' => $id, 'user_id' => $user->id])->exists()) {
                throw new Refused('there', ['user' => $user->username]);
            }
            $this->put($id, $user, $until, $leads);
            $this->log('join', ['who' => $user->username, 'team' => $team->name, 'until' => $until, 'leads' => $leads]);
            DB::afterCommit(fn () => Tell::in($user->id, $team));
        }, true);
    }

    public function member(int $id, int $user, ?int $until, bool $leads): void
    {
        $this->hold(function () use ($id, $user, $until, $leads): void {
            $team = $this->mine('teams', $id);
            $row = $this->person($id, $user);
            $was = $row->until === null ? null : (int) $row->until;
            $leads = $leads && ! $team->solo;
            if ($was === $until && (bool) $row->leads === $leads) {
                return;
            }
            DB::table('teams_people')->where('id', $row->id)->update(['until' => $until, 'leads' => $leads, 'told_at' => $was === $until ? $row->told_at : null]);
            Todo::team($id, $this->actor->id, user: $user);
            $this->log('member', ['who' => $this->name($user), 'team' => $team->solo ? null : $team->name, 'until' => $until, 'leads' => $leads]);
        });
    }

    /** Taken out by somebody, or gone by themselves. */
    public function leave(int $id, int $user): void
    {
        $this->hold(function () use ($id, $user): void {
            $self = $this->actor->id === $user;
            $team = $this->mine('teams', $id, $self);
            $row = $this->person($id, $user);
            if (! $self && $row->leads) {
                // Two who lead can not put each other out.
                $this->order();
            }
            Todo::team($id, $this->actor->id, true, $user);
            DB::table('teams_people')->where('id', $row->id)->delete();
            $team->solo && DB::table('teams_teams')->where('id', $id)->delete();
            $this->log($self ? 'left' : 'out', ['who' => $this->name($user), 'team' => $team->solo ? null : $team->name]);
            $self || DB::afterCommit(fn () => Tell::out($user, $team));
        }, true);
    }

    private function put(int $team, User $user, ?int $until, bool $leads = false): void
    {
        if ($user->id === $this->owner->id) {
            throw new Refused('self');
        }
        DB::table('teams_people')->insert(['team_id' => $team, 'user_id' => $user->id, 'leads' => $leads, 'until' => $until, 'added_at' => time()]);
        Todo::team($team, $this->actor->id, user: $user->id);
    }

    /** Whoever has this address. Without an account one is made, as the panel does it for its own page "Users". */
    private function user(string $email): User
    {
        $user = User::query()->where('email', $email)->first();
        if ($user !== null) {
            return $user;
        }
        // Somebody without a server could otherwise have the panel write letters to anybody.
        if (! Authority::servers($this->owner)->exists()) {
            throw new Refused('no_server');
        }
        if (! RateLimiter::attempt('teams-new:'.$this->actor->id, 10, fn (): bool => true, 3600)) {
            throw new Refused('slowly');
        }

        return Guest::account($email);
    }

    // Lines

    /** @param list<string> $rights @param int|null $version the one the person had before their eyes; null: a new line */
    public function line(int $team, int $group, array $rights, ?int $version): void
    {
        $this->hold(function () use ($team, $group, $rights, $version): void {
            $a = $this->mine('teams', $team);
            $b = $this->mine('groups', $group);
            $rights = Rights::clean($rights);
            $this->has($rights, Todo::servers($group));
            $line = DB::table('teams_lines')->where(['team_id' => $team, 'group_id' => $group])->first();
            if (($line === null ? null : (int) $line->version) !== $version) {
                throw new Refused('meanwhile');
            }
            $facts = $a->solo ? ['who' => $a->name] : ['team' => $a->name];
            if ($line === null) {
                DB::table('teams_lines')->insert(['team_id' => $team, 'group_id' => $group, 'rights' => json_encode($rights)]);
                $this->log('line', $facts + ['group' => $b->name, 'more' => $rights]);
                DB::afterCommit(function () use ($team): void {
                    if (DB::table('teams_lines')->where('team_id', $team)->count() === 1) {
                        DB::table('teams_people')->where('team_id', $team)->pluck('user_id')->map(intval(...))->chunk(100)->each(fn ($some) => Welcome::dispatch($team, $some->values()->all()));
                    }
                });
            } else {
                $had = Held::rights($line->rights);
                [$more, $less] = [array_values(array_diff($rights, $had)), array_values(array_diff($had, $rights))];
                if ($more === [] && $less === []) {
                    return;
                }
                DB::table('teams_lines')->where('id', $line->id)->update(['rights' => json_encode($rights), 'version' => $version + 1]);
                $this->log('line_rights', $facts + ['group' => $b->name, 'more' => $more, 'less' => $less]);
            }
            Todo::line($team, $group, $this->actor->id, $line !== null);
        });
    }

    public function cut(int $team, int $group): void
    {
        $this->hold(function () use ($team, $group): void {
            $a = $this->mine('teams', $team);
            $b = $this->mine('groups', $group);
            Todo::line($team, $group, $this->actor->id, true);
            if (DB::table('teams_lines')->where(['team_id' => $team, 'group_id' => $group])->delete() > 0) {
                $this->log('line_gone', ($a->solo ? ['who' => $a->name] : ['team' => $a->name]) + ['group' => $b->name]);
            }
        });
    }

    // Keys

    /**
     * @param  list<string>  $rights
     * @return array{id: int, key: string} the key is said here once and never again
     */
    public function key(string $name, ?int $group, ?string $server, array $rights, int $ends, int $uses): array
    {
        return $this->hold(function () use ($name, $group, $server, $rights, $ends, $uses): array {
            if (! Options::get('keys')) {
                throw new Refused('keys_closed');
            }
            $one = $server === null ? null : Authority::servers($this->owner)->where('uuid', $server)->first();
            if ($server !== null && $one === null) {
                throw new Refused('server');
            }
            $where = $one === null ? $this->mine('groups', (int) $group)->name : $one->name;
            $servers = $one === null ? Todo::servers((int) $group) : [$one->id];
            $rights = array_values(array_diff(Rights::clean($rights), Rights::NEVER_FOR_GUESTS));
            $this->has($rights, $servers);
            $this->time($ends);
            if ($uses > Options::get('key_uses')) {
                throw new Refused('key_uses', ['count' => Options::get('key_uses')]);
            }
            foreach (Server::query()->withoutEagerLoads()->whereKey(array_slice($servers, 0, 200))->get() as $each) {
                $most = Allowed::open($each) ? Allowed::limit($each, 'keys', 50) : 0;
                if (is_numeric($most) && Keys::on($each)->count() >= (int) $most) {
                    throw new Refused('key_plan', ['server' => $each->name]);
                }
            }
            $key = Keys::make();
            $id = (int) DB::table('teams_keys')->insertGetId([
                'owner_id' => $this->owner->id, 'name' => $name, 'hash' => Keys::hash($key), 'group_id' => $one === null ? $group : null, 'server_id' => $one?->id,
                'rights' => json_encode($rights), 'uses' => $uses, 'made_at' => time(), 'ends_at' => $ends,
            ]);
            $this->log('key', ['key' => $name, 'where' => $where, 'more' => $rights, 'until' => $ends, 'count' => $uses]);
            Log::key('made', (object) ['name' => $name, 'server_id' => $one?->id, 'group_id' => $group], $this->actor);
            DB::afterCommit(fn () => Tell::made($this->owner, $name));

            return ['id' => $id, 'key' => $key];
        });
    }

    /** Another end, or more people. */
    public function extend(int $id, int $ends, int $uses): void
    {
        $this->hold(function () use ($id, $ends, $uses): void {
            $key = $this->open($id);
            $this->time($ends, (int) $key->made_at);
            if ($uses > Options::get('key_uses') || $uses < (int) $key->used) {
                throw new Refused('key_uses', ['count' => Options::get('key_uses')]);
            }
            Todo::key($id, $this->actor->id);
            DB::table('teams_keys')->where('id', $id)->update(['ends_at' => $ends, 'uses' => $uses]);
            $this->log('key_time', ['key' => $key->name, 'until' => $ends, 'count' => $uses]);
        });
    }

    /** The link went to the wrong place: a new one, and the old one opens nothing any more. Whoever is in stays in. */
    public function again(int $id): string
    {
        return $this->hold(function () use ($id): string {
            $row = $this->open($id);
            $key = Keys::make();
            DB::table('teams_keys')->where('id', $id)->update(['hash' => Keys::hash($key)]);
            $this->log('key_link', ['key' => $row->name]);

            return $key;
        });
    }

    public function endKey(int $id): void
    {
        $this->hold(fn () => $this->end($this->open($id)));
    }

    public function dropGuest(int $id, int $user): void
    {
        $this->hold(function () use ($id, $user): void {
            $self = $this->actor->id === $user;
            $key = $self ? DB::table('teams_keys')->where(['id' => $id, 'owner_id' => $this->owner->id])->first() ?? throw new Refused('gone') : $this->open($id);
            Todo::key($id, $this->actor->id, true, $user);
            if (DB::table('teams_guests')->where(['key_id' => $id, 'user_id' => $user])->whereNull('gone_at')->update(['gone_at' => time()]) === 0) {
                throw new Refused('gone');
            }
            $this->log($self ? 'guest_left' : 'guest_out', ['who' => $this->name($user), 'key' => $key->name]);
        }, true);
    }

    private function end(object $key): void
    {
        Todo::key((int) $key->id, $this->actor->id, true);
        DB::table('teams_keys')->where('id', $key->id)->update(['ended_at' => time()]);
        $this->log('key_end', ['key' => $key->name]);
        Log::key('end', $key, $this->actor);
    }

    private function open(int $id): object
    {
        $this->order();

        return DB::table('teams_keys')->where(['id' => $id, 'owner_id' => $this->owner->id])->whereNull('ended_at')->where('ends_at', '>', time())->first() ?? throw new Refused('gone');
    }

    // Around

    /** Somebody took a right away on the page "Users". It is given again only when the owner of the map says so. */
    public function giveAgain(int $server, int $user): void
    {
        $this->hold(function () use ($server, $user): void {
            $one = Server::query()->find($server) ?? throw new Refused('gone');
            if (Authority::on($this->owner, $one) === [] || ! Todo::reach($this->owner->id)->contains(fn (array $pair): bool => $pair === [$server, $user])) {
                throw new Refused('gone');
            }
            DB::table('teams_held')->where(['server_id' => $server, 'user_id' => $user])->update(['off' => '[]', 'out' => false, 'trouble' => null]);
            Todo::add([[$server, $user]], $this->actor->id);
            $this->log('again', ['who' => $this->name($user), 'server' => $one->name]);
        });
    }

    /** An administrator stops a map, or lets it go on. */
    public function stop(bool $stop): void
    {
        $this->hold(function () use ($stop): void {
            Todo::owner($this->owner->id, $this->actor->id, $stop);
            DB::table('teams_owners')->where('user_id', $this->owner->id)->update(['stopped_at' => $stop ? time() : null]);
            $this->log($stop ? 'stop' : 'go', []);
        });
    }

    /** Whether they may do everything on this map. Whoever only leads a team may take people into it and out of it. */
    private function rules(): bool
    {
        return $this->actor->id === $this->owner->id || $this->actor->root_admin;
    }

    private function order(): void
    {
        $this->rules() || throw new Refused('gone');
    }

    /** A team or a group of this map that this person may touch. */
    private function mine(string $what, int $id, bool $self = false): object
    {
        $row = DB::table("teams_$what")->where(['id' => $id, 'owner_id' => $this->owner->id])->first();
        $leads = fn (): bool => $what === 'teams' && DB::table('teams_people')->where(['team_id' => $id, 'user_id' => $this->actor->id, 'leads' => true])
            ->where(fn ($time) => $time->whereNull('until')->orWhere('until', '>', time()))->exists();

        return $row !== null && ($self || $this->rules() || $leads()) ? $row : throw new Refused('gone');
    }

    private function person(int $team, int $user): object
    {
        return DB::table('teams_people')->where(['team_id' => $team, 'user_id' => $user])->first() ?? throw new Refused('gone');
    }

    private function name(int $user): string
    {
        return (string) (DB::table('users')->where('id', $user)->value('username') ?? '?');
    }

    /**
     * Nobody gives a right they do not have. That is asked again for each server when it is written; here it is said at once.
     *
     * @param  list<string>  $rights
     * @param  list<int>  $servers
     */
    private function has(array $rights, array $servers): void
    {
        if ($this->owner->root_admin || $servers === []) {
            return;
        }
        $may = [];
        foreach (Server::query()->withoutEagerLoads()->whereKey($servers)->orderByRaw('owner_id = ? desc', [$this->owner->id])->limit(200)->get() as $server) {
            $may = array_unique([...$may, ...Authority::on($this->owner, $server)]);
            if (array_diff($rights, $may) === []) {
                return;
            }
        }
        throw new Refused('not_yours');
    }

    private function time(int $ends, ?int $from = null): void
    {
        if ($ends > ($from ?? time()) + Options::get('key_days') * 86400 + 60) {
            throw new Refused('key_days', ['count' => Options::get('key_days')]);
        }
        if ($ends < time() + 60) {
            throw new Refused('past');
        }
    }

    private function room(string $what, int $most): void
    {
        DB::table("teams_$what")->where('owner_id', $this->owner->id)->count() < $most || throw new Refused('many', ['count' => $most]);
    }

    private function free(string $what, string $name, ?int $but): void
    {
        DB::table("teams_$what")->where(['owner_id' => $this->owner->id, 'name' => $name])->when($what === 'teams', fn ($query) => $query->where('solo', false))
            ->when($but !== null, fn ($query) => $query->where('id', '!=', $but))->exists() && throw new Refused('name', ['name' => $name]);
    }

    /** @param list<string> $names @return list<string> */
    private static function few(array $names): array
    {
        return array_slice($names, 0, 20);
    }
}
