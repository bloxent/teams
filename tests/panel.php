<?php

// Maps, keys and the panel's own entries, with the panel's own actions. Wings is asked through the panel's job, which is counted here and not sent.
declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;
use Pterodactyl\Notifications\AddedToServer;
use Pterodactyl\Contracts\Servers\UpdatesServerDetails;
use Teams\Clock;
use Teams\Engine;
use Teams\Guest;
use Teams\Leaving;
use Teams\Letter;
use Teams\Log;
use Teams\Options;
use Teams\Page;
use Teams\Todo;
use Teams\Want;

require __DIR__.'/tools.php';
$see = 'websocket.connect';
$r = fn (string ...$some): array => Teams\Hand::list([...$some, 'websocket.connect']);
[$anna, $ben, $cleo, $dan, $eve, $root] = [$person('anna'), $person('ben'), $person('cleo'), $person('dan'), $person('eve'), $person('root', true)];
[$one, $two, $far] = [$server('one', $anna), $server('two', $anna), $server('far', $eve)];

// A line gives, on every server of the group and to everybody in the team
$group = $by($anna)->group(null, 'Games', false, [$one->uuid, $two->uuid]);
$team = $by($anna)->team(null, 'Builders');
$by($anna)->join($team, 'ben@people.test', null, false);
$is('a team without a line gives nothing', null, $has($one, $ben));
$by($anna)->line($team, $group, ['control.console', 'file.read', 'no.such'], null);
$is('a line gives on both servers', [$r('control.console', 'file.read'), $r('control.console', 'file.read')], [$has($one, $ben), $has($two, $ben)]);
$by($anna)->join($team, 'cleo@people.test', null, false);
$is('somebody new in the team', $r('control.console', 'file.read'), $has($two, $cleo));
$three = $server('three', $anna);
$is('a new server is not in a group of chosen ones', null, $has($three, $ben));
$by($anna)->group($group, 'Games', null, [$one->uuid, $two->uuid, $three->uuid]);
$is('a server put into the group', $r('control.console', 'file.read'), $has($three, $ben));
$by($anna)->group($group, 'Games', null, [$one->uuid, $three->uuid]);
$is('a server taken out of the group', null, $has($two, $ben));
Illuminate\Support\Facades\Cache::getStore()->locks = []; // a job for them is waiting already, and one is enough
$was = $closed();
$version = (int) DB::table('teams_lines')->value('version');
$by($anna)->line($team, $group, ['control.console'], $version);
$is('fewer rights', $r('control.console'), $has($one, $ben));
$is('open consoles are closed', true, $closed() > $was);
$is('somebody else was quicker', 'meanwhile', $word(fn () => $by($anna)->line($team, $group, ['file.read'], $version)));

// "Every" follows by itself
$every = $by($anna)->group(null, 'All', true, null);
$mods = $by($anna)->team(null, 'Mods');
$by($anna)->join($mods, 'ben@people.test', null, false);
$by($anna)->line($mods, $every, ['control.start', 'control.console'], null);
$is('two teams on one server', $r('control.console', 'control.start'), $has($one, $ben));
$four = $server('four', $anna);
$is('a new server by itself', $r('control.console', 'control.start'), $has($four, $ben));
$by($anna)->cut($mods, $every);
$is('one of two teams gone: the other still gives', [$r('control.console'), null], [$has($one, $ben), $has($four, $ben)]);
$by($anna)->line($mods, $every, ['control.start', 'control.console'], null);
$by($anna)->leave($team, $ben->id);
$is('out of one team', $r('control.console', 'control.start'), $has($one, $ben));

// By hand on the page "Users"
$hand($three, $dan, ['file.read', $see]);
$by($anna)->join($mods, 'dan@people.test', null, false);
$is('beside what was given by hand', $r('file.read', 'control.console', 'control.start'), $has($three, $dan));
$by($anna)->leave($mods, $dan->id);
$is('what was given by hand is as before', $r('file.read'), $has($three, $dan));
$is('and nothing is left where there was nothing', null, $has($one, $dan));
$hand($one, $ben, ['control.start', $see]);
$by($anna)->line($mods, $every, ['control.start', 'control.console', 'file.read'], 1);
$is('taken away by hand stays away, new ones come', $r('control.start', 'file.read'), $has($one, $ben));
$is('and the map says so', [['control.console'], false], (fn ($n) => [$n[0]['off'], $n[0]['out']])(Page::map($anna, $anna)['notes']));
$hand($one, $ben, null);
Engine::run();
Clock::night();
Engine::run();
$is('taken out by hand stays out', null, $has($one, $ben));
$by($anna)->giveAgain($one->id, $ben->id);
$is('until it is given again', $r('control.start', 'file.read', 'control.console'), $has($one, $ben));
$is('no notes any more', [], Page::map($anna, $anna)['notes']);

// Nobody gives what they do not have
$is('a server of somebody else', 'server', $word(fn () => $by($anna)->group($group, 'Games', null, [$far->uuid])));
$is('somebody without a server cannot begin with one', 'server', $word(fn () => $by($ben)->group(null, 'Mine', false, [$one->uuid])));
$hand($far, $dan, ['user.create', 'user.update', 'user.delete', 'file.read', $see]);
$dans = $by($dan)->group(null, 'Far', false, [$far->uuid]);
$his = $by($dan)->team(null, 'His');
$by($dan)->join($his, 'cleo@people.test', null, false);
$is('more than they have', 'not_yours', $word(fn () => $by($dan)->line($his, $dans, ['file.delete'], null)));
$by($dan)->line($his, $dans, ['file.read', 'user.create'], null);
$is('what they have by hand', $r('file.read', 'user.create'), $has($far, $cleo));
$is('what came from a team is not passed on', 'server', $word(fn () => $by($cleo)->group(null, 'Hers', false, [$far->uuid])));
$hand($far, $dan, ['user.create', 'user.update', 'user.delete', $see]);
Engine::run();
$is('they lose one: those behind them too', $r('user.create'), $has($far, $cleo));
$hand($far, $dan, null);
Engine::run();
$is('they are out: nobody has anything', null, $has($far, $cleo));
$is('somebody else at the map', ['gone', 'gone', 'gone', 'gone', 'gone'], [
    $word(fn () => $by($anna, $ben)->line($mods, $every, ['file.read'], 2)), $word(fn () => $by($anna, $ben)->cut($mods, $every)), $word(fn () => $by($anna, $ben)->dropTeam($mods)),
    $word(fn () => $by($anna, $ben)->join($mods, 'eve@people.test', null, false)), $word(fn () => $by($ben)->line($mods, $every, ['file.read'], 2)),
]);

// Somebody who leads a team
$by($anna)->join($mods, 'eve@people.test', null, true);
$by($anna, $eve)->join($mods, 'cleo@people.test', null, true);
$is('takes somebody in, but not as another one who leads', [true, false], [DB::table('teams_people')->where(['team_id' => $mods, 'user_id' => $cleo->id])->exists(), (bool) DB::table('teams_people')->where(['team_id' => $mods, 'user_id' => $cleo->id])->value('leads')]);
$is('not into another team', 'gone', $word(fn () => $by($anna, $eve)->join($team, 'dan@people.test', null, false)));
$is('nothing else on the map', ['gone', 'gone', 'gone'], [$word(fn () => $by($anna, $eve)->team($mods, 'Mine now')), $word(fn () => $by($anna, $eve)->group(null, 'x', true, null)), $word(fn () => $by($anna, $eve)->key('k', $every, null, ['file.read'], time() + 3600, 1))]);
$by($anna, $eve)->leave($mods, $cleo->id);
$is('takes them out', null, $has($four, $cleo));
$by($anna)->member($mods, $eve->id, null, false);
$is('and not after that', 'gone', $word(fn () => $by($anna, $eve)->join($mods, 'cleo@people.test', null, false)));
$by($anna, $eve)->leave($mods, $eve->id);
$is('everybody may go', null, $has($four, $eve));

// Time
$by($anna)->join($mods, 'dan@people.test', time() + 3600, false);
$is('for an hour', $r('control.start', 'file.read', 'control.console'), $has($four, $dan));
DB::table('teams_people')->where('user_id', $dan->id)->where('team_id', $mods)->update(['until' => time() - 1]);
$is('the time is over: it is due', true, Clock::due());
Clock::before();
$is('the time is over', [null, false], [$has($four, $dan), DB::table('teams_people')->where(['user_id' => $dan->id, 'team_id' => $mods])->exists()]);

// Keys
$made = $by($anna)->key('Fix the map', null, $four->uuid, ['control.console', 'file.read', 'user.create'], time() + 7200, 1);
$row = DB::table('teams_keys')->where('id', $made['id'])->first();
$is('only a hash is kept', [true, false], [$row->hash === hash('sha256', $made['key']), str_contains(json_encode([DB::table('teams_keys')->get(), DB::table('teams_log')->get(), DB::table('activity_logs')->get(), Page::map($anna, $anna)]), $made['key'])]);
$before = Guest::look($made['key'], null);
$is('before the sign-in it says little', ['name', 'by', 'ends_at', 'now', 'accounts'], array_keys($before));
$is('what the card says', ['open', ['four'], ['websocket.connect', 'control.console', 'file.read']], (fn ($c) => [$c['state'], $c['servers'], $c['rights']])(Guest::look($made['key'], $dan)));
$is('one server to go to', $four->uuidShort, Guest::enter($made['key'], $dan));
$is('the guest has it, and never rights over people', $r('control.console', 'file.read'), $has($four, $dan));
$is('twice is once', [$four->uuidShort, 1], [Guest::enter($made['key'], $dan), (int) DB::table('teams_keys')->where('id', $made['id'])->value('used')]);
$is('it was for one', 'key_full', $word(fn () => Guest::enter($made['key'], $eve)));
$is('one\'s own', 'key_yours', $word(fn () => Guest::enter($made['key'], $anna)));
$by($anna)->extend($made['id'], time() + 7200, 2);
$again = $by($anna)->again($made['id']);
$is('a new link: the old one is dead', 'key', $word(fn () => Guest::enter($made['key'], $eve)));
Guest::enter($again, $eve);
$by($anna)->dropGuest($made['id'], $dan->id);
$is('one guest out, the other in', [null, $r('control.console', 'file.read')], [$has($four, $dan), $has($four, $eve)]);
$is('and out is out', 'key_out', $word(fn () => Guest::enter($again, $dan)));
Options::save(['keys' => false]);
Todo::key($made['id'], null, true);
Engine::run();
$is('keys switched off', [null, 'key', 'keys_closed'], [$has($four, $eve), $word(fn () => Guest::look($again, $eve)), $word(fn () => $by($anna)->key('x', null, $four->uuid, [], time() + 600, 1))]);
Options::save(['keys' => true]);
Todo::key($made['id'], null);
Engine::run();
$is('and on again', $r('control.console', 'file.read'), $has($four, $eve));
Illuminate\Support\Facades\Cache::getStore()->locks = []; // a job for them is waiting already, and one is enough
$was = $closed();
DB::table('teams_keys')->where('id', $made['id'])->update(['ends_at' => time() - 1]);
Clock::before();
$is('the end comes by itself', [null, true, 'key'], [$has($four, $eve), $closed() > $was, $word(fn () => Guest::enter($again, $eve))]);
$is('it stands in the panel\'s log', ['server:teams.key-made', 'server:teams.key-used', 'server:teams.key-used', 'server:teams.key-over'], DB::table('activity_logs')->where('event', 'like', 'server:teams.%')->orderBy('id')->pluck('event')->all());
$is('too long', 'key_days', $word(fn () => $by($anna)->key('x', null, $four->uuid, [], time() + 400 * 86400, 1)));
$is('longer and longer does not work either', 'key_days', $word(function () use ($by, $anna, $four): void {
    $k = $by($anna)->key('y', null, $four->uuid, [], time() + 600, 1);
    DB::table('teams_keys')->where('id', $k['id'])->update(['made_at' => time() - 29 * 86400]);
    $by($anna)->extend($k['id'], time() + 2 * 86400, 1);
}));
$is('in the past', 'past', $word(fn () => $by($anna)->key('x', null, $four->uuid, [], time() - 5, 1)));
$whole = $by($anna)->key('All of it', $every, null, ['control.start'], time() + 3600, 5);
$is('several servers: no single one to go to', null, Guest::enter($whole['key'], $dan));
$is('a key for a group', [$r('control.start'), $r('control.start')], [$has($one, $dan), $has($four, $dan)]);
$five = $server('five', $anna);
$is('and for a server that came later', $r('control.start'), $has($five, $dan));

// An administrator stops a map
$is('not without being one', 'gone', $word(fn () => $by($anna, $ben)->stop(true)));
$by($anna, $root)->stop(true);
$is('stopped', [null, null, true], [$has($one, $ben), $has($one, $dan), Page::map($anna, $anna)['stopped']]);
$by($anna, $root)->stop(false);
$is('and on', [$r('control.start', 'file.read', 'control.console'), $r('control.start')], [$has($one, $ben), $has($one, $dan)]);

// Another owner
$single = $by($anna)->key('Only four', null, $four->uuid, ['file.read'], time() + 3600, 5);
app(UpdatesServerDetails::class)->update($four, ['owner_id' => $eve->id, 'name' => 'four', 'description' => '', 'external_id' => null]);
Engine::run();
$is('the server went to somebody else: nothing of the old owner is left', [null, null, null], [$has($four, $ben), $has($four, $dan), $has($four, $anna)]);
$is('and the key for it has ended', 'key', $word(fn () => Guest::look($single['key'], $dan)));
app(UpdatesServerDetails::class)->update($three, ['owner_id' => $eve->id, 'name' => 'three', 'description' => '', 'external_id' => null]);
Engine::run();
$is('chosen servers leave the group', [false, $r('file.read')], [DB::table('teams_places')->where('server_id', $three->id)->exists(), $has($three, $dan)]);

// A person becomes an administrator, or is gone
$ben->fresh()->forceFill(['root_admin' => true])->save();
Engine::run();
$is('an administrator needs no entry', null, $has($one, $ben));
$ben->fresh()->forceFill(['root_admin' => false])->save();
Engine::run();
$is('and has it again after that', $r('control.start', 'file.read', 'control.console'), $has($one, $ben));
$sold = $server('sold', $anna);
$is('before it is deleted', 1, DB::table('teams_held')->where(['server_id' => $sold->id, 'user_id' => $ben->id])->count());
Subuser::query()->where('server_id', $sold->id)->delete();
$sold->delete();
$is('a deleted server leaves nothing', 0, DB::table('teams_held')->where('server_id', $sold->id)->count() + DB::table('teams_todo')->where('server_id', $sold->id)->count());
$fay = $person('fay');
$solo = $by($anna)->alone('fay@people.test', null);
$by($anna)->line($solo, $every, ['file.read'], null);
$is('somebody alone', $r('file.read'), $has($one, $fay));
Subuser::query()->where('user_id', $fay->id)->delete();
$fay->delete();
$is('a deleted person leaves nothing', [0, 0, 0], [DB::table('teams_teams')->where('id', $solo)->count(), DB::table('teams_people')->where('user_id', $fay->id)->count(), DB::table('teams_held')->where('user_id', $fay->id)->count()]);

// New people
$is('without a server nobody makes accounts', 'no_server', $word(function () use ($by, $cleo): void {
    $by($cleo)->alone('stranger@people.test', null);
}));
$by($anna)->join($mods, 'new.one@people.test', null, false);
$new = User::query()->where('email', 'new.one@people.test')->first();
$is('with one they do, as the panel does', [$r('control.start', 'file.read', 'control.console'), false], [$has($one, $new), $new->root_admin]);
$is('oneself', 'self', $word(fn () => $by($anna)->join($mods, 'anna@people.test', null, false)));
$is('twice', 'there', $word(fn () => $by($anna)->join($mods, 'ben@people.test', null, false)));
$is('one letter for a whole team, none for each server', [true, 0], [Illuminate\Support\Facades\Notification::sent($cleo, Letter::class)->count() > 0, Illuminate\Support\Facades\Notification::sent($cleo, AddedToServer::class)->count()]);

// Names, numbers, record
$is('the same name', 'name', $word(fn () => $by($anna)->team(null, 'Mods')));
$is('the record knows who', ['anna', 'line'], (fn ($rows) => [$rows[0]['actor'], $rows[0]['what']])(array_values(array_filter(Log::read($anna->id)['rows'], fn ($x) => $x['what'] === 'line'))));
$is('and about whom', true, collect(Log::read($anna->id, null, 'dan')['rows'])->every(fn ($x) => $x['actor'] === 'dan' || ($x['facts']['who'] ?? '') === 'dan'));
$is('page for one\'s own', ['four', 0], (fn ($m) => [$has($one, $ben) === null ? '' : 'four', count($m['keys'])])(Page::mine($ben)));
$is('who is here through Teams', true, collect(Page::server($one, $anna))->contains(fn ($x) => $x['username'] === 'ben' && $x['from'][0]['by'] === 'anna'));

// Switched off and on
$by($anna)->join($mods, 'cleo@people.test', time() + 86400, false);
$is('for a day', $r('control.start', 'file.read', 'control.console'), $has($one, $cleo));
Leaving::off();
$is('switched off: what ends is taken back, what lasts stays', [$r('control.console'), null, $r('control.start', 'file.read', 'control.console')], [$has($one, $cleo), $has($one, $dan), $has($one, $ben)]);
$is('and comes again', true, Clock::waits());
Clock::minute();
$is('on again', [$r('control.start', 'file.read', 'control.console'), $r('control.start')], [$has($one, $cleo), $has($one, $dan)]);

// Removed
$copy = file_get_contents(FILE);
$hand($one, $ben, ['control.start', 'file.read', 'control.console', 'backup.read', $see]);
Leaving::gone();
$is('removed: only the hand is left', [$r('backup.read'), null, null, $r('file.read')], [$has($one, $ben), $has($one, $cleo), $has($one, $dan), $has($three, $dan)]);
$is('and nothing of ours', [false, 0], [Schema::hasTable('teams_held'), DB::table('migrations')->where('migration', 'like', '%create_teams_tables')->count()]);
DB::purge();
file_put_contents(FILE, $copy);
DB::reconnect();
// On a large panel the rest goes in few steps. It has to come out the same.
$hand($one, $ben, ['control.start', 'file.read', 'control.console', 'backup.read', $see]);
Illuminate\Support\Facades\Queue::fake();
(new ReflectionMethod(Leaving::class, 'rest'))->invoke(null);
$is('the short way: only the hand is left', [$r('backup.read'), null, null, $r('file.read')], [$has($one, $ben), $has($one, $cleo), $has($one, $dan), $has($three, $dan)]);
$is('and the node hears of each of them once', [true, true], (fn ($jobs) => [$jobs->isNotEmpty(), $jobs->map(fn ($job) => $job->uniqueId())->unique()->count() === $jobs->count()])(Illuminate\Support\Facades\Queue::pushed(Pterodactyl\Jobs\RevokeSftpAccessJob::class)));
DB::purge();
file_put_contents(FILE, $copy);
DB::reconnect();
Options::save(['removed' => 'leave']);
Leaving::gone();
$is('removed, and left as they are', [$r('control.start', 'file.read', 'control.console'), $r('control.console'), null], [$has($one, $ben), $has($one, $cleo), $has($one, $dan)]);
Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true, '--path' => '/app/extensions/teams/database/migrations', '--realpath' => true]);
$end();
