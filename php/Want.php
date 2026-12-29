<?php

declare(strict_types=1);

namespace Teams;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** What the teams and keys give a person on a server at this moment, and where each right comes from. */
final readonly class Want
{
    /** How much of it counts: everything, only what does not end by itself (Teams is switched off), nothing (it is removed). */
    public const int ALL = 2;

    public const int LASTING = 1;

    public const int NOTHING = 0;

    /**
     * @param  list<string>  $rights
     * @param  int|null  $ends_at  when the first of the sources ends
     * @param  list<array{kind: string, id: int, name: string, owner: int, group: string|null, rights: list<string>, until: int|null}>  $from
     */
    private function __construct(public array $rights, public ?int $ends_at, public array $from) {}

    public static function of(User $user, Server $server, int $mode = self::ALL): self
    {
        // They have everything already, and the panel keeps no entry for them.
        if ($mode === self::NOTHING || $user->root_admin || $server->owner_id === $user->id) {
            return new self([], null, []);
        }
        $now = time();
        $here = static fn (Builder $group) => $group
            ->where(fn (Builder $every) => $every->where('g.every', true)->where('g.owner_id', $server->owner_id))
            ->orWhereExists(fn (Builder $place) => $place->from('teams_places as s')->whereColumn('s.group_id', 'g.id')->where('s.server_id', $server->id));

        $found = DB::table('teams_people as p')
            ->join('teams_teams as t', 't.id', '=', 'p.team_id')->join('teams_owners as o', 'o.user_id', '=', 't.owner_id')
            ->join('teams_lines as l', 'l.team_id', '=', 't.id')->join('teams_groups as g', 'g.id', '=', 'l.group_id')
            ->where('p.user_id', $user->id)->whereNull('o.stopped_at')->where($here)
            ->where(fn (Builder $time) => $mode === self::LASTING ? $time->whereNull('p.until') : $time->whereNull('p.until')->orWhere('p.until', '>', $now))
            ->orderBy('t.id')->orderBy('l.id')
            ->get(['t.id', 't.name', 't.owner_id', 't.solo', 'g.name as group', 'l.rights', 'p.until'])
            ->map(fn (object $row): array => [$row, $row->solo ? 'person' : 'team', Held::rights($row->rights)]);

        if ($mode === self::ALL && Options::get('keys')) {
            $found = $found->concat(DB::table('teams_guests as p')
                ->join('teams_keys as k', 'k.id', '=', 'p.key_id')->join('teams_owners as o', 'o.user_id', '=', 'k.owner_id')->leftJoin('teams_groups as g', 'g.id', '=', 'k.group_id')
                ->where('p.user_id', $user->id)->whereNull('p.gone_at')->whereNull('o.stopped_at')->whereNull('k.ended_at')->where('k.ends_at', '>', $now)
                ->where(fn (Builder $place) => $place->where('k.server_id', $server->id)->orWhere($here))
                ->orderBy('k.id')
                ->get(['k.id', 'k.name', 'k.owner_id', 'g.name as group', 'k.rights', 'k.ends_at as until'])
                ->map(fn (object $row): array => [$row, 'key', array_values(array_diff(Held::rights($row->rights), Rights::NEVER_FOR_GUESTS))]));
        }

        $may = $rights = $from = [];
        $ends = null;
        foreach ($found as [$row, $kind, $gives]) {
            $may[$row->owner_id] ??= ($owner = User::query()->find($row->owner_id)) ? Authority::on($owner, $server) : [];
            $gives = array_values(array_intersect($gives, $may[$row->owner_id]));
            if ($gives === []) {
                continue;
            }
            $until = $row->until === null ? null : (int) $row->until;
            $from[] = ['kind' => $kind, 'id' => (int) $row->id, 'name' => (string) $row->name, 'owner' => (int) $row->owner_id, 'group' => $row->group, 'rights' => $gives, 'until' => $until];
            $rights = [...$rights, ...$gives];
            $ends = $until === null ? $ends : min($ends ?? $until, $until);
        }

        return new self(Hand::list($rights), $ends, $from);
    }
}
