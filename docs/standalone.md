# Without Symfony

The handler is plain Monolog 3: the bundle only builds the same objects from YAML.

```bash
composer require aelith/monolog-discord
```

## Building the handler

```php
use Aelith\MonologDiscord\Formatter\DiscordEmbedFormatter;
use Aelith\MonologDiscord\Handler\DiscordHandler;
use Aelith\MonologDiscord\Message\Mentions;
use Aelith\MonologDiscord\Routing\Destination;
use Aelith\MonologDiscord\Routing\Route;
use Aelith\MonologDiscord\Routing\RuleRouter;
use Aelith\MonologDiscord\Transport\BotTransport;
use Aelith\MonologDiscord\Transport\WebhookTransport;
use Monolog\Handler\BufferHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\Processor\PsrLogMessageProcessor;

// 1. Destinations: a transport (a channel), a name for error messages, and who to ping.
$alerts = new Destination(
    'alerts',
    new WebhookTransport(getenv('DISCORD_ALERTS_WEBHOOK') ?: null, username: 'My App', name: 'alerts'),
    new Mentions(roles: ['123456789012345678']),
);
$billing = new Destination(
    'billing',
    new BotTransport(getenv('DISCORD_BOT_TOKEN') ?: null, '112233445566778899', name: 'billing'),
);

// 2. Routes, checked in order.
$router = new RuleRouter([
    new Route($alerts, Level::Critical, final: true),
    new Route($billing, Level::Error, channels: ['billing']),
    new Route($billing, Level::Warning, match: ['extra.tenant' => 'acme']),
]);

// 3. The handler.
$discord = new DiscordHandler($router);
$discord->setFormatter(new DiscordEmbedFormatter(footer: 'my-app · prod', projectDir: __DIR__));
$discord->pushProcessor(new PsrLogMessageProcessor());

// 4. Buffered, so each request or script run sends its records together at the end.
$logger = new Logger('app', [
    new StreamHandler('php://stderr', Level::Debug),
    new BufferHandler($discord, bufferLimit: 100, flushOnOverflow: true),
]);

$logger->critical('Database unreachable', ['host' => 'db1']);
```

`BufferHandler` sends what it holds when PHP shuts down, when `$logger->close()` or
`$logger->reset()` is called, and early when `bufferLimit` records are waiting. In a long-running
process (a queue worker, a ReactPHP or Swoole server), call `$logger->reset()` after each job or
request. Without the buffer, `DiscordHandler` posts each record as it is logged.

## The classes

| Class | Role |
| --- | --- |
| `Handler\DiscordHandler` | The Monolog handler. `new DiscordHandler(RouterInterface $router, $level = Level::Debug, bool $bubble = true, bool $throwOnError = false)`. |
| `Routing\RuleRouter` | Picks destinations from a list of `Route`s. |
| `Routing\Route` | `new Route(Destination $destination, $level = Level::Debug, $maxLevel = null, array $channels = [], array $match = [], bool $final = false)`. Same rules as in [Routing](routing.md); `$maxLevel` is `max_level`. |
| `Routing\Destination` | `new Destination(string $name, DiscordTransportInterface $transport, Mentions $mentions = new Mentions())`. |
| `Message\Mentions` | `new Mentions(array $roles = [], array $users = [])`: Discord IDs. |
| `Transport\WebhookTransport` | `new WebhookTransport(?string $url, ?string $username = null, ?string $avatarUrl = null, ?string $threadId = null, ?HttpClientInterface $httpClient = null, float $timeout = 5.0, float $maxRetryDelay = 2.0, string $name = 'webhook')`. |
| `Transport\BotTransport` | `new BotTransport(?string $token, string $channelId, ?HttpClientInterface $httpClient = null, float $timeout = 5.0, float $maxRetryDelay = 2.0, string $name = 'bot')`. |
| `Formatter\DiscordEmbedFormatter` | `new DiscordEmbedFormatter(?string $footer = null, ?string $projectDir = null, int $maxTraceLines = 15)`. The default formatter of the handler. |

Levels can be given as `Level` cases, names (`'error'`) or values (`400`) everywhere.

Reuse one `Destination` (or at least one transport object) per channel: records are grouped
into the same Discord messages by transport object.

## Posting without Monolog

Transports can post any message, for a deployment notice for instance:

```php
use Aelith\MonologDiscord\Message\DiscordMessage;
use Aelith\MonologDiscord\Message\Embed;
use Aelith\MonologDiscord\Message\EmbedField;

$transport->send(new DiscordMessage(
    [new Embed('Deployed v1.4.0', 'Release notes: see the changelog.', 0x2ECC71, [new EmbedField('By', 'ci', inline: true)])],
    content: 'New release',
));
```

`send()` throws `Aelith\MonologDiscord\Transport\DiscordTransportException` when Discord does
not accept the message.
