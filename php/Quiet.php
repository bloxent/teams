<?php

declare(strict_types=1);

namespace Teams;

use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Notifications\ChannelManager;
use Pterodactyl\Notifications\AddedToServer;
use Pterodactyl\Notifications\RemovedFromServer;

/**
 * The panel writes a letter for every single server somebody is let into. A team with thirty servers would be thirty letters. While we write, those two
 * kinds stay here; the person gets one word about the whole team from Tell. Everything else goes on its way.
 */
final readonly class Quiet implements Dispatcher
{
    public function __construct(private Dispatcher $inner) {}

    public function send($notifiables, $notification): void
    {
        $this->its($notification) || $this->inner->send($notifiables, $notification);
    }

    public function sendNow($notifiables, $notification, ?array $channels = null): void
    {
        $this->its($notification) || $this->inner->sendNow($notifiables, $notification, $channels);
    }

    private function its(mixed $notification): bool
    {
        return $notification instanceof AddedToServer || $notification instanceof RemovedFromServer;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public static function while(callable $work): mixed
    {
        $app = app();
        $app->instance(Dispatcher::class, new self($app->make(Dispatcher::class)));
        try {
            return $work();
        } finally {
            // As the panel had it: another name for the sender of all letters.
            $app->forgetInstance(Dispatcher::class);
            $app->alias(ChannelManager::class, Dispatcher::class);
        }
    }
}
