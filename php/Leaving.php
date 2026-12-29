<?php

declare(strict_types=1);

namespace Teams;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Jobs\RevokeSftpAccessJob;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;

/** What becomes of the rights when Teams is switched off or removed. */
final class Leaving
{
    /**
     * Switched off nobody looks at the clock any more, so everything that ends by itself is taken back at once. It is given again when Teams is on
     * again, unless it is over by then. What has no end stays.
     */
    public static function off(): void
    {
        Options::save(['rested' => true]);
        Todo::passing();
        Engine::run(600, Want::LASTING);
    }

    /**
     * Removed: everything from here is taken back, or the lasting rights stay as if somebody had given them by hand. That is a setting. What ends by
     * itself is taken back either way. What people gave by hand stays in any case.
     */
    public static function gone(): void
    {
        $leave = Options::get('removed') === 'leave';
        $leave ? Todo::passing() : Todo::add(DB::table('teams_held')->get(['server_id', 'user_id'])->map(fn (object $one): array => [(int) $one->server_id, (int) $one->user_id]), takes: true);
        if ($leave) {
            Engine::run(600, Want::LASTING);
        } else {
            Engine::run(30, Want::NOTHING);
            self::rest();
        }
        foreach (['log', 'todo', 'held', 'guests', 'keys', 'lines', 'people', 'teams', 'places', 'groups', 'owners', 'options'] as $table) {
            Schema::dropIfExists("teams_$table");
        }
        DB::table('migrations')->where('migration', '2026_12_28_200000_create_teams_tables')->delete();
    }

    /**
     * On a large panel the way through the panel's own actions takes longer than anybody waits for a page, and what is not done now would stay for good.
     * So the rest goes in few steps, without a line in the activity log for each. The nodes are told once for each person.
     */
    private static function rest(): void
    {
        $exist = Rights::all();
        $told = [];
        DB::table('teams_held')->orderBy('id')->chunkById(500, function (Collection $rows) use ($exist, &$told): void {
            $entries = DB::table('subusers')->whereIn('server_id', $rows->pluck('server_id')->unique())->whereIn('user_id', $rows->pluck('user_id')->unique())
                ->get(['id', 'server_id', 'user_id', 'permissions'])->keyBy(fn (object $one): string => "$one->server_id-$one->user_id");
            $gone = [];
            foreach ($rows as $row) {
                $entry = $entries->get("$row->server_id-$row->user_id");
                if ($entry === null || (int) $row->looked_at === 0) {
                    continue;
                }
                $now = Held::rights($entry->permissions);
                $target = Hand::read($now, Held::read($row), $exist)->with([]);
                if ($target === null) {
                    $gone[] = $entry->id;
                } elseif (Hand::list($target) !== Hand::list($now)) {
                    DB::table('subusers')->where('id', $entry->id)->update(['permissions' => json_encode($target, JSON_THROW_ON_ERROR)]);
                } else {
                    continue;
                }
                $told[(int) $row->user_id][(int) $row->server_id] = true;
            }
            DB::table('subusers')->whereIn('id', $gone)->delete();
        });
        $people = DB::table('users')->whereIn('id', array_keys($told))->pluck('uuid', 'id');
        $where = Server::query()->withoutEagerLoads()->pluck('node_id', 'id');
        $nodes = Node::query()->get()->keyBy('id');
        foreach ($told as $user => $servers) {
            foreach (array_unique(array_map(fn (int $server): mixed => $where[$server] ?? null, array_keys($servers))) as $node) {
                isset($people[$user], $nodes[$node]) && dispatch(new RevokeSftpAccessJob($people[$user], $nodes[$node]));
            }
        }
    }
}
