<?php

declare(strict_types=1);

namespace Teams;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Translation\FileLoader;
use Pterodactyl\Events\Extensions\ExtensionDisabled;
use Pterodactyl\Events\Extensions\ExtensionEnabled;
use Pterodactyl\Events\Extensions\ExtensionRemoved;
use Pterodactyl\Events\Extensions\ExtensionRemoving;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;

final class TeamsProvider extends ExtensionProvider
{
    public function boot(): void
    {
        Named::orStop($this->id(), $this->extensionPath());
        $this->loadExtensionTranslations();
        // What the activity log says. The panel reads its own words from files, so ours are files beside them.
        $loader = $this->app->make('translator')->getLoader();
        if ($loader instanceof FileLoader) {
            $loader->addPath($this->extensionPath('resources', 'activity'));
        }
        // Only for our own addresses: routes nobody asks for make every page of the panel slower.
        if (OwnRoutes::needed($this->id())) {
            $this->registerApiRoutes();
            $this->registerWebRoutes($this->extensionPath('routes', 'guest.php'));
        }
        $this->registerSchedule(fn (Schedule $schedule) => $schedule->call(Clock::minute(...))->name('teams')->everyMinute()->when(Clock::waits(...)));

        // What is over is taken back before the panel answers anything about servers or lets somebody in by SFTP, and not only when the minute is full.
        Event::listen(static function (RouteMatched $matched): void {
            $path = $matched->route->uri();
            if (str_starts_with($path, 'api/client') || str_starts_with($path, 'api/remote/sftp')) {
                rescue(Clock::before(...));
                str_starts_with($path, 'api/remote') && rescue(static fn () => First::sftp((string) $matched->request->input('username')));
            }
        });
        $this->app->make(Router::class)->pushMiddlewareToGroup('client-api', First::class);
        $this->follow();

        Hooked::offer(static function (object $offers): void {
            foreach (['made', 'used', 'over', 'end'] as $kind) {
                $texts = collect(Words::LANGUAGES)->mapWithKeys(fn (string $one): array => [$one => Words::say("hooks.$kind", [], $one)])->all();
                $offers->add('teams', "key.$kind", $texts, ['key' => 'Map maker'] + ($kind === 'used' ? ['user' => 'maya'] : []), true);
            }
        });
        Event::listen('planner.entries', static function (object $entries): void {
            // A key for a whole group belongs to no single server.
            foreach (DB::table('teams_keys')->whereNull('ended_at')->whereNotNull('server_id')->whereBetween('ends_at', [$entries->from(), $entries->to() - 1])
                ->when($entries->servers() !== null, fn ($query) => $query->whereIn('server_id', $entries->servers()))->limit(500)->get(['id', 'server_id', 'name', 'ends_at']) as $key) {
                $entries->add('teams', "key-$key->id", (int) $key->server_id, Words::say('planned', ['key' => $key->name]), (int) $key->ends_at, right: 'user.read');
            }
        });
        $this->leave();
    }

    /** People, servers and entries change without us. All of this runs inside the panel's own transactions, so the work itself comes after them. */
    private function follow(): void
    {
        $then = static fn () => DB::afterCommit(static fn () => rescue(static fn () => Engine::run()));
        $changed = static function (Subuser $entry) use ($then): void {
            if (Engine::$writing) {
                return;
            }
            rescue(static function () use ($entry, $then): void {
                $ours = DB::table('teams_held')->where(['server_id' => $entry->server_id, 'user_id' => $entry->user_id])->exists();
                $ours && Todo::add([[$entry->server_id, $entry->user_id]]);
                // Somebody who has a map themselves passes on what they have here.
                Engine::passes($entry->user_id, $entry->server_id);
                $then();
            });
        };
        Subuser::saved($changed);
        Subuser::deleted($changed);

        Server::created(static fn (Server $server) => rescue(static function () use ($server, $then): void {
            if (DB::table('teams_groups')->where(['owner_id' => $server->owner_id, 'every' => true])->exists()) {
                Todo::server($server->id);
                $then();
            }
        }));
        Server::updated(static fn (Server $server) => $server->wasChanged('owner_id') && rescue(static function () use ($server, $then): void {
            Moved::server($server);
            $then();
        }));
        Server::deleted(static fn (Server $server) => rescue(static function () use ($server): void {
            foreach (['places', 'held', 'todo'] as $table) {
                DB::table("teams_$table")->where('server_id', $server->id)->delete();
            }
            DB::table('teams_keys')->where('server_id', $server->id)->whereNull('ended_at')->update(['ended_at' => time()]);
        }));
        User::updated(static fn (User $user) => $user->wasChanged('root_admin') && rescue(static function () use ($user, $then): void {
            Todo::person($user->id);
            Todo::owner($user->id, takes: true);
            $then();
        }));
        User::deleted(static fn (User $user) => rescue(static function () use ($user, $then): void {
            Clock::gone($user->id);
            DB::table('teams_teams')->where('solo', true)->whereIn('id', DB::table('teams_people')->where('user_id', $user->id)->select('team_id'))->delete();
            foreach (['people', 'guests', 'held', 'todo'] as $table) {
                DB::table("teams_$table")->where('user_id', $user->id)->delete();
            }
            $then();
        }));
        // Rights of another extension are there again.
        Event::listen(static function (ExtensionEnabled $enabled): void {
            $id = $enabled->manifest->id;
            $id === 'teams' || rescue(static function () use ($id): void {
                foreach (DB::table('teams_lines')->where('rights', 'like', '%ext.'.$id.'.%')->get(['team_id', 'group_id']) as $line) {
                    Todo::line((int) $line->team_id, (int) $line->group_id, null);
                }
            });
        });
    }

    /** Switched off, or removed. When the panel says "removed" our files are gone already: everything that clears up is read before. */
    private function leave(): void
    {
        Event::listen(static function (ExtensionDisabled $disabled): void {
            $disabled->manifest->id === 'teams' && rescue(Leaving::off(...));
        });
        $folder = $this->extensionPath('php');
        Event::listen(static function (ExtensionRemoving $removing) use ($folder): void {
            if ($removing->manifest->id !== 'teams') {
                Rights::$goes = $removing->manifest->id;

                return;
            }
            foreach (glob("$folder/*.php") ?: [] as $file) {
                $class = __NAMESPACE__.'\\'.basename($file, '.php');
                class_exists($class) || trait_exists($class);
            }
        });
        Event::listen(static function (ExtensionRemoved $removed): void {
            Rights::$goes = null;
            $removed->identifier === 'teams' && Leaving::gone();
        });
    }
}
