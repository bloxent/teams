<?php

// On a real panel with a real node: every way somebody can still get in, or get more, after it was taken from them. tests/run.sh <panel>
declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Teams\Options;

require __DIR__.'/stand.php';
Options::save(['who' => 'all', 'keys' => true, 'key_days' => 30, 'key_uses' => 25, 'accounts' => false, 'removed' => 'take']);
[$anna, $ben, $cleo, $dora, $gus, $zoe, $root] = [$person('anna'), $person('ben'), $person('cleo'), $person('dora'), $person('gus'), $person('zoe'), $person('root', true)];
[$oak, $elm, $far] = [$server('oak', $anna), $server('elm', $anna), $server('far', $zoe)];
$is('the servers are installed', true, $until(fn (): bool => Server::query()->whereKey([$oak->id, $elm->id, $far->id])->whereNull('status')->count() === 3, 180));
$see = 'websocket.connect';
$at = fn (Server $server): string => "api/client/servers/$server->uuid";
/** Everything that says whether somebody is in. */
$in = fn ($user, Server $server): array => [
    $ask($user, 'GET', $at($server))->status(), $ask($user, 'GET', $at($server).'/websocket')->status(), $ask($user, 'GET', $at($server).'/resources')->status(),
    $ask($user, 'GET', $at($server).'/files/list', ['directory' => '/'])->status(), $ask($user, 'POST', $at($server).'/command', ['command' => 'x'])->status() < 400 || $ask($user, 'POST', $at($server).'/command', ['command' => 'x'])->status() === 502,
    collect($ask($user, 'GET', 'api/client')->json('data'))->contains(fn (array $one): bool => $one['attributes']['uuid'] === $server->uuid),
    collect($ask($user, 'GET', 'api/client', ['filter' => ['*' => $server->name]])->json('data'))->contains(fn (array $one): bool => $one['attributes']['uuid'] === $server->uuid),
];
$out = [404, 404, 404, 404, false, false, false];
/** As the node asks the panel when somebody comes by SFTP. */
$sftp = function ($user, Server $server) use ($secret): array {
    $node = $server->node;
    $said = Http::withToken("$node->daemon_token_id.".$node->getDecryptedKey(), 'Bearer')->withHeaders(['Accept' => 'application/vnd.pterodactyl.v1+json'])
        ->post('http://localhost/api/remote/sftp/auth', ['type' => 'password', 'username' => "$user->username.$server->uuidShort", 'password' => $secret, 'ip' => '127.0.0.9', 'session_id' => bin2hex(random_bytes(8)), 'client_version' => 'SSH-2.0-test']);

    return [$said->status(), $said->json('permissions')];
};

// A map, as the page makes it
$is('nobody sees anything before', $out, $in($ben, $oak));
$group = $ask($anna, 'POST', "$mine/groups", ['name' => 'Wood', 'servers' => [$oak->uuid]])->json('id');
$team = $ask($anna, 'POST', "$mine/teams", ['name' => 'Builders'])->json('id');
$is('ben joins', 200, $ask($anna, 'POST', "$mine/teams/$team/people", ['email' => $ben->email])->status());
$rights = [$see, 'control.console', 'file.read', 'file.read-content', 'file.sftp'];
$is('a line', 200, $ask($anna, 'PUT', "$mine/lines/$team/$group", ['rights' => $rights])->status());
$is('ben is in, by every way', [200, 200, 200, 200, true, true, true], $in($ben, $oak));
$is('and not beside it', $out, $in($ben, $elm));
$is('SFTP lets him in with these rights and no more', [200, ['file.read', 'file.read-content', 'file.sftp']], (fn ($a) => [$a[0], collect($a[1])->filter(fn ($one) => str_starts_with($one, 'file.'))->sort()->values()->all()])($sftp($ben, $oak)));
$is('the page Users says what it says to anybody', 403, $ask($ben, 'GET', $at($oak).'/users')->status());

// A new server in the group, by itself
$ask($anna, 'PUT', "$mine/groups/$group", ['name' => 'Wood', 'servers' => [$oak->uuid, $elm->uuid]]);
$is('a new server in the group', 200, $ask($ben, 'GET', $at($elm))->status());

// An open console: taken away while somebody looks
$web = $ask($ben, 'GET', $at($oak).'/websocket')->json('data');
$open = $console($web);
$is('the console is open', true, $open->hears('auth success'));
$is('leaving the team', 200, $ask($anna, 'DELETE', "$mine/teams/$team/people/$ben->id")->status());
$is('the console is closed at once', true, $open->closed(6) || $open->hears('token expired', 1) || $open->hears('jwt', 1));
echo '  (the open console, after '.mb_substr((string) preg_replace('/[^\x20-\x7e]/', '', $open->heard), -160)." )\n";
$again = $console($web);
$is('the old word opens none any more', false, $again->hears('auth success', 3));
$is('ben is out, by every way', $out, $in($ben, $oak));
$is('also on the second server', $out, $in($ben, $elm));
$is('and by SFTP', true, $sftp($ben, $oak)[0] >= 400);
$is('nothing is left of him', [0, 0], [Subuser::query()->where('user_id', $ben->id)->count(), DB::table('teams_held')->where('user_id', $ben->id)->count()]);

// Taking only some rights: the open console loses them too
$ask($anna, 'POST', "$mine/teams/$team/people", ['email' => $ben->email]);
$open = $console($ask($ben, 'GET', $at($oak).'/websocket')->json('data'));
$is('open again', true, $open->hears('auth success'));
$is('fewer rights', 200, $ask($anna, 'PUT', "$mine/lines/$team/$group", ['rights' => [$see], 'version' => 1])->status());
$is('the open console with the old rights is closed', true, $open->closed(6));
$is('a command is refused', 403, $ask($ben, 'POST', $at($oak).'/command', ['command' => 'x'])->status());

// More than the giver has. Dora may manage people on oak by hand, but has no files.
$is('by hand', true, $ask($anna, 'POST', $at($oak).'/users', ['email' => $dora->email, 'permissions' => $all = [$see, 'control.console', 'user.read', 'user.create', 'user.update', 'user.delete']])->successful());
$her = $ask($dora, 'POST', "$mine/groups", ['name' => 'Mine', 'servers' => [$oak->uuid]])->json('id');
$is('no group of a server without the right', 409, $ask($dora, 'POST', "$mine/groups", ['name' => 'Other', 'servers' => [$elm->uuid]])->status());
$is('no group of a server of a stranger', 409, $ask($anna, 'POST', "$mine/groups", ['name' => 'Far', 'servers' => [$far->uuid]])->status());
$hers = $ask($dora, 'POST', "$mine/teams", ['name' => 'Helpers'])->json('id');
$ask($dora, 'POST', "$mine/teams/$hers/people", ['email' => $cleo->email]);
$is('a right she does not have', 409, $ask($dora, 'PUT', "$mine/lines/$hers/$her", ['rights' => [$see, 'file.read']])->status());
$is('nothing came of it', null, $has($oak, $cleo));
// Rights that do not exist (an extension may be gone since the page was opened) are left out, and never written anywhere.
$ask($dora, 'PUT', "$mine/lines/$hers/$her", ['rights' => ['file.everything', '*', 'file.*', 'admin']]);
$is('what does not exist gives nothing but "see"', [[$see], false], [$has($oak, $cleo) ?? [$see], str_contains(DB::table('teams_lines')->where('team_id', $hers)->pluck('rights')->implode(' '), 'file')]);
$ask($dora, 'DELETE', "$mine/lines/$hers/$her");
$is('and is gone again', null, $has($oak, $cleo));
$is('what she has', 200, $ask($dora, 'PUT', "$mine/lines/$hers/$her", ['rights' => [$see, 'control.console', 'user.read', 'user.create', 'user.update', 'user.delete']])->status());
$is('cleo has it', 6, count($has($oak, $cleo) ?? []));
$is('cleo can not pass it on: it is not by hand', 409, $ask($cleo, 'POST', "$mine/groups", ['name' => 'x', 'servers' => [$oak->uuid]])->status());
$is('nor open the map of dora or anna', [true, true], [$ask($cleo, 'GET', $mine, ['of' => $dora->id])->status() >= 400 || $ask($cleo, 'GET', $mine, ['of' => $dora->id])->json('owner.id') === $cleo->id, $ask($cleo, 'GET', $mine, ['of' => $anna->id])->status() >= 400 || $ask($cleo, 'GET', $mine, ['of' => $anna->id])->json('owner.id') === $cleo->id]);
// By the page Users somebody with these rights may do what the panel lets them, and not more
$up = $ask($cleo, 'POST', $at($oak).'/users/'.$dora->uuid, ['permissions' => [$see, 'file.read', 'control.stop']]);
$is('by the page Users nobody gives what they do not have', false, in_array('file.read', $has($oak, $dora) ?? [], true));
$up = $ask($cleo, 'POST', $at($oak).'/users/'.$cleo->uuid, ['permissions' => [$see, 'file.read', 'file.sftp']]);
$is('nor to themselves', false, in_array('file.read', $has($oak, $cleo) ?? [], true));
// Dora loses one right: what she passed on goes too
$is('dora has less by hand', 200, $ask($anna, 'POST', $at($oak).'/users/'.$dora->uuid, ['permissions' => [$see, 'user.read', 'user.create', 'user.update', 'user.delete']])->status());
$is('so has cleo', [true, false], [$until(fn (): bool => ! in_array('control.console', $has($oak, $cleo) ?? [], true), 20), in_array('control.console', $has($oak, $cleo) ?? [], true)]);
$is('dora is taken out by hand', 204, $ask($anna, 'DELETE', $at($oak).'/users/'.$dora->uuid)->status());
$is('cleo is out as well', [true, $out], [$until(fn (): bool => $has($oak, $cleo) === null, 20), $in($cleo, $oak)]);

// Numbers of others in the address
$far1 = $ask($zoe, 'POST', "$mine/groups", ['name' => 'Far', 'servers' => [$far->uuid]])->json('id');
$far2 = $ask($zoe, 'POST', "$mine/teams", ['name' => 'Theirs'])->json('id');
$key = $ask($zoe, 'POST', "$mine/keys", ['name' => 'Hers', 'server' => $far->uuid, 'rights' => [$see], 'ends_at' => time() + 3600, 'uses' => 2]);
$is('a key of zoe', [200, 43], [$key->status(), strlen((string) $key->json('key'))]);
$kid = $key->json('id');
$no = fn ($answer): bool => $answer->status() >= 400 && $answer->status() < 500;
$is('nothing of hers can be touched', array_fill(0, 12, true), [
    $no($ask($anna, 'PUT', "$mine/groups/$far1", ['name' => 'x'])), $no($ask($anna, 'DELETE', "$mine/groups/$far1")), $no($ask($anna, 'PUT', "$mine/teams/$far2", ['name' => 'x'])), $no($ask($anna, 'DELETE', "$mine/teams/$far2")),
    $no($ask($anna, 'POST', "$mine/teams/$far2/people", ['email' => $anna->email])), $no($ask($anna, 'PUT', "$mine/lines/$team/$far1", ['rights' => [$see]])), $no($ask($anna, 'PUT', "$mine/lines/$far2/$group", ['rights' => [$see]])),
    $no($ask($anna, 'PUT', "$mine/keys/$kid", ['ends_at' => time() + 9999, 'uses' => 9])), $no($ask($anna, 'POST', "$mine/keys/$kid/link")), $no($ask($anna, 'DELETE', "$mine/keys/$kid")), $no($ask($anna, 'DELETE', "$mine/keys/$kid/guests/$anna->id")), $no($ask($anna, 'POST', "$mine/again", ['server' => $far->id, 'user' => $anna->id])),
]);
$is('no other map by ?of=', true, $ask($anna, 'POST', "$mine/teams?of=$zoe->id", ['name' => 'Inside'])->status() >= 400 || DB::table('teams_teams')->where(['owner_id' => $zoe->id, 'name' => 'Inside'])->doesntExist());
$is('no address of administrators', [403, 403], [$ask($anna, 'GET', 'api/admin/extensions/teams')->status(), $ask($anna, 'PUT', 'api/admin/extensions/teams/options', ['who' => 'all'])->status()]);
$is('an administrator opens it', $zoe->id, $ask($root, 'GET', $mine, ['of' => $zoe->id])->json('owner.id'));
$is('without signing in there is nothing', [401, true], [$ask(null, 'GET', $mine)->status(), $ask(null, 'PUT', "$mine/lines/$team/$group", ['rights' => [$see]])->status() >= 401]);
// A key for programs looks and changes nothing
$made = $anna->createToken('teamsx', []);
$bot = fn (string $method, string $path, array $data = []): int => Http::withToken($made->accessToken->identifier.$made->plainTextToken)->acceptJson()->send($method, "http://localhost/$path", $method === 'GET' ? [] : ['json' => $data])->status();
$is('a key for programs', [200, 403, 403], [$bot('GET', $mine), $bot('POST', "$mine/teams", ['name' => 'Bot']), $bot('DELETE', "$mine/teams/$team")]);

// The guest key: short, on a real clock
$secretKey = $key->json('key');
$is('only its hash is kept', [false, true], [str_contains(json_encode(DB::table('teams_keys')->get()), $secretKey), DB::table('teams_keys')->where('id', $kid)->value('hash') === hash('sha256', $secretKey) || strlen((string) DB::table('teams_keys')->where('id', $kid)->value('hash')) >= 32]);
$bad = $ask($zoe, 'POST', "$mine/keys", ['name' => 'Bad', 'server' => $far->uuid, 'rights' => [$see, 'user.create', 'user.update'], 'ends_at' => time() + 3600, 'uses' => 1])->json('id');
$is('rights over users are never in a key', false, str_contains((string) DB::table('teams_keys')->where('id', $bad)->value('rights'), 'user.'));
$is('a guest looks and is not in yet', ['Hers', null], [$ask($gus, 'POST', "$mine/key", ['key' => $secretKey])->json('name'), $has($far, $gus)]);
$is('and enters', [200, 200], [$ask($gus, 'POST', "$mine/key/enter", ['key' => $secretKey])->status(), $ask($gus, 'GET', $at($far))->status()]);
$is('a guest gives nothing on', 409, $ask($gus, 'POST', "$mine/groups", ['name' => 'x', 'servers' => [$far->uuid]])->status());
$guest = $console($ask($gus, 'GET', $at($far).'/websocket')->json('data'));
$is('his console is open', true, $guest->hears('auth success'));
// The end comes: in the database only, as if the time had passed
$ends = time() + 4;
DB::table('teams_keys')->where('id', $kid)->update(['ends_at' => $ends]);
DB::table('teams_held')->where('user_id', $gus->id)->update(['ends_at' => $ends]);
$is('a second before the end he is in', 200, $ask($gus, 'GET', $at($far))->status());
time_sleep_until($ends + 0.2);
$is('a moment after it he is not', 404, $ask($gus, 'GET', $at($far))->status());
$is('his console closes with that', true, $guest->closed(6));
$is('out, by every way', [$out, true], [$in($gus, $far), $sftp($gus, $far)[0] >= 400]);
$is('the key opens nothing more', [true, null], [$no($ask($gus, 'POST', "$mine/key/enter", ['key' => $secretKey])), $has($far, $gus)]);

// The same with nobody asking for anything: the scheduler alone closes the console
$second = $ask($zoe, 'POST', "$mine/keys", ['name' => 'Quiet', 'server' => $far->uuid, 'rights' => [$see], 'ends_at' => time() + 3600, 'uses' => 1])->json();
$ask($gus, 'POST', "$mine/key/enter", ['key' => $second['key']]);
$guest = $console($ask($gus, 'GET', $at($far).'/websocket')->json('data'));
$is('open once more', true, $guest->hears('auth success'));
$is('one use only', true, $no($ask($ben, 'POST', "$mine/key/enter", ['key' => $second['key']])));
DB::table('teams_keys')->where('id', $second['id'])->update(['ends_at' => time() + 1]);
DB::table('teams_held')->where('user_id', $gus->id)->update(['ends_at' => time() + 1]);
$from = microtime(true);
$closed = $guest->closed(100);
$is('the scheduler closes the console by itself', true, $closed);
echo '  (after '.round(microtime(true) - $from)." seconds)\n";
$is('and the entry is gone', null, $has($far, $gus));
// Guessing
$tries = array_map(fn (): int => $ask($cleo, 'POST', "$mine/key", ['key' => Illuminate\Support\Str::random(43)])->status(), range(1, 15));
$is('guessing ends after twelve', [true, 429], [! in_array(200, $tries, true), $tries[14]]);

// Another owner
$ask($zoe, 'POST', "$mine/teams/$far2/people", ['email' => $ben->email]);
$ask($zoe, 'PUT', "$mine/lines/$far2/$far1", ['rights' => [$see]]);
$is('ben is on far', 200, $ask($ben, 'GET', $at($far))->status());
app(Pterodactyl\Contracts\Servers\UpdatesServerDetails::class)->update($far->fresh(), ['name' => $far->name, 'owner_id' => $anna->id, 'external_id' => null, 'description' => '']);
$is('with the new owner he is not', [true, 404], [$until(fn (): bool => $has($far, $ben) === null, 90), $ask($ben, 'GET', $at($far))->status()]);
// Suspended: the panel says so to everybody, and the rights stay
$ask($anna, 'POST', "$mine/teams/$team/people", ['email' => $cleo->email]);
$oak->fresh()->forceFill(['status' => 'suspended'])->saveQuietly();
$is('suspended', 409, $ask($cleo, 'GET', $at($oak).'/websocket')->status());
$oak->fresh()->forceFill(['status' => null])->saveQuietly();
$is('and back', 200, $ask($cleo, 'GET', $at($oak).'/websocket')->status());
// The server goes: nothing is left
$name = $elm->id;
app(Pterodactyl\Contracts\Servers\DeletesServers::class)->withForce()->delete($elm->fresh());
$is('a deleted server leaves nothing', [0, 0, 200], [DB::table('teams_held')->where('server_id', $name)->count(), DB::table('teams_places')->where('server_id', $name)->count(), $ask($anna, 'GET', $mine)->status()]);
// Stopped by an administrator
$is('stopped by an administrator', 200, $ask($root, 'PUT', "api/admin/extensions/teams/owners/$anna->id", ['stop' => true])->status());
$is('everybody is out', true, $until(fn (): bool => $has($oak, $cleo) === null && $has($oak, $ben) === null, 20));
$ask($anna, 'POST', "$mine/teams/$team/people", ['email' => $gus->email]);
$is('she may go on with her map, and it gives nothing', [null, true], [$has($oak, $gus), $no($ask($anna, 'PUT', "api/admin/extensions/teams/owners/$anna->id", ['stop' => false]))]);
$ask($root, 'PUT', "api/admin/extensions/teams/owners/$anna->id", ['stop' => false]);
$is('and in again', true, $until(fn (): bool => $has($oak, $cleo) === [$see], 20));
$end();
