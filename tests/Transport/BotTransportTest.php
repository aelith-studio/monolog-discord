<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Tests\Transport;

use Aelith\MonologDiscord\Message\DiscordMessage;
use Aelith\MonologDiscord\Message\Embed;
use Aelith\MonologDiscord\Tests\Fixtures\Requests;
use Aelith\MonologDiscord\Transport\BotTransport;
use Aelith\MonologDiscord\Transport\DiscordTransportException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class BotTransportTest extends TestCase
{
    public function testItPostsToTheChannelAsTheBot(): void
    {
        $response = new JsonMockResponse(['id' => '1'], ['http_code' => 200]);
        $transport = new BotTransport('bot-s3cr3t', '1234567890', new MockHttpClient($response));

        $transport->send(new DiscordMessage([new Embed('Hello')]));

        self::assertSame('https://discord.com/api/v10/channels/1234567890/messages', $response->getRequestUrl());
        self::assertContains('Authorization: Bot bot-s3cr3t', Requests::headers($response));
        self::assertSame([['title' => 'Hello']], Requests::body($response)['embeds'] ?? null);
    }

    public function testAnErrorNeverLeaksTheToken(): void
    {
        $client = new MockHttpClient([new JsonMockResponse(['message' => 'Unknown token bot-s3cr3t'], ['http_code' => 401])]);

        try {
            (new BotTransport('bot-s3cr3t', '1234567890', $client, name: 'ops'))->send(new DiscordMessage([new Embed('Hello')]));
            self::fail('The transport should have thrown.');
        } catch (DiscordTransportException $e) {
            self::assertStringContainsString('bot "ops" answered HTTP 401', $e->getMessage());
            self::assertStringNotContainsString('bot-s3cr3t', $e->getMessage());
        }
    }

    public function testAChannelIdMustBeDigits(): void
    {
        $this->expectException(DiscordTransportException::class);

        (new BotTransport('token', '#general', new MockHttpClient()))->send(new DiscordMessage([new Embed('Hello')]));
    }
}
