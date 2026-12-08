<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Routing;

use Aelith\MonologDiscord\Message\Mentions;
use Aelith\MonologDiscord\Transport\DiscordTransportInterface;

/**
 * Where a record goes: a Discord channel, and who to ping there.
 */
final class Destination
{
    public function __construct(
        public readonly string $name,
        public readonly DiscordTransportInterface $transport,
        public readonly Mentions $mentions = new Mentions(),
    ) {
    }

    /**
     * Records with the same key are sent together, in the same messages.
     */
    public function key(): string
    {
        return spl_object_id($this->transport).'#'.$this->mentions->key();
    }
}
