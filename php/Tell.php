<?php

declare(strict_types=1);

namespace Teams;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\User;
use Throwable;

/** One word to a person about a whole team, instead of one letter for each server. Through Zrzur if they want it there, else by e-mail. */
final class Tell
{
    /** @param object $team a row of teams_teams */
    public static function in(int $user, object $team): void
    {
        $servers = DB::table('teams_lines')->where('team_id', $team->id)->pluck('group_id')->flatMap(Todo::servers(...))->unique();
        // A team without a line gives nothing yet, and a letter about nothing only confuses.
        $servers->isNotEmpty() && self::person($user, 'in', self::team($team) + ['count' => (string) $servers->count()], '/account/teams?tab=mine');
    }

    public static function out(int $user, object $team): void
    {
        self::person($user, 'out', self::team($team), '/');
    }

    public static function soon(int $user, object $team, int $until): bool
    {
        return self::person($user, 'soon', self::team($team) + ['day' => $until], '/account/teams?tab=mine');
    }

    public static function used(int $owner, User $guest, string $key): void
    {
        self::person($owner, 'used', ['user' => $guest->username, 'key' => $key], '/account/teams?tab=keys');
        Zrzur::event('used', null, ['user' => $guest->username, 'key' => $key], Words::page('/panel/teams'));
    }

    public static function over(int $owner, string $key): void
    {
        self::person($owner, 'over', ['key' => $key], '/account/teams?tab=keys', false);
    }

    public static function made(User $owner, string $key): void
    {
        Zrzur::event('made', null, ['user' => $owner->username, 'key' => $key], Words::page('/panel/teams'));
    }

    /** @return array<string, string|null> */
    private static function team(object $team): array
    {
        // null: somebody who stands on a map alone. That is said in their language.
        return ['by' => (string) DB::table('users')->where('id', $team->owner_id)->value('username'), 'team' => $team->solo ? null : (string) $team->name];
    }

    /** @param array<string, string|int|null> $facts */
    private static function person(int $id, string $kind, array $facts, string $path, bool $mail = true): bool
    {
        $user = User::query()->find($id);
        if ($user === null) {
            return false;
        }
        try {
            if (isset($facts['day'])) {
                $facts['day'] = Words::day((int) $facts['day'], $user->language, true);
            }
            if (array_key_exists('team', $facts)) {
                $facts['team'] ??= Words::say('solo', [], $user->language);
            }
            if (Zrzur::person($user, $kind, $facts, Words::page($path))) {
                return true;
            }
            $mail && $user->notify(new Letter($kind, Words::known($user->language), $facts, Words::page($path)));

            return true;
        } catch (Throwable $trouble) {
            report($trouble);

            return false;
        }
    }
}
