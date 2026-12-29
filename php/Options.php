<?php

declare(strict_types=1);

namespace Teams;

use Illuminate\Support\Facades\DB;

/** What administrators set, in one row. */
final class Options
{
    public const array START = [
        // Who may have a map: everybody with a server, or only administrators.
        'who' => 'all',
        // Whether guest keys can be made and used.
        'keys' => true,
        // The longest time of a key in days, and the most people for one.
        'key_days' => 30,
        'key_uses' => 25,
        // May somebody without an account make one with a key?
        'accounts' => false,
        // How long the record is kept, in days.
        'keep' => 365,
        // What becomes of the given rights when Teams is removed: "take" them back, or "leave" them as if given by hand.
        'removed' => 'take',
        // Set while Teams is switched off: what only counts for a time was taken back, and is given again.
        'rested' => false,
    ];

    /** @var array<string, mixed>|null */
    private static ?array $read = null;

    private static float $at = 0;

    /** @return array<string, mixed> */
    public static function all(): array
    {
        if (self::$read === null || microtime(true) - self::$at > 2) {
            $row = json_decode((string) DB::table('teams_options')->where('id', 1)->value('value'), true) ?: [];
            self::$read = array_intersect_key($row, self::START) + self::START;
            self::$at = microtime(true);
        }

        return self::$read;
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key];
    }

    /** @param array<string, mixed> $new */
    public static function save(array $new): void
    {
        DB::transaction(function () use ($new): void {
            $now = json_decode((string) DB::table('teams_options')->where('id', 1)->lockForUpdate()->value('value'), true) ?: [];
            DB::table('teams_options')->where('id', 1)->update(['value' => json_encode(array_intersect_key($new, self::START) + $now, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
        });
        self::$read = null;
    }

    public static function forget(): void
    {
        self::$read = null;
    }
}
