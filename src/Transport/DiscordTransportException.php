<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Transport;

/**
 * Discord did not accept a message. The message never contains a webhook URL or a bot token.
 */
final class DiscordTransportException extends \RuntimeException
{
}
