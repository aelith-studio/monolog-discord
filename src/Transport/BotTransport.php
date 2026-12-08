<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Transport;

use Aelith\MonologDiscord\Message\DiscordMessage;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Posts as a bot to a channel by ID. The bot must be on the server with the View Channel,
 * Send Messages and Embed Links permissions in that channel.
 *
 * @see https://discord.com/developers/docs/resources/message#create-message
 */
final class BotTransport implements DiscordTransportInterface
{
    private readonly DiscordApi $api;

    public function __construct(
        #[\SensitiveParameter] private readonly ?string $token,
        private readonly string $channelId,
        ?HttpClientInterface $httpClient = null,
        float $timeout = 5.0,
        float $maxRetryDelay = 2.0,
        private readonly string $name = 'bot',
        private readonly string $apiBaseUrl = 'https://discord.com/api/v10',
    ) {
        $this->api = new DiscordApi($httpClient, $timeout, $maxRetryDelay);
    }

    public function send(DiscordMessage $message): void
    {
        // Checked here, not in the constructor: an unset token must not break the container.
        if (null === $this->token || '' === $this->token) {
            throw new DiscordTransportException(\sprintf('The bot token of Discord transport "%s" is missing.', $this->name));
        }
        if (1 !== preg_match('/^\d{1,20}$/', $this->channelId)) {
            throw new DiscordTransportException(\sprintf('The channel ID of Discord transport "%s" should be digits only, "%s" given.', $this->name, $this->channelId));
        }

        $this->api->post(
            rtrim($this->apiBaseUrl, '/').'/channels/'.$this->channelId.'/messages',
            $message->toArray(),
            \sprintf('bot "%s"', $this->name),
            ['Authorization' => 'Bot '.$this->token],
            [$this->token],
        );
    }
}
