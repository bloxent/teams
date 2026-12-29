<?php

declare(strict_types=1);

namespace Teams;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** The rest of a large change. It asks for the next one itself as long as something is left. */
final class Settle implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $timeout = 55;

    public int $tries = 1;

    public int $uniqueFor = 120;

    public function handle(): void
    {
        Engine::run(40);
    }
}
