<?php

// The addresses: who may ask what, what is refused, what never stands in an answer.
declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\User;
use Teams\Options;
use Teams\Page;

require __DIR__.'/tools.php';
$token = null;
$ask = function (?User $who, string $method, string $path, array $data = []) use (&$token): array {
    app('session')->driver()->flush();
    Auth::forgetGuards();
    app()->forgetScopedInstances();
    $who === null || $token !== null || Auth::guard('web')->setUser($who->fresh());
    $request = Request::create($path, $method, $method === 'GET' ? $data : [], [], [], ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'HTTP_REFERER' => 'http://panel.test/', 'HTTP_HOST' => 'panel.test'] + ($token === null ? [] : ['HTTP_AUTHORIZATION' => "Bearer $token"]), $method === 'GET' ? null : json_encode($data));
    $answer = app(Kernel::class)->handle($request);

    return [$answer->getStatusCode(), json_decode($answer->getContent(), true), $answer->getContent()];
};
$mine = '/api/client/extensions/teams';
$admin = '/api/admin/extensions/teams';
[$anna, $ben, $eve, $root] = [$person('anna'), $person('ben'), $person('eve'), $person('root', true)];
[$one, $far] = [$server('one', $anna), $server('far', $eve)];

$is('nobody is told anything without signing in', [401, 401, 401], [$ask(null, 'GET', $mine)[0], $ask(null, 'POST', "$mine/key", ['key' => 'x'])[0], $ask(null, 'GET', $admin)[0]]);
[$code, $map] = $ask($anna, 'GET', $mine);
$is('an empty map', [200, true, true, [], []], [$code, $map['own'], $map['open'], $map['groups'], $map['teams']]);
[$code, $group] = $ask($anna, 'POST', "$mine/groups", ['name' => ' Games ', 'servers' => [$one->uuid]]);
$is('a group', [200, 'Games'], [$code, DB::table('teams_groups')->value('name')]);
[$code, $team] = $ask($anna, 'POST', "$mine/teams", ['name' => 'Builders']);
$is('a team', 200, $code);
$is('a person', 200, $ask($anna, 'POST', "$mine/teams/$team[id]/people", ['email' => 'ben@people.test'])[0]);
$is('a line', 200, $ask($anna, 'PUT', "$mine/lines/$team[id]/$group[id]", ['rights' => ['control.console']])[0]);
$is('the panel has it', ['control.console', 'websocket.connect'], $has($one, $ben));
$is('and lets them see the server', 200, $ask($ben, 'GET', "/api/client/servers/$one->uuid")[0]);
[$code, $map] = $ask($anna, 'GET', $mine);
$is('the whole map', [1, 1, 'ben', 1, ['control.console', 'websocket.connect'], 0], [count($map['groups']), $map['groups'][0]['count'], $map['teams'][0]['people'][0]['username'], count($map['lines']), Teams\Hand::list($map['lines'][0]['rights']), $map['left']]);

// Wrong things
$is('no name, a long one, none to see', [422, 422, 422], [$ask($anna, 'POST', "$mine/teams", ['name' => '  '])[0], $ask($anna, 'POST', "$mine/teams", ['name' => str_repeat('x', 61)])[0], $ask($anna, 'POST', "$mine/teams", ['name' => "a\u{202E}b"])[0]]);
$is('no address, no list, no time', [422, 422, 422], [$ask($anna, 'POST', "$mine/people", ['email' => 'x'])[0], $ask($anna, 'PUT', "$mine/lines/$team[id]/$group[id]", ['rights' => 'all'])[0], $ask($anna, 'POST', "$mine/people", ['email' => 'eve@people.test', 'until' => time() - 5])[0]]);
$is('refused with a word and a sentence', [409, 'server', true], (fn ($a) => [$a[0], $a[1]['word'], strlen($a[1]['message']) > 20])($ask($anna, 'POST', "$mine/groups", ['name' => 'Other', 'servers' => [$far->uuid]])));
$is('a line that is not there', 409, $ask($anna, 'DELETE', "$mine/lines/999/$group[id]")[0]);

// Somebody else's map
$is('a stranger names the map of anna', ['gone', 'gone', 'gone', 'gone'], array_map(fn (array $a): ?string => $ask($ben, ...$a)[1]['word'] ?? null, [
    ['GET', "$mine?of=$anna->id"], ['PUT', "$mine/teams/$team[id]?of=$anna->id", ['name' => 'x']], ['POST', "$mine/teams/$team[id]/people?of=$anna->id", ['email' => 'eve@people.test']], ['GET', "$mine/log?of=$anna->id"],
]));
$is('without naming it', ['gone', 'gone', 'gone'], array_map(fn (array $a): ?string => $ask($eve, ...$a)[1]['word'] ?? null, [['DELETE', "$mine/teams/$team[id]"], ['DELETE', "$mine/groups/$group[id]"], ['DELETE', "$mine/teams/$team[id]/people/$ben->id"]]));
$is('an administrator opens it', [200, 'anna', false], (fn ($a) => [$a[0], $a[1]['owner']['username'], $a[1]['own']])($ask($root, 'GET', "$mine?of=$anna->id")));
$is('and changes it, under their own name', [200, 'root'], [$ask($root, 'PUT', "$mine/teams/$team[id]?of=$anna->id", ['name' => 'Masons'])[0], DB::table('teams_log')->where('what', 'team_name')->value('actor')]);
$is('what others gave me', [200, $ben->id, 'Masons', 'one'], (fn ($a) => [$a[0], $a[1]['me'], $a[1]['teams'][0]['name'], $a[1]['servers'][0]['name']])($ask($ben, 'GET', "$mine/mine")));
// A long queue: what is taken away and not yet worked off opens nothing for the one who asks
$lost = function () use ($team, $ben, $one): void {
    DB::table('teams_people')->where(['team_id' => $team['id'], 'user_id' => $ben->id])->delete();
    Teams\Todo::add([[$one->id, $ben->id]], null, true);
    // Somebody changes something else meanwhile
    Teams\Todo::add([[$one->id, $ben->id]]);
};
$back = fn (): int => $ask($anna, 'POST', "$mine/teams/$team[id]/people", ['email' => 'ben@people.test'])[0];
foreach (['the server' => fn () => $ask($ben, 'GET', "/api/client/servers/$one->uuid")[0] === 200, 'by its short name' => fn () => $ask($ben, 'GET', "/api/client/servers/$one->uuidShort/users")[0] === 200,
    'the console' => fn () => $ask($ben, 'GET', "/api/client/servers/$one->uuid/websocket")[0] === 200, 'the list' => fn () => count($ask($ben, 'GET', '/api/client')[1]['data']) > 0,
    'the search' => fn () => count($ask($ben, 'GET', '/api/client', ['filter' => ['*' => 'one']])[1]['data']) > 0, 'files from outside' => fn () => [Teams\First::sftp("ben.$one->uuidShort"), $has($one, $ben) !== null][1]] as $way => $open) {
    $lost();
    $is("still in the queue, $way", [true, false, null, 200], [$has($one, $ben) !== null, $open(), [Teams\Engine::run(), $has($one, $ben)][1], $back()]);
}
$is('ben goes', [200, null], [$ask($ben, 'DELETE', "$mine/teams/$team[id]/people/$ben->id?of=$anna->id")[0], $has($one, $ben)]);
$is('and does not see the server any more', 404, $ask($ben, 'GET', "/api/client/servers/$one->uuid")[0]);

// Keys
[$code, $key] = $ask($anna, 'POST', "$mine/keys", ['name' => 'Help', 'server' => $one->uuid, 'rights' => ['control.console'], 'ends_at' => time() + 3600, 'uses' => 2]);
$is('a key', [200, 43], [$code, strlen($key['key'] ?? '')]);
$is('a key for nothing or for two things', [422, 422], [$ask($anna, 'POST', "$mine/keys", ['name' => 'x', 'rights' => ['a'], 'ends_at' => time() + 3600, 'uses' => 2])[0], $ask($anna, 'POST', "$mine/keys", ['name' => 'x', 'group' => $group['id'], 'server' => $one->uuid, 'rights' => ['a'], 'ends_at' => time() + 3600, 'uses' => 2])[0]]);
$is('it is never told again', [false, false, false], [str_contains($ask($anna, 'GET', $mine)[2], $key['key']), str_contains($ask($anna, 'GET', "$mine/log")[2], $key['key']), str_contains($ask($anna, 'GET', "$mine")[2], hash('sha256', $key['key']))]);
[$code, $card] = $ask(null, 'POST', '/extensions/teams/key', ['key' => $key['key']]);
$is('before the sign-in: name, from whom, until when', [200, ['accounts', 'by', 'ends_at', 'name', 'now']], [$code, (function ($k) { sort($k); return $k; })(array_keys($card))]);
$is('no account that way unless an administrator allows it', 409, $ask(null, 'POST', '/extensions/teams/account', ['key' => $key['key'], 'email' => 'gus@people.test'])[0]);
Options::save(['accounts' => true]);
$is('and then with a key only', [409, 200, true], [$ask(null, 'POST', '/extensions/teams/account', ['key' => str_repeat('a', 43), 'email' => 'gus@people.test'])[0], $ask(null, 'POST', '/extensions/teams/account', ['key' => $key['key'], 'email' => 'gus@people.test'])[0], User::query()->where('email', 'gus@people.test')->exists()]);
$is('somebody who is there already gets the same answer', 200, $ask(null, 'POST', '/extensions/teams/account', ['key' => $key['key'], 'email' => 'eve@people.test'])[0]);
$is('four in an hour', 429, $ask(null, 'POST', '/extensions/teams/account', ['key' => $key['key'], 'email' => 'x@people.test'])[0]);
$is('in', [200, $one->uuidShort, 200], [($in = $ask($ben, 'POST', "$mine/key/enter", ['key' => $key['key']]))[0], $in[1]['server'] ?? null, $ask($ben, 'GET', "/api/client/servers/$one->uuid")[0]]);
DB::table('teams_keys')->update(['ends_at' => time() - 1]);
$is('over: not one more answer, without waiting for the minute', [404, null], [$ask($ben, 'GET', "/api/client/servers/$one->uuid")[0], $has($one, $ben)]);
$tries = array_map(fn (): int => $ask($eve, 'POST', "$mine/key", ['key' => str_repeat('b', 43)])[0], range(1, 14));
$is('guessing ends soon', [409, 429], [$tries[0], $tries[13]]);
Cache::flush();
$tries = array_map(fn (): int => $ask(null, 'POST', '/extensions/teams/key', ['key' => str_repeat('b', 43)])[0], range(1, 14));
$is('and before the sign-in', [409, 429], [$tries[0], $tries[13]]);
Cache::flush();

// A key for programs may look and no more
$made = $anna->createToken('test', []);
$token = $made->accessToken->identifier.$made->plainTextToken;
$is('a program looks', 200, $ask($anna, 'GET', $mine)[0]);
$is('and gives nothing', [403, 403, 403], [$ask($anna, 'POST', "$mine/teams", ['name' => 'Robots'])[0], $ask($anna, 'PUT', "$mine/lines/$team[id]/$group[id]", ['rights' => ['file.read']])[0], $ask($anna, 'POST', "$mine/keys", ['name' => 'x', 'server' => $one->uuid, 'rights' => ['a'], 'ends_at' => time() + 3600, 'uses' => 2])[0]]);
$token = null;

// Administrators
$is('nobody else', [403, 403, 403], [$ask($anna, 'GET', $admin)[0], $ask($anna, 'PUT', "$admin/options", [])[0], $ask($anna, 'GET', "$admin/log")[0]]);
[$code, $all] = $ask($root, 'GET', $admin);
$is('all maps', [200, 'anna', 1, 1, false], [$code, $all['owners'][0]['username'], $all['owners'][0]['groups'], $all['owners'][0]['teams'], isset($all['options']['rested'])]);
$ask($anna, 'POST', "$mine/teams/$team[id]/people", ['email' => 'ben@people.test']);
$is('one person', ['one', 'anna', 'team'], (fn ($a) => [$a[1]['servers'][0]['name'], $a[1]['servers'][0]['from'][0]['by'], $a[1]['servers'][0]['from'][0]['kind']])($ask($root, 'GET', "$admin/person", ['who' => 'ben@people.test'])));
$is('nobody of that name', null, $ask($root, 'GET', "$admin/person", ['who' => 'nobody'])[1]['user']);
$is('stop', [200, null], [$ask($root, 'PUT', "$admin/owners/$anna->id", ['stop' => true])[0], $has($one, $ben)]);
$is('go', [200, 2], [$ask($root, 'PUT', "$admin/owners/$anna->id", ['stop' => false])[0], count($has($one, $ben) ?? [])]);
$new = ['who' => 'admins', 'keys' => true, 'key_days' => 3, 'key_uses' => 5, 'accounts' => false, 'keep' => 30, 'removed' => 'leave'];
$is('settings', [200, 'leave', 422], [$ask($root, 'PUT', "$admin/options", $new)[0], Options::get('removed'), $ask($root, 'PUT', "$admin/options", ['key_days' => 0] + $new)[0]]);
$is('only administrators begin', ['closed', 200], [$ask($eve, 'POST', "$mine/teams", ['name' => 'Mine'])[1]['word'] ?? null, $ask($anna, 'POST', "$mine/teams", ['name' => 'Goes on'])[0]]);
$is('compare everything', 200, $ask($root, 'POST', "$admin/again")[0]);
$is('the whole record', [200, 'anna'], (fn ($a) => [$a[0], $a[1]['rows'][0]['owner']])($ask($root, 'GET', "$admin/log")));

// On the page "Users"
$here = "/api/client/servers/$one->uuid/extensions/teams";
$is('who is here', [200, 'ben', 403], [($a = $ask($anna, 'GET', $here))[0], $a[1]['people'][0]['username'] ?? null, $ask($ben, 'GET', $here)[0]]);

// What the siblings hear
$offers = new class
{
    public array $all = [];

    public function add(string $extension, string $name, array $texts, array $example = [], bool $owner = false): void
    {
        $this->all[$name] = $texts;
    }
};
event('hooks.offers', $offers);
$is('offers for Hooks, in every language', [4, count(Teams\Words::LANGUAGES), false], [count($offers->all), count($offers->all['key.made']), str_contains(json_encode($offers->all), 'hooks.')]);
app('translator')->setLocale('de');
$is('the activity log has words', 'Hat den Gastschlüssel X angelegt', __('activity.server.teams.key-made', ['key' => 'X']));
$end();
