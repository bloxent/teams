<?php

declare(strict_types=1);

namespace Teams;

use Illuminate\Support\Facades\DB;

/** Our notes about the entry of one person on one server. */
final class Held
{
    /**
     * @return array{stood: bool, hand: list<string>, given: list<string>, off: list<string>, out: bool, wrote: list<string>|null, ends_at: int|null, trouble: string|null}|null
     */
    public static function find(int $server, int $user, bool $lock = false): ?array
    {
        $row = DB::table('teams_held')->where(['server_id' => $server, 'user_id' => $user])->when($lock, fn ($query) => $query->lockForUpdate())->first();

        return $row === null ? null : self::read($row);
    }

    /** @return array{stood: bool, hand: list<string>, given: list<string>, off: list<string>, out: bool, wrote: list<string>|null, ends_at: int|null, trouble: string|null} */
    public static function read(object $row): array
    {
        return [
            'stood' => (bool) $row->stood, 'hand' => self::rights($row->hand), 'given' => self::rights($row->given), 'off' => self::rights($row->off),
            'out' => (bool) $row->out, 'wrote' => $row->wrote === null ? null : self::rights($row->wrote),
            'ends_at' => $row->ends_at === null ? null : (int) $row->ends_at, 'trouble' => $row->trouble,
        ];
    }

    /** @return list<string> */
    public static function rights(?string $json): array
    {
        $read = json_decode((string) $json, true);
        // Somewhere on the way a list may have been stored as a text inside a text.
        $read = is_string($read) ? json_decode($read, true) : $read;

        return is_array($read) ? array_values(array_filter($read, is_string(...))) : [];
    }

    /** @param array<string, mixed> $note */
    public static function write(int $server, int $user, array $note): void
    {
        $json = fn (?array $rights): ?string => $rights === null ? null : json_encode(array_values($rights), JSON_THROW_ON_ERROR);
        DB::table('teams_held')->updateOrInsert(['server_id' => $server, 'user_id' => $user], [
            'stood' => $note['stood'], 'hand' => $json($note['hand']), 'given' => $json($note['given']), 'off' => $json($note['off']), 'out' => $note['out'],
            'wrote' => $json($note['wrote']), 'ends_at' => $note['ends_at'], 'trouble' => $note['trouble'], 'looked_at' => time(),
        ]);
    }

    public static function forget(int $server, int $user): void
    {
        DB::table('teams_held')->where(['server_id' => $server, 'user_id' => $user])->delete();
    }
}
