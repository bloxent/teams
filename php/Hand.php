<?php

declare(strict_types=1);

namespace Teams;

/**
 * The arithmetic, and nothing else: what of the entry in the panel was given by hand, and what came from here.
 *
 * The panel has one entry for a person on a server. We remember what we wrote. Whatever is different later was done by a person on the page
 * "Users", and a person is right: what they added stays when a team goes, and what they took away is not given again until somebody says so.
 */
final readonly class Hand
{
    /**
     * @param  bool  $stood  there was an entry by hand before we came
     * @param  list<string>  $hand  given by hand
     * @param  list<string>  $off  taken away by hand, though a team gives it
     * @param  bool  $out  the whole entry was taken away by hand
     */
    public function __construct(public bool $stood, public array $hand, public array $off, public bool $out) {}

    /**
     * `given` is everything a team or a key gives, also what somebody had given by hand before.
     *
     * @param  list<string>|null  $now  the entry in the panel, null without one
     * @param  array{stood: bool, hand: list<string>, given: list<string>, off: list<string>, out: bool, wrote: list<string>|null}|null  $held
     * @param  list<string>  $exist  the rights there are. What went with its extension was not taken by anybody
     */
    public static function read(?array $now, ?array $held, array $exist): self
    {
        if ($held === null) {
            return new self($now !== null, $now ?? [], [], false);
        }
        if ($now === null) {
            return $held['wrote'] === null ? new self(false, [], $held['off'], $held['out']) : new self(false, [], [], true);
        }
        if ($held['wrote'] === null) {
            // Let in by hand: that ends every "not any more" of before.
            return new self(true, $now, [], false);
        }
        $added = array_diff($now, $held['wrote']);
        $gone = array_diff($held['wrote'], $now);

        return new self(
            $held['stood'],
            self::list(array_diff([...$held['hand'], ...$added], $gone)),
            self::list([...array_diff($held['off'], $added), ...array_intersect($gone, $held['given'], $exist)]),
            false,
        );
    }

    /**
     * What the panel should have. Null: no entry.
     *
     * @param  list<string>  $want  what the teams and keys give, already without what is off
     * @return list<string>|null
     */
    public function with(array $want): ?array
    {
        if ($want === [] && $this->stood) {
            return $this->hand;
        }
        if ($want === [] && array_diff($this->hand, [Rights::SEE]) === []) {
            return null;
        }

        return self::list([...$this->hand, ...$want, Rights::SEE]);
    }

    /**
     * @param  array<array-key, string>  $rights
     * @return list<string>
     */
    public static function list(array $rights): array
    {
        $rights = array_values(array_unique($rights));
        sort($rights);

        return $rights;
    }
}
