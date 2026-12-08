# Monolog Discord

[![CI](https://github.com/aelith-studio/monolog-discord/actions/workflows/ci.yaml/badge.svg)](https://github.com/aelith-studio/monolog-discord/actions/workflows/ci.yaml)
[![Latest version](https://img.shields.io/packagist/v/aelith/monolog-discord)](https://packagist.org/packages/aelith/monolog-discord)
[![PHP](https://img.shields.io/packagist/dependency-v/aelith/monolog-discord/php)](composer.json)
[![License](https://img.shields.io/packagist/l/aelith/monolog-discord)](LICENSE)

Send your [Monolog](https://github.com/Seldaek/monolog) logs to Discord, and route each one to
the right channel by severity, Monolog channel, project, tenant or any other context value.
Works with plain Monolog, and ships a Symfony bundle.

- **Webhooks or a bot.** Post through channel webhooks, or as a bot with one token and a channel ID
  per destination. Mix both.
- **Routing.** Rules on level (min and max), Monolog channel (included or excluded) and any
  `context` or `extra` value: `extra.tenant: acme`, `context.order.status: failed`... Or write your
  own router to pick channels from your database.
- **Readable messages.** One embed per log, colored by level, with a field per context entry and
  the exception's class, file, trace and causes.
- **Mentions.** Ping a role or a user on the routes that matter (critical errors for the on-call
  team). Nothing else can ping: a logged `@everyone` stays text.
- **Safe by default.** Discord's size limits are applied before sending, short rate limits are
  waited out, and a failure to post never breaks the request that logged. Webhook URLs and tokens
  never appear in error messages.
- **Batched.** A request's logs are sent together at its end, up to 10 per Discord message.

**Requirements:** PHP 8.1+, Monolog 3. Optional: Symfony 6.4, 7.x or 8.x with MonologBundle.

## Installation

```bash
composer require aelith/monolog-discord
```

## Quick start with Symfony

1. Create a webhook in your Discord channel (channel settings › Integrations › Webhooks) and put
   its URL in `.env.local`:

   ```dotenv
   DISCORD_ALERTS_WEBHOOK=https://discord.com/api/webhooks/123456789012345678/your-token
   ```

2. Declare the channel and the routes:

   ```yaml
   # config/packages/aelith_monolog_discord.yaml
   aelith_monolog_discord:
       footer: 'my-app · %kernel.environment%'
       transports:
           alerts:
               type: webhook
               url: '%env(DISCORD_ALERTS_WEBHOOK)%'
       routes:
           - transport: alerts
             level: error
             channels: ['!event', '!doctrine', '!deprecation']
   ```

3. Plug the handler into Monolog:

   ```yaml
   # config/packages/monolog.yaml
   when@prod:
       monolog:
           handlers:
               discord:
                   type: service
                   id: aelith_monolog_discord.buffered_handler
   ```

Every error logged in production now shows up in the channel:

```php
$logger->error('Payment refused for order {order}', ['order' => 1042, 'exception' => $e]);
```

## Quick start with plain Monolog

```php
use Aelith\MonologDiscord\Handler\DiscordHandler;
use Aelith\MonologDiscord\Routing\Destination;
use Aelith\MonologDiscord\Routing\Route;
use Aelith\MonologDiscord\Routing\RuleRouter;
use Aelith\MonologDiscord\Transport\WebhookTransport;
use Monolog\Handler\BufferHandler;
use Monolog\Level;
use Monolog\Logger;

$alerts = new Destination('alerts', new WebhookTransport(getenv('DISCORD_ALERTS_WEBHOOK') ?: null, name: 'alerts'));

$handler = new DiscordHandler(new RuleRouter([
    new Route($alerts, Level::Error),
]));

$logger = new Logger('app', [new BufferHandler($handler, bufferLimit: 100, flushOnOverflow: true)]);
$logger->error('Database unreachable', ['host' => 'db1']);
```

## Routing in one example

```yaml
aelith_monolog_discord:
    bot_token: '%env(DISCORD_BOT_TOKEN)%'
    transports:
        alerts: { type: webhook, url: '%env(DISCORD_ALERTS_WEBHOOK)%' }
        billing: { type: bot, channel_id: '112233445566778899' }
        acme: { type: bot, channel_id: '998877665544332211' }
        errors: { type: bot, channel_id: '223344556677889900' }
    routes:
        # Critical and worse: page the on-call role, and stop there.
        - { transport: alerts, level: critical, mention_roles: ['123456789012345678'], final: true }
        # Errors from the "billing" Monolog channel.
        - { transport: billing, level: error, channels: [billing] }
        # Warnings of one tenant (added to every log by a processor).
        - { transport: acme, level: warning, match: { extra.tenant: acme } }
        # All other errors.
        - { transport: errors, level: error, channels: ['!event', '!doctrine'] }
```

A record goes to every route it matches, in order, until a `final` one. See
[Routing](docs/routing.md).

## Documentation

| | |
| --- | --- |
| [Discord setup](docs/discord-setup.md) | Webhooks, bots, permissions and IDs. |
| [Symfony](docs/symfony.md) | Bundle installation, MonologBundle wiring, adding the tenant or project to every log. |
| [Configuration reference](docs/configuration.md) | Every option. |
| [Routing](docs/routing.md) | Levels, channels, context matching, mentions, route order. |
| [Messages](docs/messages.md) | What a log looks like in Discord; limits and escaping. |
| [Without Symfony](docs/standalone.md) | Plain Monolog usage and the classes. |
| [Extending](docs/extending.md) | Custom router (a channel per tenant from your database), formatter or transport. |
| [Reliability and security](docs/reliability.md) | Failures, rate limits, performance, secrets. |
| [Troubleshooting](docs/troubleshooting.md) | When nothing shows up. |

## Contributing

Issues and pull requests are welcome: see [CONTRIBUTING.md](CONTRIBUTING.md). Report security
issues privately, as described in [SECURITY.md](SECURITY.md). Changes are listed in the
[changelog](CHANGELOG.md).

## License

[MIT](LICENSE) © Aelith Studio
