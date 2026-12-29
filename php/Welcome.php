<?php

declare(strict_types=1);

namespace Teams;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

/** The first line of a team is the moment its people get in. A word to each of them, which nobody has to wait for who draws it. */
final class Welcome implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $timeout = 55;

    public int $tries = 1;

    /** @param list<int> $people */
    public function __construct(public int $team, public array $people) {}

    public function handle(): void
    {
        $team = DB::table('teams_teams')->where('id', $this->team)->first();
        // Whoever was taken out again meanwhile hears nothing about it.
        $people = $team === null ? [] : DB::table('teams_people')->where('team_id', $this->team)->whereIn('user_id', $this->people)->pluck('user_id');
        foreach ($people as $user) {
            Tell::in((int) $user, $team);
        }
    }
}
