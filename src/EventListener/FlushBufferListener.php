<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\EventListener;

use Monolog\Handler\BufferHandler;

/**
 * Sends the buffered records once a request, a console command or a Messenger message is done.
 *
 * Without it they would wait for the next service reset, which Symfony runs when the next request
 * starts: on a worker runtime (FrankenPHP, RoadRunner), an idle worker would hold them.
 */
final class FlushBufferListener
{
    public function __construct(private readonly BufferHandler $handler)
    {
    }

    public function __invoke(): void
    {
        $this->handler->flush();
    }
}
