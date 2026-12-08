<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Tests\Bundle;

use Aelith\MonologDiscord\AelithMonologDiscordBundle;
use Aelith\MonologDiscord\EventListener\FlushBufferListener;
use Aelith\MonologDiscord\Routing\RouterInterface;
use Aelith\MonologDiscord\Tests\Fixtures\Requests;
use Aelith\MonologDiscord\Transport\DiscordTransportException;
use Monolog\Handler\HandlerInterface;
use Monolog\Logger;
use Monolog\LogRecord;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class AelithMonologDiscordBundleTest extends TestCase
{
    /** @var list<array{method: string, url: string, body: array<string, mixed>}> */
    private static array $requests = [];

    protected function setUp(): void
    {
        self::$requests = [];
    }

    public function testTheConfiguredRoutesSendThroughTheConfiguredTransports(): void
    {
        $container = self::container([
            'footer' => 'my-app · test',
            'bot_token' => 'bot-token',
            'http_client' => 'test.http_client',
            'transports' => [
                'alerts' => ['type' => 'webhook', 'url' => 'https://discord.com/api/webhooks/1/alerts', 'username' => 'Logbot'],
                'acme-alerts' => ['type' => 'bot', 'channel_id' => 1234567890],
            ],
            'routes' => [
                ['transport' => 'alerts', 'level' => 'critical', 'mention_roles' => [111], 'final' => true],
                ['transport' => 'acme-alerts', 'level' => 'warning', 'channels' => ['!event'], 'match' => ['context.tenant' => 'acme']],
            ],
        ]);
        $handler = $container->get(AelithMonologDiscordBundle::HANDLER);
        self::assertInstanceOf(HandlerInterface::class, $handler);
        $logger = new Logger('app', [$handler]);

        $logger->critical('Database unreachable', ['tenant' => 'acme']);
        $logger->warning('Order {id} failed', ['tenant' => 'acme', 'id' => 7]);
        $logger->withName('event')->warning('Ignored', ['tenant' => 'acme']);
        $logger->warning('Ignored too', ['tenant' => 'beta']);

        self::assertCount(2, self::requests());
        self::assertSame('https://discord.com/api/webhooks/1/alerts', self::requests()[0]['url']);
        self::assertSame('<@&111>', self::requests()[0]['body']['content']);
        self::assertSame('Logbot', self::requests()[0]['body']['username']);
        self::assertSame('https://discord.com/api/v10/channels/1234567890/messages', self::requests()[1]['url']);
        /** @var list<array{description: string, footer: array{text: string}}> $embeds */
        $embeds = self::requests()[1]['body']['embeds'];
        self::assertSame('Order 7 failed', $embeds[0]['description']);
        self::assertSame('my-app · test', $embeds[0]['footer']['text']);
    }

    public function testTheBufferedHandlerSendsAtTheEnd(): void
    {
        $container = self::container([
            'http_client' => 'test.http_client',
            'transports' => ['alerts' => ['type' => 'webhook', 'url' => 'https://discord.com/api/webhooks/1/alerts']],
            'routes' => [['transport' => 'alerts', 'level' => 'error']],
        ]);
        $handler = $container->get(AelithMonologDiscordBundle::BUFFERED_HANDLER);
        self::assertInstanceOf(HandlerInterface::class, $handler);
        $logger = new Logger('app', [$handler]);

        $logger->error('One');
        $logger->error('Two');
        self::assertCount(0, self::requests());
        $logger->reset();

        self::assertCount(1, self::requests());
        self::assertIsArray(self::requests()[0]['body']['embeds']);
        self::assertCount(2, self::requests()[0]['body']['embeds']);
    }

    public function testTheBufferIsFlushedAtTheEndOfEachRequestCommandAndMessage(): void
    {
        $container = self::container([
            'http_client' => 'test.http_client',
            'transports' => ['alerts' => ['type' => 'webhook', 'url' => 'https://discord.com/api/webhooks/1/alerts']],
            'routes' => [['transport' => 'alerts', 'level' => 'error']],
        ]);
        $events = array_column($container->getDefinition('aelith_monolog_discord.flush_buffer_listener')->getTag('kernel.event_listener'), 'event');
        self::assertSame(['kernel.terminate', 'console.terminate', 'Symfony\\Component\\Messenger\\Event\\WorkerMessageHandledEvent', 'Symfony\\Component\\Messenger\\Event\\WorkerMessageFailedEvent'], $events);

        $handler = $container->get(AelithMonologDiscordBundle::BUFFERED_HANDLER);
        self::assertInstanceOf(HandlerInterface::class, $handler);
        (new Logger('app', [$handler]))->error('One');
        self::assertCount(0, self::requests());

        $listener = $container->get('aelith_monolog_discord.flush_buffer_listener');
        self::assertInstanceOf(FlushBufferListener::class, $listener);
        $listener();

        self::assertCount(1, self::requests());
    }

    public function testAnUnsetSecretFailsTheSendNotTheContainer(): void
    {
        $container = self::container([
            'bot_token' => '%env(default::MONOLOG_DISCORD_UNSET_TOKEN)%',
            'throw_on_error' => true,
            'transports' => ['ops' => ['type' => 'bot', 'channel_id' => '1']],
            'routes' => [['transport' => 'ops']],
        ]);
        $handler = $container->get(AelithMonologDiscordBundle::HANDLER);
        self::assertInstanceOf(HandlerInterface::class, $handler);

        $this->expectException(DiscordTransportException::class);
        $this->expectExceptionMessage('The bot token of Discord transport "ops" is missing.');

        (new Logger('app', [$handler]))->error('Boom');
    }

    public function testACustomRouterReplacesTheRoutes(): void
    {
        $container = self::container(['router' => 'test.router'], static function (ContainerBuilder $builder): void {
            $builder->setDefinition('test.router', (new Definition(RouterInterface::class))->setFactory([self::class, 'emptyRouter']));
        });

        self::assertInstanceOf(HandlerInterface::class, $container->get(AelithMonologDiscordBundle::HANDLER));
    }

    public function testARouteToAnUnknownTransportIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('sends to transport "nope"');

        self::container(['routes' => [['transport' => 'nope']]]);
    }

    public function testABotTransportNeedsAToken(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('set its "token" or the shared "bot_token"');

        self::container(['transports' => ['ops' => ['type' => 'bot', 'channel_id' => '1']]]);
    }

    public function testASecretMustBeAString(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('"aelith_monolog_discord.transports.alerts.url" must be a string');

        self::container(['transports' => ['alerts' => ['type' => 'webhook', 'url' => ['https://discord.com']]]]);
    }

    public function testAnUnknownLevelIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('not a Monolog level');

        self::container(['level' => 'loud']);
    }

    public static function emptyRouter(): RouterInterface
    {
        return new class implements RouterInterface {
            public function route(LogRecord $record): array
            {
                return [];
            }
        };
    }

    /**
     * @return list<array{method: string, url: string, body: array<string, mixed>}>
     */
    private static function requests(): array
    {
        return self::$requests;
    }

    public static function httpClient(): MockHttpClient
    {
        return new MockHttpClient(static function (string $method, string $url, array $options): MockResponse {
            $body = \is_string($options['body'] ?? null) ? $options['body'] : '{}';
            self::$requests[] = ['method' => $method, 'url' => $url, 'body' => Requests::decode($body)];

            return new MockResponse('', ['http_code' => 204]);
        });
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function container(array $config, ?\Closure $configure = null): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.environment', 'test');
        $builder->setParameter('kernel.build_dir', sys_get_temp_dir());
        $builder->setParameter('kernel.project_dir', \dirname(__DIR__, 2));
        $builder->setDefinition('test.http_client', (new Definition(MockHttpClient::class))->setFactory([self::class, 'httpClient']));
        if (null !== $configure) {
            $configure($builder);
        }

        $extension = (new AelithMonologDiscordBundle())->getContainerExtension();
        self::assertNotNull($extension);
        $builder->registerExtension($extension);
        $builder->loadFromExtension($extension->getAlias(), $config);
        $builder->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                $container->getDefinition(AelithMonologDiscordBundle::HANDLER)->setPublic(true);
                $container->getDefinition(AelithMonologDiscordBundle::BUFFERED_HANDLER)->setPublic(true);
                $container->getDefinition('aelith_monolog_discord.flush_buffer_listener')->setPublic(true);
            }
        });
        $builder->compile(resolveEnvPlaceholders: true);

        return $builder;
    }
}
