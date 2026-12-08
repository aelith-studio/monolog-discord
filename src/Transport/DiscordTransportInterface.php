<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Transport;

use Aelith\MonologDiscord\Message\DiscordMessage;

/**
 * Posts a message to one Discord channel.
 */
interface DiscordTransportInterface
{
    /**
     * @throws DiscordTransportException when Discord did not accept the message
     */
    public function send(DiscordMessage $message): void;
}
