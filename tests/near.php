<?php

// Beside our other extensions, for real: Plans, Planner, Hooks and Roost are loaded by the same panel.
declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Plans\Books;
use Pterodactyl\Services\Extensions\ExtensionRepository;
use Teams\Clock;
use Teams\Engine;
use Teams\Page;

require __DIR__.'/tools.php';
$is('all of them are there', ['hooks', 'planner', 'plans', 'roost', 'teams'], app(ExtensionRepository::class)->enabled()->keys()->sort()->values()->all());
[$anna, $ben, $cleo] = [$person('anna'), $person('ben'), $person('cleo')];
[$one, $two] = [$server('one', $anna), $server('two', $anna)];
$see = 'websocket.connect';

// Plans
$plan = function (array $for): void {
    DB::table('plansx_books')->updateOrInsert(['name' => 'teams'], ['version' => 1, 'data' => json_encode(['servers' => $for])]);
    Illuminate\Support\Facades\Cache::flush();
    (new ReflectionProperty(Plans\Plans::class, 'memory'))->setValue(null, null);
};
$group = $by($anna)->group(null, 'All', true, null);
$team = $by($anna)->team(null, 'Team');
$by($anna)->line($team, $group, ['file.read'], null);
$plan([$one->id => ['mode' => 'closed']]);
$is('Plans closes it here and not there', [false, true], [Teams\Allowed::open($one), Teams\Allowed::open($two)]);
$by($anna)->join($team, 'ben@people.test', null, false);
$is('closed: nobody new', [null, ['file.read', $see]], [$has($one, $ben), $has($two, $ben)]);
$is('and the map says why', ['closed'], array_column(Page::map($anna, $anna)['notes'], 'trouble'));
$is('no key either', 'key_plan', $word(fn () => $by($anna)->key('x', null, $one->uuid, ['file.read'], time() + 600, 1)));
$plan([]);
DB::table('teams_held')->update(['looked_at' => time() - 400]);
$is('open again: it is looked at', true, Clock::waits());
Clock::minute();
$is('and given', ['file.read', $see], $has($one, $ben));
$plan([$one->id => ['mode' => 'closed'], $two->id => ['mode' => 'open', 'limits' => ['people' => 1, 'keys' => 1]]]);
$by($anna)->line($team, $group, ['file.read', 'file.update'], 1);
$is('closed: what was given stays, nothing more', ['file.read', $see], $has($one, $ben));
$by($anna)->join($team, 'cleo@people.test', null, false);
$is('one person only', [['file.read', 'file.update', $see], null], [$has($two, $ben), $has($two, $cleo)]);
$is('and the map says that', true, in_array('full', array_column(Page::map($anna, $anna)['notes'], 'trouble'), true));
$by($anna)->leave($team, $ben->id);
$is('taking away always works', [null, null], [$has($one, $ben), $has($two, $ben)]);
DB::table('teams_held')->update(['looked_at' => time() - 400]);
Clock::minute();
$is('the place is free for the next', ['file.read', 'file.update', $see], $has($two, $cleo));
$ends = time() + 7200;
$by($anna)->key('First', null, $two->uuid, ['file.read'], $ends, 1);
$is('one key only', 'key_plan', $word(fn () => $by($anna)->key('Second', null, $two->uuid, ['file.read'], time() + 600, 1)));

// Planner
$entries = new Planner\Entries(null, time(), time() + 86400, fn (): bool => true);
event('planner.entries', $entries);
$all = (new ReflectionProperty($entries, 'all'))->getValue($entries);
$is('the end of the key stands in the calendar', [1, true], [count($all), str_contains(json_encode($all, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_UNICODE) ?: print_r($all, true), 'First') || str_contains(print_r($all, true), 'First')]);

// Hooks
$offers = app(Hooks\Offers::class);
event('hooks.offers', $offers);
$is('Hooks takes our offers', true, str_contains(print_r($offers, true), 'teams:key.used'));

// Roost
app(ExtensionRepository::class)->settings('roost')->forUser($anna)->set('folders', [['id' => 'a', 'name' => 'Oak', 'icon' => 'server', 'servers' => [$one->uuid, '00000000-0000-4000-8000-000000000000']]]);
$is('a category of Roost, and only servers that are theirs', [['name' => 'Oak', 'servers' => [$one->uuid]]], Page::folders($anna));
Engine::run();
$end();
