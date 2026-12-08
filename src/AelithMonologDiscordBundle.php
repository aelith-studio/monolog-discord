<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord;

use Aelith\MonologDiscord\EventListener\FlushBufferListener;
use Aelith\MonologDiscord\Formatter\DiscordEmbedFormatter;
use Aelith\MonologDiscord\Handler\DiscordHandler;
use Aelith\MonologDiscord\Message\Mentions;
use Aelith\MonologDiscord\Routing\Destination;
use Aelith\MonologDiscord\Routing\Levels;
use Aelith\MonologDiscord\Routing\Route;
use Aelith\MonologDiscord\Routing\RouterInterface;
use Aelith\MonologDiscord\Routing\RuleRouter;
use Aelith\MonologDiscord\Transport\BotTransport;
use Aelith\MonologDiscord\Transport\WebhookTransport;
use Monolog\Handler\BufferHandler;
use Monolog\Processor\PsrLogMessageProcessor;
use Symfony\Component\Config\Definition\Builder\NodeBuilder;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Configured under "aelith_monolog_discord". Plug a handler into MonologBundle with
 * "type: service" and the id "aelith_monolog_discord.handler", or
 * "aelith_monolog_discord.buffered_handler" to send each request's records together at its end.
 */
final class AelithMonologDiscordBundle extends AbstractBundle
{
    public const HANDLER = 'aelith_monolog_discord.handler';
    public const BUFFERED_HANDLER = 'aelith_monolog_discord.buffered_handler';
    public const ROUTER = 'aelith_monolog_discord.router';
    public const FORMATTER = 'aelith_monolog_discord.formatter';
    public const HTTP_CLIENT = 'aelith_monolog_discord.http_client';
    public const TRANSPORT_PREFIX = 'aelith_monolog_discord.transport.';

    /**
     * End of a request, a command, a Messenger message. By name: none of these components is required.
     */
    private const FLUSH_EVENTS = [
        'kernel.terminate',
        'console.terminate',
        'Symfony\\Component\\Messenger\\Event\\WorkerMessageHandledEvent',
        'Symfony\\Component\\Messenger\\Event\\WorkerMessageFailedEvent',
    ];

    /**
     * Secrets ("url", "token", "bot_token") are variable nodes, their type checked in loadExtension():
     * Symfony before 6.4.20 rejects "%env(default::NAME)%" on a scalar node, as it could be an array.
     */
    public function configure(DefinitionConfigurator $definition): void
    {
        /** @var NodeBuilder $root */
        $root = $definition->rootNode()->children();
        $root
            ->scalarNode('level')->defaultValue('debug')->info('The lowest level the handler takes; routes then pick among those records.')->end()
            ->booleanNode('bubble')->defaultTrue()->info('Let records go on to the handlers after this one.')->end()
            ->booleanNode('throw_on_error')->defaultFalse()->info('Let a failure to post reach the code that logged, instead of writing it to PHP\'s error log.')->end()
            ->booleanNode('process_psr_3_messages')->defaultTrue()->info('Replace {placeholders} in messages with context values.')->end()
            ->integerNode('buffer_limit')->defaultValue(100)->min(0)->info('Records the buffered handler keeps before it sends them early; 0 for no limit.')->end()
            ->scalarNode('http_client')->defaultNull()->info('Id of an HTTP client service. Default: a client of its own, which logs nothing.')->end()
            ->floatNode('timeout')->defaultValue(5.0)->info('Seconds each call to Discord may take.')->end()
            ->floatNode('max_retry_delay')->defaultValue(2.0)->info('Seconds the handler waits once when Discord rate-limits it; a longer limit drops the message.')->end()
            ->variableNode('bot_token')->defaultNull()->info('Token of the bot that "bot" transports post as, unless they set their own.')->end()
            ->scalarNode('footer')->defaultNull()->info('Text under every embed, such as "my-app · %kernel.environment%".')->end()
            ->scalarNode('base_path')->defaultValue('%kernel.project_dir%')->info('Cut from file paths in exceptions.')->end()
            ->scalarNode('router')->defaultNull()->info('Id of a service implementing RouterInterface, to replace "routes".')->end()
            ->arrayNode('transports')
                ->info('Discord channels, by name.')
                ->useAttributeAsKey('name')
                ->normalizeKeys(false)
                ->arrayPrototype()
                    ->children()
                        ->enumNode('type')->values(['webhook', 'bot'])->isRequired()->info('"webhook" posts through a channel webhook, "bot" as a bot to a channel ID.')->end()
                        ->variableNode('url')->defaultNull()->info('webhook: the webhook URL.')->end()
                        ->scalarNode('username')->defaultNull()->info('webhook: author name instead of the webhook\'s.')->end()
                        ->scalarNode('avatar_url')->defaultNull()->info('webhook: author avatar instead of the webhook\'s.')->end()
                        ->scalarNode('thread_id')->defaultNull()->info('webhook: a thread or forum post of the webhook\'s channel.')->end()
                        ->variableNode('token')->defaultNull()->info('bot: the bot token, if not the shared "bot_token".')->end()
                        ->scalarNode('channel_id')->defaultNull()->info('bot: the channel ID.')->end()
                    ->end()
                    ->validate()
                        ->ifTrue(static fn (array $transport): bool => 'webhook' === $transport['type'] && null === $transport['url'])
                        ->thenInvalid('A "webhook" transport needs a "url".')
                    ->end()
                    ->validate()
                        ->ifTrue(static fn (array $transport): bool => 'bot' === $transport['type'] && null === $transport['channel_id'])
                        ->thenInvalid('A "bot" transport needs a "channel_id".')
                    ->end()
                ->end()
            ->end()
            ->arrayNode('routes')
                ->info('Each record goes to the transport of every route it matches, in order, until a "final" route matches.')
                ->arrayPrototype()
                    ->children()
                        ->scalarNode('transport')->isRequired()->cannotBeEmpty()->info('Name of a transport under "transports".')->end()
                        ->scalarNode('level')->defaultValue('debug')->info('Lowest level.')->end()
                        ->scalarNode('max_level')->defaultNull()->info('Highest level.')->end()
                        ->arrayNode('channels')
                            ->info('Monolog channels: only these, or all but those prefixed with "!".')
                            ->scalarPrototype()->end()
                        ->end()
                        ->arrayNode('match')
                            ->info('"context.<key>" or "extra.<key>" => a value, or a list of values one of which must match.')
                            ->useAttributeAsKey('path')
                            ->normalizeKeys(false)
                            ->variablePrototype()->end()
                        ->end()
                        ->arrayNode('mention_roles')->info('Role IDs to ping.')->scalarPrototype()->end()->end()
                        ->arrayNode('mention_users')->info('User IDs to ping.')->scalarPrototype()->end()->end()
                        ->booleanNode('final')->defaultFalse()->info('Try no later route once this one matches.')->end()
                    ->end()
                ->end()
            ->end()
        ->end();
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{level: string, bubble: bool, throw_on_error: bool, process_psr_3_messages: bool, buffer_limit: int, http_client: ?string, timeout: float, max_retry_delay: float, bot_token: mixed, footer: ?string, base_path: ?string, router: ?string, transports: array<string, array{type: string, url: mixed, username: ?string, avatar_url: ?string, thread_id: ?string, token: mixed, channel_id: ?string}>, routes: list<array{transport: string, level: string, max_level: ?string, channels: list<string>, match: array<string, mixed>, mention_roles: list<string|int>, mention_users: list<string|int>, final: bool}>} $config */
        $level = self::level($config['level'], 'level');

        if (null !== $config['http_client']) {
            $builder->setAlias(self::HTTP_CLIENT, $config['http_client']);
        } else {
            $builder->register(self::HTTP_CLIENT, HttpClientInterface::class)->setFactory([HttpClient::class, 'create']);
        }

        foreach ($config['transports'] as $name => $transport) {
            $builder->setDefinition(self::TRANSPORT_PREFIX.$name, $this->transport($name, $transport, $config));
        }

        if (null !== $config['router']) {
            if ([] !== $config['routes']) {
                throw new InvalidConfigurationException('"aelith_monolog_discord" takes "routes" or a "router" service, not both.');
            }
            $builder->setAlias(self::ROUTER, $config['router']);
        } else {
            $routes = [];
            foreach ($config['routes'] as $i => $route) {
                if (!isset($config['transports'][$route['transport']])) {
                    throw new InvalidConfigurationException(\sprintf('Route #%d of "aelith_monolog_discord" sends to transport "%s", which is not under "transports" (%s).', $i, $route['transport'], implode(', ', array_keys($config['transports'])) ?: 'none'));
                }
                $routes[] = new Definition(Route::class, [
                    new Definition(Destination::class, [
                        $route['transport'],
                        new Reference(self::TRANSPORT_PREFIX.$route['transport']),
                        new Definition(Mentions::class, [array_map('strval', $route['mention_roles']), array_map('strval', $route['mention_users'])]),
                    ]),
                    self::level($route['level'], \sprintf('routes[%d].level', $i)),
                    null === $route['max_level'] ? null : self::level($route['max_level'], \sprintf('routes[%d].max_level', $i)),
                    $route['channels'],
                    $route['match'],
                    $route['final'],
                ]);
            }
            $builder->register(self::ROUTER, RuleRouter::class)->setArguments([$routes]);
        }
        $builder->setAlias(RouterInterface::class, self::ROUTER);

        $builder->register(self::FORMATTER, DiscordEmbedFormatter::class)->setArguments([$config['footer'], $config['base_path']]);

        $handler = $builder->register(self::HANDLER, DiscordHandler::class)
            ->setArguments([new Reference(self::ROUTER), $level, $config['bubble'], $config['throw_on_error']])
            ->addMethodCall('setFormatter', [new Reference(self::FORMATTER)]);
        if ($config['process_psr_3_messages']) {
            $handler->addMethodCall('pushProcessor', [new Definition(PsrLogMessageProcessor::class)]);
        }
        $builder->setAlias(DiscordHandler::class, self::HANDLER);

        $builder->register(self::BUFFERED_HANDLER, BufferHandler::class)
            ->setArguments([new Reference(self::HANDLER), $config['buffer_limit'], $level, $config['bubble'], true]);

        // Last, so records logged by other listeners of the same events are sent too.
        $flush = $builder->register('aelith_monolog_discord.flush_buffer_listener', FlushBufferListener::class)
            ->setArguments([new Reference(self::BUFFERED_HANDLER)]);
        foreach (self::FLUSH_EVENTS as $event) {
            $flush->addTag('kernel.event_listener', ['event' => $event, 'method' => '__invoke', 'priority' => -2048]);
        }
    }

    /**
     * @param array{type: string, url: mixed, username: ?string, avatar_url: ?string, thread_id: ?string, token: mixed, channel_id: ?string} $transport
     * @param array{timeout: float, max_retry_delay: float, bot_token: mixed}                                                                $config
     */
    private function transport(string $name, array $transport, array $config): Definition
    {
        $client = new Reference(self::HTTP_CLIENT);

        if ('webhook' === $transport['type']) {
            return new Definition(WebhookTransport::class, [
                self::secret($transport['url'], \sprintf('transports.%s.url', $name)), $transport['username'], $transport['avatar_url'], $transport['thread_id'],
                $client, $config['timeout'], $config['max_retry_delay'], $name,
            ]);
        }

        $token = self::secret($transport['token'], \sprintf('transports.%s.token', $name))
            ?? self::secret($config['bot_token'], 'bot_token');
        if (null === $token) {
            throw new InvalidConfigurationException(\sprintf('Transport "%s" of "aelith_monolog_discord" is a bot: set its "token" or the shared "bot_token".', $name));
        }

        return new Definition(BotTransport::class, [
            $token, (string) $transport['channel_id'], $client, $config['timeout'], $config['max_retry_delay'], $name,
        ]);
    }

    private static function secret(mixed $value, string $path): ?string
    {
        if (null !== $value && !\is_string($value)) {
            throw new InvalidConfigurationException(\sprintf('"aelith_monolog_discord.%s" must be a string, such as "%%env(NAME)%%", %s given.', $path, get_debug_type($value)));
        }

        return $value;
    }

    private static function level(string|int $level, string $path): int
    {
        try {
            return Levels::parse($level)->value;
        } catch (\InvalidArgumentException) {
            throw new InvalidConfigurationException(\sprintf('"aelith_monolog_discord.%s" is "%s", not a Monolog level (debug, info, notice, warning, error, critical, alert, emergency).', $path, $level));
        }
    }
}
