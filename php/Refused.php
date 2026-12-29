<?php

declare(strict_types=1);

namespace Teams;

use Pterodactyl\Exceptions\DisplayException;

/** A "no" with a reason. `word` is for programs, the message for people, in the language of whoever asked. */
final class Refused extends DisplayException
{
    /** @param array<string, string|int> $facts the :names in the sentence */
    public function __construct(public readonly string $word, public readonly array $facts = [])
    {
        parent::__construct($this->say());
    }

    public function say(?string $language = null): string
    {
        return Words::say("no.$this->word", $this->facts, $language);
    }
}
