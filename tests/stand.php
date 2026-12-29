<?php

// On a panel with a real node: people with sessions of their own, who come in by the front door as a browser does. Whatever begins with teamsx- is
// ours and goes away at the end. "php stand.php clean" takes it away as well. The settings of Teams stand as they were.
declare(strict_types=1);

use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Pterodactyl\Contracts\Servers\CreatesServers;
use Pterodactyl\Contracts\Servers\DeletesServers;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;
use Teams\Options;

ini_set('memory_limit', '1G');
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

const KEPT = '/tmp/teamsx-options.json';
$clean = function (): void {
    $ours = User::query()->where('username', 'like', 'teamsx-%')->pluck('id');
    foreach (['teams_owners' => 'user_id', 'teams_groups' => 'owner_id', 'teams_teams' => 'owner_id', 'teams_keys' => 'owner_id', 'teams_log' => 'owner_id', 'teams_todo' => 'user_id'] as $table => $column) {
        DB::table($table)->whereIn($column, $ours)->delete();
    }
    foreach (Server::query()->whereIn('owner_id', $ours)->get() as $one) {
        // Without a node behind it (tests/many.php) there is nothing to delete there.
        str_starts_with((string) $one->name, 'Teamsx row') ? $one->newQuery()->whereKey($one->id)->delete() : app(DeletesServers::class)->withForce()->delete($one);
    }
    DB::table('subusers')->whereIn('user_id', $ours)->delete();
    DB::table('teams_held')->whereIn('user_id', $ours)->delete();
    User::query()->whereKey($ours)->delete();
    Allocation::query()->where('ip_alias', 'teamsx')->delete();
    if (is_file(KEPT)) {
        Options::save(json_decode((string) file_get_contents(KEPT), true));
        unlink(KEPT);
    }
};
if (($argv[1] ?? '') === 'clean') {
    $clean();
    exit("Cleaned.\n");
}
$clean();
file_put_contents(KEPT, json_encode(Options::all()));

$asked = $wrong = 0;
set_exception_handler(function (Throwable $trouble) use (&$asked, $clean): void {
    $here = collect($trouble->getTrace())->first(fn (array $step): bool => str_contains($step['file'] ?? '', '/tests/'));
    echo "STOPPED after $asked, at line ", $here['line'] ?? $trouble->getLine(), ': ', $trouble::class, ' ', mb_substr($trouble->getMessage(), 0, 700), "\n";
    rescue($clean);
    exit(1);
});
$is = function (string $what, mixed $want, mixed $got) use (&$asked, &$wrong): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what\n  want ", json_encode($want, JSON_UNESCAPED_UNICODE), "\n  got  ", json_encode($got, JSON_UNESCAPED_UNICODE), "\n";
    }
};
$until = function (callable $good, int $seconds = 40): bool {
    for ($end = microtime(true) + $seconds; microtime(true) < $end; usleep(300_000)) {
        if ($good()) {
            return true;
        }
    }

    return false;
};
$secret = Str::random(20);
$word = bcrypt($secret);
$person = fn (string $name, bool $admin = false): User => User::query()->forceCreate(['uuid' => (string) Str::uuid(), 'username' => "teamsx-$name", 'email' => "teamsx-$name@example.test", 'name_first' => ucfirst($name), 'name_last' => 'Teamsx', 'password' => $word, 'language' => 'en', 'root_admin' => $admin]);
$server = fn (string $name, User $owner): Server => app(CreatesServers::class)->create(['name' => "Teamsx $name", 'description' => '', 'owner_id' => $owner->id, 'egg_id' => Egg::query()->where('name', 'Test game')->value('id'), 'image' => '~byteprint-game:1', 'startup' => 'python /game.py', 'environment' => [], 'memory' => 256, 'swap' => 0, 'disk' => 500, 'io' => 500, 'cpu' => 50, 'database_limit' => 1, 'allocation_limit' => 2, 'backup_limit' => 1, 'allocation_id' => Allocation::query()->whereNull('server_id')->value('id')]);
$has = function (Server $server, User $user): ?array {
    $row = Subuser::query()->where(['server_id' => $server->id, 'user_id' => $user->id])->first()?->permissions;
    $row === null || sort($row);

    return $row;
};

$url = rtrim((string) config('app.url'), '/');
$base = ['Host' => (string) preg_replace('#^https?://#', '', $url), 'Referer' => "$url/", 'Origin' => $url];
/** @var array<int, CookieJar> $jars */
$jars = [];
$sign = function (User $user) use (&$jars, $base, $secret): CookieJar {
    if (! isset($jars[$user->id])) {
        $jar = $jars[$user->id] = new CookieJar;
        // The jar takes what is sent for "localhost", whichever port it came by.
        Http::withHeaders($base)->withOptions(['cookies' => $jar])->get('http://localhost/sanctum/csrf-cookie');
        $in = Http::withHeaders($base + ['X-XSRF-TOKEN' => urldecode((string) $jar->getCookieByName('XSRF-TOKEN')?->getValue())])->withOptions(['cookies' => $jar])->acceptJson()->post('http://localhost/auth/login', ['user' => $user->username, 'password' => $secret]);
        if (! $in->successful()) {
            throw new RuntimeException("$user->username did not get in: ".$in->status().' '.mb_substr($in->body(), 0, 300));
        }
    }

    return $jars[$user->id];
};
$make = function (?User $user) use ($sign, $base): Illuminate\Http\Client\PendingRequest {
    $jar = $user === null ? new CookieJar : $sign($user);

    return Http::withHeaders($base + ['X-XSRF-TOKEN' => urldecode((string) $jar->getCookieByName('XSRF-TOKEN')?->getValue())])->withOptions(['cookies' => $jar])->acceptJson()->timeout(60);
};
/** As the page asks it. Waits when the panel says "too many". */
$ask = function (?User $user, string $method, string $path, array $data = []) use ($make, &$ask): Response {
    $answer = $make($user)->send($method, "http://localhost/$path", $method === 'GET' ? ['query' => $data] : ['json' => $data === [] ? new stdClass : $data]);
    if ($answer->status() === 429 && (int) $answer->header('Retry-After') > 0 && ! str_contains($path, 'key')) {
        sleep(min(61, (int) $answer->header('Retry-After') + 1));

        return $ask($user, $method, $path, $data);
    }
    if ($answer->status() >= 500) {
        echo "$method $path: ", mb_substr($answer->body(), 0, 500), "\n";
    }

    return $answer;
};
$mine = 'api/client/extensions/teams';
/** The console of the page: a websocket to the node with the panel's word. It stays open until it is closed. */
$console = function (array $web): object {
    return new class($web['socket'], $web['token'], (string) config('app.url'))
    {
        /** @var resource */
        private $line;

        public string $heard = '';

        public function __construct(string $url, string $token, string $origin)
        {
            $to = parse_url($url);
            $this->line = stream_socket_client("tcp://$to[host]:$to[port]", $no, $why, 5);
            fwrite($this->line, "GET $to[path] HTTP/1.1\r\nHost: $to[host]:$to[port]\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Key: ".base64_encode(random_bytes(16))."\r\nSec-WebSocket-Version: 13\r\nOrigin: $origin\r\n\r\n");
            usleep(300_000);
            $this->say('auth', $token);
        }

        public function say(string $event, ?string $what = null): void
        {
            $text = (string) json_encode(['event' => $event, 'args' => [$what]]);
            $mask = random_bytes(4);
            $size = strlen($text) < 126 ? chr(0x80 | strlen($text)) : chr(0x80 | 126).pack('n', strlen($text));
            @fwrite($this->line, chr(0x81).$size.$mask.($text ^ str_repeat($mask, intdiv(strlen($text), 4) + 1)));
        }

        /** What came until the words were heard, or the time is over. */
        public function hears(string $words, float $seconds = 5): bool
        {
            stream_set_blocking($this->line, false);
            for ($end = microtime(true) + $seconds; microtime(true) < $end; usleep(50_000)) {
                $this->heard .= (string) @fread($this->line, 65536);
                if (str_contains($this->heard, $words)) {
                    return true;
                }
            }

            return false;
        }

        public function closed(float $seconds = 0): bool
        {
            stream_set_blocking($this->line, false);
            for ($end = microtime(true) + $seconds; ; usleep(50_000)) {
                $this->heard .= (string) @fread($this->line, 65536);
                if (feof($this->line)) {
                    return true;
                }
                if (microtime(true) >= $end) {
                    return false;
                }
            }
        }
    };
};
$end = function () use (&$asked, &$wrong, $clean): never {
    $clean();
    echo "$asked asked, $wrong wrong\n";
    exit($wrong === 0 ? 0 : 1);
};
