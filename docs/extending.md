# Extending

Three interfaces let you change how records are routed, formatted and sent.

## A custom router

`routes` covers fixed channels. When destinations come from your data (a Discord channel per
tenant stored in a database, say), implement `RouterInterface`:

```php
namespace App\Logging;

use Aelith\MonologDiscord\Routing\Destination;
use Aelith\MonologDiscord\Routing\RouterInterface;
use Aelith\MonologDiscord\Transport\BotTransport;
use Monolog\Level;
use Monolog\LogRecord;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;

final class TenantDiscordRouter implements RouterInterface, ResetInterface
{
    /** @var array<string, Destination|null> one per tenant, so its records share messages */
    private array $destinations = [];

    public function __construct(
        private readonly TenantDirectory $tenants,
        #[Autowire(env: 'DISCORD_BOT_TOKEN')] private readonly string $botToken,
    ) {
    }

    public function route(LogRecord $record): array
    {
        $tenant = $record->extra['tenant'] ?? null;
        if (!\is_string($tenant) || $record->level->isLowerThan(Level::Warning)) {
            return [];
        }

        $destination = $this->destinations[$tenant] ??= $this->destinationOf($tenant);

        return null === $destination ? [] : [$destination];
    }

    /** Forget cached channels between requests, so a changed channel is picked up. */
    public function reset(): void
    {
        $this->destinations = [];
    }

    private function destinationOf(string $tenant): ?Destination
    {
        $channelId = $this->tenants->discordChannelOf($tenant);

        return null === $channelId ? null : new Destination($tenant, new BotTransport($this->botToken, $channelId, name: $tenant));
    }
}
```

(`TenantDirectory` stands for your own lookup.) Then point the bundle at it, instead of
`routes`:

```yaml
aelith_monolog_discord:
    level: warning        # the router is not even called below this level
    router: App\Logging\TenantDiscordRouter
```

Guidelines:

- **Return the same `Destination` object** for a channel every time (cache them as above):
  records are grouped into the same Discord messages by transport object.
- **Keep it cheap.** The router runs for every record at or above the handler's `level`. Cache
  lookups, and raise `level`.
- **Do not log from the router**, nor from what it calls (a Doctrine query logged on the
  `doctrine` channel, say): it would route its own records. Monolog stops such loops, but drops
  records when it does.
- **Return several destinations** to send a record to several channels, and build `RuleRouter`
  and `Route` objects inside your router to reuse their matching.

## A custom formatter

The handler needs a formatter that returns an `Aelith\MonologDiscord\Message\Embed`. To adjust
the default one, decorate it. This adds a link to the page that logged:

```php
namespace App\Logging;

use Aelith\MonologDiscord\Formatter\DiscordEmbedFormatter;
use Aelith\MonologDiscord\Message\Embed;
use Aelith\MonologDiscord\Message\EmbedField;
use Monolog\Formatter\FormatterInterface;
use Monolog\LogRecord;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\HttpFoundation\RequestStack;

#[AsDecorator('aelith_monolog_discord.formatter')]
final class RequestLinkFormatter implements FormatterInterface
{
    public function __construct(
        #[AutowireDecorated] private readonly DiscordEmbedFormatter $inner,
        private readonly RequestStack $requests,
    ) {
    }

    public function format(LogRecord $record): Embed
    {
        $embed = $this->inner->format($record);
        $request = $this->requests->getMainRequest();
        if (null === $request) {
            return $embed;
        }

        return new Embed(
            $embed->title,
            $embed->description,
            $embed->color,
            [new EmbedField('Page', $request->getMethod().' '.$request->getUri()), ...$embed->fields],
            $embed->timestamp,
            $embed->footer,
        );
    }

    public function formatBatch(array $records): array
    {
        return array_map($this->format(...), $records);
    }
}
```

Embeds are immutable and fit Discord's limits when built: create a new one rather than
changing it. Without Symfony, pass your formatter to `$handler->setFormatter()`.

## A custom transport

A transport posts one `DiscordMessage` to one channel:

```php
namespace Aelith\MonologDiscord\Transport;

use Aelith\MonologDiscord\Message\DiscordMessage;

interface DiscordTransportInterface
{
    /**
     * @throws DiscordTransportException when Discord did not accept the message
     */
    public function send(DiscordMessage $message): void;
}
```

`$message->toArray()` is the JSON body Discord expects, for webhooks and bots alike. A
transport that keeps messages in memory is handy to test your routes in your own test suite:

```php
use Aelith\MonologDiscord\Message\DiscordMessage;
use Aelith\MonologDiscord\Transport\DiscordTransportInterface;

final class InMemoryTransport implements DiscordTransportInterface
{
    /** @var list<DiscordMessage> */
    public array $messages = [];

    public function send(DiscordMessage $message): void
    {
        $this->messages[] = $message;
    }
}
```

A transport could also hand messages to a queue, such as Symfony Messenger, to post them from a
worker: `DiscordMessage` is serializable. The buffered handler already posts after the response
is sent, though, so this is rarely worth it.

In the bundle, transports are services named `aelith_monolog_discord.transport.<name>`: to swap
one, decorate it with `#[AsDecorator('aelith_monolog_discord.transport.alerts')]`.
