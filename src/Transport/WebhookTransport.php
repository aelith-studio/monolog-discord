<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Transport;

use Aelith\MonologDiscord\Message\DiscordMessage;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Posts through a channel webhook: Server settings › Integrations › Webhooks.
 *
 * @see https://discord.com/developers/docs/resources/webhook#execute-webhook
 */
final class WebhookTransport implements DiscordTransportInterface
{
    private readonly DiscordApi $api;

    /**
     * @param string|null $url      the webhook URL, a secret: anyone with it can post to the channel
     * @param string|null $username the author name shown instead of the webhook's
     * @param string|null $threadId to post in a thread or forum post of the webhook's channel
     */
    public function __construct(
        #[\SensitiveParameter] private readonly ?string $url,
        private readonly ?string $username = null,
        private readonly ?string $avatarUrl = null,
        private readonly ?string $threadId = null,
        ?HttpClientInterface $httpClient = null,
        float $timeout = 5.0,
        float $maxRetryDelay = 2.0,
        private readonly string $name = 'webhook',
    ) {
        $this->api = new DiscordApi($httpClient, $timeout, $maxRetryDelay);
    }

    public function send(DiscordMessage $message): void
    {
        // Checked here, not in the constructor: an unset webhook must not break the container.
        if (null === $this->url || !str_starts_with($this->url, 'https://')) {
            throw new DiscordTransportException(\sprintf('The URL of Discord webhook "%s" is missing or is not an https:// URL.', $this->name));
        }

        $payload = $message->toArray();
        if (null !== $this->username && '' !== $this->username) {
            $payload['username'] = $this->username;
        }
        if (null !== $this->avatarUrl && '' !== $this->avatarUrl) {
            $payload['avatar_url'] = $this->avatarUrl;
        }

        $url = $this->url;
        if (null !== $this->threadId && '' !== $this->threadId) {
            $url .= (str_contains($url, '?') ? '&' : '?').http_build_query(['thread_id' => $this->threadId]);
        }

        $this->api->post($url, $payload, \sprintf('webhook "%s"', $this->name), secrets: [$this->url]);
    }
}
