<?php

// What every part of the tests needs: people, servers, and a way to ask.
declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Pterodactyl\Contracts\Subusers\CreatesSubusers;
use Pterodactyl\Contracts\Subusers\DeletesSubusers;
use Pterodactyl\Contracts\Subusers\UpdatesSubusers;
use Pterodactyl\Jobs\RevokeSftpAccessJob;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;
use Teams\Change;
use Teams\Refused;

require __DIR__.'/base.php';
Notification::fake();
Mail::fake();
Queue::fake([RevokeSftpAccessJob::class]);

$asked = $wrong = 0;
set_exception_handler(function (Throwable $trouble) use (&$asked): void {
    $here = collect($trouble->getTrace())->first(fn (array $step): bool => str_contains($step['file'] ?? '', '/tests/'));
    echo "STOPPED after $asked, at line ", $here['line'] ?? '?', ': ', $trouble::class, ' ', mb_substr($trouble->getMessage(), 0, 500), "\n";
    exit(1);
});
$is = function (string $what, mixed $want, mixed $got) use (&$asked, &$wrong): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what\n  want ", json_encode($want, JSON_UNESCAPED_UNICODE), "\n  got  ", json_encode($got, JSON_UNESCAPED_UNICODE), "\n";
    }
};
$word = function (callable $do): ?string {
    try {
        $do();

        return null;
    } catch (Refused $no) {
        return $no->word;
    }
};
$person = function (string $name, bool $admin = false): User {
    $user = new User;
    $user->forceFill(['uuid' => (string) Str::uuid(), 'username' => $name, 'email' => "$name@people.test", 'name_first' => $name, 'name_last' => 'x', 'password' => bcrypt('password'), 'language' => 'en', 'root_admin' => $admin])->saveQuietly();

    return $user->fresh();
};
DB::table('locations')->insert(['id' => 1, 'short' => 'x', 'long' => 'x']);
DB::table('nodes')->insert(['id' => 1, 'uuid' => (string) Str::uuid(), 'public' => 1, 'name' => 'node', 'location_id' => 1, 'fqdn' => 'node.test', 'scheme' => 'http', 'behind_proxy' => 0, 'maintenance_mode' => 0, 'memory' => 1, 'memory_overallocate' => 0, 'disk' => 1, 'disk_overallocate' => 0, 'upload_size' => 100, 'daemon_token_id' => Str::random(16), 'daemon_token' => encrypt(Str::random(64)), 'daemonListen' => 8080, 'daemonSFTP' => 2022, 'daemonBase' => '/x']);
DB::table('nests')->insert(['id' => 1, 'uuid' => (string) Str::uuid(), 'author' => 'a@b.test', 'name' => 'n']);
DB::table('eggs')->insert(['id' => 1, 'uuid' => (string) Str::uuid(), 'nest_id' => 1, 'author' => 'a@b.test', 'name' => 'egg', 'features' => null, 'docker_images' => '{"x":"x"}', 'startup' => 'x', 'config_files' => '{}', 'config_startup' => '{}', 'config_stop' => 'stop', 'script_is_privileged' => 1, 'script_entry' => 'x', 'script_container' => 'x', 'force_outgoing_ip' => 0]);
$server = function (string $name, User $owner): Server {
    static $port = 30000;
    $allocation = DB::table('allocations')->insertGetId(['node_id' => 1, 'ip' => '1.1.1.1', 'port' => ++$port]);
    $new = new Server;
    $new->forceFill(['uuid' => $id = (string) Str::uuid(), 'uuidShort' => substr($id, 0, 8), 'name' => $name, 'description' => '', 'owner_id' => $owner->id, 'node_id' => 1, 'allocation_id' => $allocation, 'egg_id' => 1, 'memory' => 1, 'swap' => 0, 'disk' => 1, 'io' => 500, 'cpu' => 0, 'startup' => 'x', 'image' => 'x', 'allocation_limit' => 5, 'database_limit' => 5, 'backup_limit' => 5, 'skip_scripts' => 0, 'oom_disabled' => 1, 'status' => null, 'installed_at' => now()]);
    Server::withoutEvents(fn () => $new->save());
    // The panel's own word about a new server, which its action sends too.
    event('eloquent.created: '.Server::class, $new);

    return $new->fresh();
};
/** The entry the panel has. */
$has = function (Server $server, User $user): ?array {
    $row = Subuser::query()->where(['server_id' => $server->id, 'user_id' => $user->id])->first()?->permissions;
    $row === null || sort($row);

    return $row;
};
/** By hand, as the page "Users" does it. */
$hand = function (Server $server, User $user, ?array $rights): void {
    $entry = Subuser::query()->where(['server_id' => $server->id, 'user_id' => $user->id])->first();
    match (true) {
        $rights === null => app(DeletesSubusers::class)->delete($server->fresh(), $entry),
        $entry === null => app(CreatesSubusers::class)->create($server->fresh(), $user->email, $rights),
        default => app(UpdatesSubusers::class)->update($server->fresh(), $entry, $rights),
    };
};
$by = fn (User $owner, ?User $actor = null): Change => new Change($owner->fresh(), ($actor ?? $owner)->fresh());
$closed = fn (): int => Queue::pushed(RevokeSftpAccessJob::class)->count();
$end = function () use (&$asked, &$wrong): never {
    $left = DB::table('teams_todo')->count();
    $left === 0 || ++$wrong && print("WRONG $left things are still to do: ".DB::table('teams_todo')->get()->toJson()."\n");
    echo basename($GLOBALS['argv'][0], '.php').": $asked asked, $wrong wrong\n";
    exit($wrong ? 1 : 0);
};
