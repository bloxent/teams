<?php

// A big panel: 300 servers and 200 people more. How long somebody waits, and that everything is right at the end.
declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;
use Teams\Options;

require __DIR__.'/stand.php';
Options::save(['who' => 'all', 'keys' => true]);
[$anna, $ben, $root] = [$person('anna'), $person('ben'), $person('root', true)];
$node = DB::table('nodes')->value('id');
$egg = Pterodactyl\Models\Egg::query()->where('name', 'Test game')->value('id');
foreach (range(1, 300) as $n) {
    $port = DB::table('allocations')->insertGetId(['node_id' => $node, 'ip' => '127.0.0.3', 'ip_alias' => 'teamsx', 'port' => 40000 + $n]);
    $new = new Server;
    $new->forceFill(['uuid' => $id = (string) Str::uuid(), 'uuidShort' => substr($id, 0, 8), 'name' => sprintf('Teamsx row %03d', $n), 'description' => '', 'owner_id' => $anna->id, 'node_id' => $node, 'allocation_id' => $port, 'egg_id' => $egg, 'memory' => 1, 'swap' => 0, 'disk' => 1, 'io' => 500, 'cpu' => 0, 'startup' => 'x', 'image' => 'x', 'allocation_limit' => 0, 'database_limit' => 0, 'backup_limit' => 0, 'skip_scripts' => 0, 'oom_disabled' => 1, 'status' => null, 'installed_at' => now()]);
    Server::withoutEvents(fn () => $new->save());
}
$people = array_map(fn (int $n): User => $person(sprintf('m%03d', $n)), range(1, 200));
$took = function (string $what, float $most, callable $do) use ($is): mixed {
    $from = microtime(true);
    $got = $do();
    $time = microtime(true) - $from;
    echo '  ('.$what.': '.round($time, 2)." s)\n";
    $is("$what within $most s", true, $time <= $most);

    return $got;
};
$quiet = fn (int $seconds): bool => $until(fn (): bool => DB::table('teams_todo')->count() === 0, $seconds);
$servers = Server::query()->where('owner_id', $anna->id)->orderBy('name')->get();
$group = $took('a group with all 300', 5, fn () => $ask($anna, 'POST', "$mine/groups", ['name' => 'All', 'every' => true]))->json('id');
$few = $ask($anna, 'POST', "$mine/groups", ['name' => 'Thirty', 'servers' => $servers->take(30)->pluck('uuid')->all()])->json('id');
$team = $ask($anna, 'POST', "$mine/teams", ['name' => 'Crowd'])->json('id');
$small = $ask($anna, 'POST', "$mine/teams", ['name' => 'Small'])->json('id');
DB::table('teams_people')->insert(array_map(fn (User $one): array => ['team_id' => $team, 'user_id' => $one->id, 'added_at' => time()], $people));

$is('a line for 200 people on 30 servers', 200, $took('drawing the line', 8, fn () => $ask($anna, 'PUT', "$mine/lines/$team/$few", ['rights' => ['websocket.connect', 'control.console']]))->status());
$is('all 6000 come', true, $took('6000 entries', 900, fn () => $quiet(900)));
$is('all are there', 6000, Subuser::query()->whereIn('server_id', $servers->pluck('id'))->count());
$map = $took('the map', 5, fn () => $ask($anna, 'GET', $mine));
$is('it is whole', [300, 200], [collect($map->json('groups'))->firstWhere('id', $group)['count'], count(collect($map->json('teams'))->firstWhere('id', $team)['people'])]);
echo '  (its size: '.round(strlen($map->body()) / 1024)." kB)\n";
$ask($anna, 'PUT', "$mine/lines/$small/$group", ['rights' => ['websocket.connect']]);
$is('one person on 300', 200, $took('somebody joins', 8, fn () => $ask($anna, 'POST', "$mine/teams/$small/people", ['email' => $ben->email]))->status());
$is('is on all of them', [true, 300], [$quiet(120), Subuser::query()->where('user_id', $ben->id)->count()]);
$is('one person leaves', 200, $took('somebody leaves', 8, fn () => $ask($anna, 'DELETE', "$mine/teams/$small/people/$ben->id"))->status());
$is('and is gone at once, on the first and the last', [404, 404], [$ask($ben, 'GET', "api/client/servers/{$servers->first()->uuid}")->status(), $ask($ben, 'GET', "api/client/servers/{$servers->last()->uuid}")->status()]);
$is('the list is empty too', [], $took('the first list after that', 5, fn () => $ask($ben, 'GET', 'api/client'))->json('data'));
$is('and everywhere', [true, 0], [$quiet(120), Subuser::query()->where('user_id', $ben->id)->count()]);
$took('the list of servers of a person', 4, fn () => $ask($people[0], 'GET', 'api/client'));
$took('the page of administrators', 5, fn () => $ask($root, 'GET', 'api/admin/extensions/teams'));
$took('one person for administrators', 5, fn () => $ask($root, 'GET', 'api/admin/extensions/teams/person', ['who' => $people[0]->username]));
$is('the line is pulled off', 200, $took('pulling the line off', 8, fn () => $ask($anna, 'DELETE', "$mine/lines/$team/$few"))->status());
$is('all 6000 go', [true, 0], [$took('6000 entries gone', 900, fn () => $quiet(900)), Subuser::query()->whereIn('server_id', $servers->pluck('id'))->count()]);
$is('nothing is left in our notes', 0, DB::table('teams_held')->whereIn('server_id', $servers->pluck('id'))->count());
$end();
