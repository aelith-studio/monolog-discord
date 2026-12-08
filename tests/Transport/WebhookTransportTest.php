<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Tests\Transport;

use Aelith\MonologDiscord\Message\DiscordMessage;
use Aelith\MonologDiscord\Message\Embed;
use Aelith\MonologDiscord\Tests\Fixtures\Requests;
use Aelith\MonologDiscord\Transport\DiscordTransportException;
use Aelith\MonologDiscord\Transport\WebhookTransport;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class WebhookTransportTest extends TestCase
{
    private const URL = 'https://discord.com/api/webhooks/123/s3cr3t-token';

    public function testItPostsTheMessageAsTheConfiguredAuthorInTheThread(): void
    {
        $response = new MockResponse('', ['http_code' => 204]);
        $transport = new WebhookTransport(self::URL, 'Logbot', 'https://example.com/a.png', '999', new MockHttpClient($response));

        $transport->send(new DiscordMessage([new Embed('Hello')]));

        self::assertSame('POST', $response->getRequestMethod());
        self::assertSame(self::URL.'?thread_id=999', $response->getRequestUrl());
        self::assertSame([
            'allowed_mentions' => ['parse' => [], 'roles' => [], 'users' => []],
            'embeds' => [['title' => 'Hello']],
            'username' => 'Logbot',
            'avatar_url' => 'https://example.com/a.png',
        ], Requests::body($response));
    }

    public function testItWaitsOutAShortRateLimitOnce(): void
    {
        $client = new MockHttpClient([
            new JsonMockResponse(['message' => 'You are being rate limited.', 'retry_after' => 0.01], ['http_code' => 429]),
            new MockResponse('', ['http_code' => 204]),
        ]);

        (new WebhookTransport(self::URL, httpClient: $client))->send(new DiscordMessage([new Embed('Hello')]));

        self::assertSame(2, $client->getRequestsCount());
    }

    public function testItGivesUpOnALongRateLimit(): void
    {
        $client = new MockHttpClient([new JsonMockResponse(['retry_after' => 30], ['http_code' => 429])]);

        $this->expectException(DiscordTransportException::class);
        $this->expectExceptionMessage('Discord webhook "alerts" answered HTTP 429');

        (new WebhookTransport(self::URL, httpClient: $client, name: 'alerts'))->send(new DiscordMessage([new Embed('Hello')]));
    }

    public function testAnErrorNamesTheTransportButNeverLeaksTheWebhookUrl(): void
    {
        $client = new MockHttpClient(static function (string $method, string $url): never {
            throw new TransportException(\sprintf('Could not resolve host for "%s".', $url));
        });

        try {
            (new WebhookTransport(self::URL, httpClient: $client, name: 'alerts'))->send(new DiscordMessage([new Embed('Hello')]));
            self::fail('The transport should have thrown.');
        } catch (DiscordTransportException $e) {
            self::assertStringContainsString('webhook "alerts"', $e->getMessage());
            self::assertStringNotContainsString('s3cr3t-token', $e->getMessage());
            self::assertNull($e->getPrevious());
        }
    }

    public function testDiscordsErrorIsReported(): void
    {
        $client = new MockHttpClient([new JsonMockResponse(['message' => 'Invalid Form Body', 'code' => 50035], ['http_code' => 400])]);

        $this->expectException(DiscordTransportException::class);
        $this->expectExceptionMessage('answered HTTP 400: {"message":"Invalid Form Body","code":50035}');

        (new WebhookTransport(self::URL, httpClient: $client))->send(new DiscordMessage([new Embed('Hello')]));
    }

    public function testAMissingUrlFailsWhenSendingNotWhenBuilding(): void
    {
        $transport = new WebhookTransport(null, httpClient: new MockHttpClient(), name: 'alerts');

        $this->expectException(DiscordTransportException::class);
        $this->expectExceptionMessage('The URL of Discord webhook "alerts" is missing');

        $transport->send(new DiscordMessage([new Embed('Hello')]));
    }
}
