<?php

declare(strict_types=1);

namespace Teams;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Contracts\Subusers\CreatesSubusers;
use Pterodactyl\Contracts\Subusers\DeletesSubusers;
use Pterodactyl\Contracts\Subusers\UpdatesSubusers;
use Pterodactyl\Jobs\RevokeSftpAccessJob;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Activity\ActivityLogTargetableService;
use Throwable;

/**
 * Brings the panel to what the maps say, one person on one server at a time. It writes through the panel's own actions for subusers: so the panel
 * checks, writes its activity log, and tells the node, which closes consoles and SFTP at once.
 */
final class Engine
{
    /** While we write, the panel's word about a changed entry is about ourselves. */
    public static bool $writing = false;

    /**
     * Works off what is marked, for so many seconds. The rest goes to the queue, and the scheduler looks after that.
     *
     * @param  Builder|null  $rows  only these
     * @return int how many are left
     */
    public static function run(float $seconds = 3, int $mode = Want::ALL, ?Builder $rows = null): int
    {
        $end = microtime(true) + $seconds;
        $seen = [];
        do {
            $some = ($rows === null ? DB::table('teams_todo') : clone $rows)->where('try_at', '<=', time())->whereNotIn('id', $seen)->orderByDesc('takes')->orderBy('id')->limit(50)->get();
            foreach ($some as $row) {
                $seen[] = $row->id;
                try {
                    self::settle((int) $row->server_id, (int) $row->user_id, $row->actor_id === null ? null : (int) $row->actor_id, $mode);
                    DB::table('teams_todo')->where(['id' => $row->id, 'turn' => $row->turn])->delete();
                } catch (Throwable $trouble) {
                    $row->tries < 3 && report($trouble);
                    DB::table('teams_todo')->where('id', $row->id)->update(['tries' => min(1000, $row->tries + 1), 'try_at' => time() + min(1800, 20 * 2 ** min(10, $row->tries))]);
                }
                if (microtime(true) > $end) {
                    break 2;
                }
            }
        } while ($some->count() === 50 && count($seen) < 5000);
        if ($rows !== null) {
            // Whoever marked them has told the queue already.
            return 0;
        }
        $left = DB::table('teams_todo')->where('try_at', '<=', time())->count();
        if ($left > 0 && $mode === Want::ALL) {
            rescue(fn () => Settle::dispatch());
        }

        return $left;
    }

    public static function settle(int $serverId, int $userId, ?int $actor = null, int $mode = Want::ALL): void
    {
        $server = Server::query()->find($serverId);
        $user = User::query()->find($userId);
        if ($server === null || $user === null) {
            // The panel has taken its entry along with them.
            Held::forget($serverId, $userId);

            return;
        }
        $there = DB::table('teams_held')->where(['server_id' => $server->id, 'user_id' => $user->id])->exists();
        $before = DB::transaction(function () use ($server, $user, $actor, $mode, $there): ?array {
            // One at a time for each entry: the note is there before it is locked, and nothing is asked before the lock (see Change::hold()).
            $note = fn () => DB::table('teams_held')->insertOrIgnore(['server_id' => $server->id, 'user_id' => $user->id, 'hand' => '[]', 'given' => '[]', 'off' => '[]', 'looked_at' => 0]);
            $lock = fn () => DB::table('teams_held')->where(['server_id' => $server->id, 'user_id' => $user->id])->lockForUpdate()->first();
            $there || $note();
            // Not there any more: somebody else has just finished with it, and nothing was left to remember.
            $row = $lock() ?? ($note() !== null ? $lock() : null);
            $held = (int) $row->looked_at === 0 ? null : Held::read($row);
            $entry = Subuser::query()->where(['server_id' => $server->id, 'user_id' => $user->id])->lockForUpdate()->first();
            $now = $entry === null ? null : Held::rights($entry->getRawOriginal('permissions'));

            $exist = Rights::all();
            $hand = Hand::read($now, $held, $exist);
            $want = Want::of($user, $server, $mode);
            $gives = $want->rights;
            $trouble = null;
            // Closed by the extension Plans: what was given stays until it is taken, nothing new is given.
            if ($gives !== [] && ! Allowed::open($server)) {
                $gives = array_values(array_intersect($gives, $held['given'] ?? []));
                $trouble = 'closed';
            }
            $gives = $hand->out ? [] : array_values(array_diff($gives, $hand->off));
            if ($now === null && $gives !== [] && self::full($server)) {
                $gives = [];
                $trouble = 'full';
            }
            // An entry nobody gave by hand says "see" too.
            $gives = $gives === [] ? [] : Hand::list([...$gives, Rights::SEE]);
            $target = $hand->with($gives);
            if (! self::same($now, $target)) {
                self::write($server, $user, $entry, $target, $actor);
                // What is there now, and not what we asked for: another extension may have had a say.
                $entry = Subuser::query()->where(['server_id' => $server->id, 'user_id' => $user->id])->first();
                $now = $entry === null ? null : Held::rights($entry->getRawOriginal('permissions'));
                $trouble ??= self::same($now, $target) ? null : 'refused';
            }
            // While Teams is switched off a guest has nothing, and is still not forgotten.
            $wanted = $mode === Want::LASTING ? Want::of($user, $server)->rights : $want->rights;
            $off = array_values(array_intersect($hand->off, $wanted));
            // Nobody wants anything here any more, so there is nothing to remember either.
            if ($wanted === []) {
                Held::forget($server->id, $user->id);
            } else {
                Held::write($server->id, $user->id, ['stood' => $hand->stood, 'hand' => $hand->hand, 'given' => $gives, 'off' => $off, 'out' => $hand->out, 'wrote' => $now, 'ends_at' => $want->ends_at, 'trouble' => $trouble]);
            }

            return $held['hand'] ?? null;
        }, 3);
        // The hand gives this person less or more than before. If they have a map themselves, what they pass on here changes with it.
        if ($before !== null) {
            $after = Held::find($serverId, $userId)['hand'] ?? $before;
            self::same($before, $after) || self::passes($userId, $serverId);
        }
    }

    /** Marks what somebody's own map gives on a server that is not theirs. */
    public static function passes(int $user, int $server): void
    {
        DB::table('teams_owners')->where('user_id', $user)->exists() && Todo::owner($user, takes: true, server: $server);
    }

    /** @param list<string>|null $target */
    private static function write(Server $server, User $user, ?Subuser $entry, ?array $target, ?int $actor): void
    {
        $says = app(ActivityLogTargetableService::class);
        $was = $says->actor();
        $by = $actor === null ? null : User::query()->find($actor);
        $by !== null && $says->setActor($by);
        self::$writing = true;
        try {
            Quiet::while(function () use ($server, $user, $entry, $target): void {
                if ($entry === null) {
                    app(CreatesSubusers::class)->create($server, $user->email, $target ?? []);
                } elseif ($target === null) {
                    app(DeletesSubusers::class)->delete($server, $entry);
                } elseif ($target === []) {
                    // An entry without a single right, as somebody had made it. The panel's own action does not take an empty list.
                    $entry->update(['permissions' => []]);
                    dispatch(new RevokeSftpAccessJob($user->uuid, $server))->afterCommit();
                } else {
                    app(UpdatesSubusers::class)->update($server, $entry, $target);
                }
            });
        } finally {
            self::$writing = false;
            if ($by !== null) {
                [$subject, $key] = [$says->subject(), $says->apiKeyId()];
                $says->reset();
                $was !== null && $says->setActor($was);
                $subject !== null && $says->setSubject($subject);
                $says->setApiKeyId($key);
            }
        }
    }

    /** As many people as the plan of this server allows have been let in by Teams already. */
    private static function full(Server $server): bool
    {
        $most = Allowed::limit($server, 'people', 500);

        return is_numeric($most) && DB::table('teams_held')->where('server_id', $server->id)->where('stood', false)->whereNotNull('wrote')->count() >= (int) $most;
    }

    /**
     * @param  list<string>|null  $one
     * @param  list<string>|null  $other
     */
    private static function same(?array $one, ?array $other): bool
    {
        return $one === null || $other === null ? $one === $other : Hand::list($one) === Hand::list($other);
    }
}
