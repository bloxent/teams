<?php

// Two and more at the same moment, through the front door of a panel with MariaDB: nobody gets more than they should, nothing done by hand is lost.
declare(strict_types=1);

use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;
use Teams\Options;
use Teams\Want;

require __DIR__.'/stand.php';
Options::save(['who' => 'all', 'keys' => true, 'key_days' => 30, 'key_uses' => 25, 'removed' => 'take']);
$anna = $person('anna');
$root = $person('root', true);
$people = array_map(fn (int $n): User => $person("p$n"), range(1, 5));
$oak = $server('oak', $anna);
$is('installed', true, $until(fn (): bool => $oak->fresh()->status === null, 120));
$see = 'websocket.connect';
$at = "api/client/servers/$oak->uuid";
/** All of them at once. @return list<int> */
$together = function (array $all) use ($sign, $base): array {
    $jars = array_map(fn (array $one) => $sign($one[0]), $all);
    $said = Http::pool(fn (Pool $pool): array => array_map(fn (array $one, $jar) => $pool->withHeaders($base + ['X-XSRF-TOKEN' => urldecode((string) $jar->getCookieByName('XSRF-TOKEN')?->getValue())])->withOptions(['cookies' => $jar])->acceptJson()->timeout(60)
        ->send($one[1], "http://localhost/$one[2]", ['json' => ($one[3] ?? []) === [] ? new stdClass : $one[3]]), $all, $jars));

    return array_map(fn ($one): int => $one instanceof Throwable ? 0 : $one->status(), array_values($said));
};
/** What is there is what the maps say, when all is quiet, and nothing waits any more. */
$right = function () use ($until, $oak, $has, $see): array {
    $until(fn (): bool => DB::table('teams_todo')->count() === 0, 30);
    $wrong = [];
    foreach (User::query()->where('username', 'like', 'teamsx-p%')->get() as $user) {
        $want = Want::of($user, $oak->fresh(), Want::ALL)->rights;
        $want === [] || $want = array_values(array_unique([...$want, $see]));
        sort($want);
        if (($has($oak, $user) ?? []) !== $want) {
            $wrong[] = [$user->username, $want, $has($oak, $user)];
        }
    }

    return [DB::table('teams_todo')->count(), $wrong, Subuser::query()->where('server_id', $oak->id)->count() === Subuser::query()->where('server_id', $oak->id)->distinct()->count('user_id')];
};
$fine = [0, [], true];
$group = $ask($anna, 'POST', "$mine/groups", ['name' => 'Wood', 'servers' => [$oak->uuid]])->json('id');
$line = fn (int $team): string => "$mine/lines/$team/$group";
$teams = array_map(fn (string $name): int => $ask($anna, 'POST', "$mine/teams", ['name' => $name])->json('id'), ['One', 'Two']);
[$a, $b] = $teams;
$of = "?of=$anna->id";

foreach (range(1, 8) as $round) {
    // Two windows change the same line
    $version = DB::table('teams_lines')->where(['team_id' => $a, 'group_id' => $group])->value('version');
    $codes = $together([[$anna, 'PUT', $line($a), ['rights' => [$see, 'control.start', $round % 2 ? 'file.read' : 'file.create'], 'version' => $version]], [$root, 'PUT', $line($a).$of, ['rights' => [$see, 'control.stop', $round % 2 ? 'file.update' : 'file.delete'], 'version' => $version]]]);
    sort($codes);
    $is("round $round: one of the two changes counts, the other hears of it", [200, 409], $codes);
    // Somebody comes in while the line goes, and another team gives other rights
    $together([
        [$anna, 'POST', "$mine/teams/$a/people", ['email' => $people[0]->email]], [$root, 'DELETE', $line($a).$of], [$anna, 'POST', "$mine/teams/$b/people", ['email' => $people[0]->email]],
        [$root, 'PUT', $line($b).$of, ['rights' => [$see, 'control.restart'], 'version' => DB::table('teams_lines')->where(['team_id' => $b, 'group_id' => $group])->value('version')]],
    ]);
    $is("round $round: in, and gone, at once", $fine, $right());
    $together([[$anna, 'DELETE', "$mine/teams/$a/people/{$people[0]->id}"], [$root, 'DELETE', "$mine/teams/$b/people/{$people[0]->id}$of"], [$anna, 'PUT', $line($a), ['rights' => [$see], 'version' => null]]]);
    $is("round $round: out of both at once", [$fine, null], [$right(), $has($oak, $people[0])]);
}
// The same person twice at the same moment
$codes = $together([[$anna, 'POST', "$mine/teams/$a/people", ['email' => $people[1]->email]], [$root, 'POST', "$mine/teams/$a/people$of", ['email' => $people[1]->email]], [$anna, 'POST', "$mine/teams/$a/people", ['email' => $people[1]->email]]]);
sort($codes);
$is('the same person three times', [[200, 409, 409], $fine], [$codes, $right()]);

// The page Users at the same moment as a change of the map: what the hand gave stays
foreach (range(1, 6) as $round) {
    $version = DB::table('teams_lines')->where(['team_id' => $a, 'group_id' => $group])->value('version');
    $codes = $together([[$root, 'POST', "$at/users", ['email' => $people[2]->email, 'permissions' => [$see, 'backup.read']]], [$anna, 'POST', "$mine/teams/$a/people", ['email' => $people[2]->email]], [$anna, 'PUT', $line($a), ['rights' => [$see, $round % 2 ? 'control.start' : 'control.stop'], 'version' => $version]]]);
    $until(fn (): bool => DB::table('teams_todo')->count() === 0, 30);
    $now = $has($oak, $people[2]) ?? [];
    // Whoever is second hears "is there already"; whoever was heard has to have it.
    $is("round $round: by hand and by the map", true, ($codes[0] !== 200 || in_array('backup.read', $now, true)) && ($codes[1] !== 200 || in_array($round % 2 ? 'control.start' : 'control.stop', $now, true)));
    $ask($anna, 'DELETE', "$mine/teams/$a/people/{$people[2]->id}");
    $until(fn (): bool => DB::table('teams_todo')->count() === 0, 30);
    $is("round $round: out of the team, by hand it stays", $codes[0] === 200 ? ['backup.read', $see] : null, $has($oak, $people[2]));
    $codes[0] === 200 && $ask($anna, 'DELETE', "$at/users/{$people[2]->uuid}");
}

// One use, five people
foreach (range(1, 4) as $round) {
    $key = $ask($anna, 'POST', "$mine/keys", ['name' => "Key $round", 'group' => $group, 'rights' => [$see, 'control.start'], 'ends_at' => time() + 3600, 'uses' => 1])->json();
    Illuminate\Support\Facades\Cache::flush();
    $people = User::query()->where('username', 'like', 'teamsx-p%')->orderBy('id')->get()->all();
    $jars = [];
    $codes = $together(array_map(fn (User $one): array => [$one, 'POST', "$mine/key/enter", ['key' => $key['key']]], $people));
    $is("round $round: one use, five people at once", [1, 1], [count(array_filter($codes, fn (int $code): bool => $code === 200)), DB::table('teams_guests')->where('key_id', $key['id'])->count()]);
    // The end while somebody comes in. A right that no team gives, so that whoever holds it has it from this key
    $two = $ask($anna, 'POST', "$mine/keys", ['name' => "End $round", 'group' => $group, 'rights' => [$see, 'schedule.delete'], 'ends_at' => time() + 3600, 'uses' => 5])->json();
    $together([...array_map(fn (User $one): array => [$one, 'POST', "$mine/key/enter", ['key' => $two['key']]], array_slice($people, 0, 3)), [$anna, 'DELETE', "$mine/keys/$two[id]"]]);
    $ask($anna, 'DELETE', "$mine/keys/$key[id]");
    $is("round $round: a key that ends while three come in gives nothing", [$fine, false], [$right(), Subuser::query()->where('server_id', $oak->id)->get()->contains(fn (Subuser $one): bool => in_array('schedule.delete', $one->permissions, true))]);
}
// The team is deleted while people join
$codes = $together([[$anna, 'DELETE', "$mine/teams/$a"], [$root, 'POST', "$mine/teams/$a/people$of", ['email' => $people[3]->email]], [$root, 'POST', "$mine/teams/$a/people$of", ['email' => $people[4]->email]]]);
$is('a team goes while people come', [$fine, 0], [$right(), DB::table('teams_people')->where('team_id', $a)->count()]);
$is('and nobody is left', 0, Subuser::query()->where('server_id', $oak->id)->count());
$end();
