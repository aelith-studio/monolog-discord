# Symfony

The package ships `AelithMonologDiscordBundle`, for Symfony 6.4, 7.x and 8.x with
[MonologBundle](https://github.com/symfony/monolog-bundle).

## Install

```bash
composer require aelith/monolog-discord
```

Symfony Flex registers the bundle. Without Flex, add it to `config/bundles.php`:

```php
return [
    // ...
    Aelith\MonologDiscord\AelithMonologDiscordBundle::class => ['all' => true],
];
```

## Configure the channels and routes

Create `config/packages/aelith_monolog_discord.yaml`. A **transport** is a Discord channel; a
**route** says which logs go to which transport.

```yaml
aelith_monolog_discord:
    footer: 'my-app · %kernel.environment%'

    transports:
        alerts:
            type: webhook
            url: '%env(DISCORD_ALERTS_WEBHOOK)%'
        errors:
            type: webhook
            url: '%env(DISCORD_ERRORS_WEBHOOK)%'

    routes:
        # Critical and worse: the alerts channel only.
        - transport: alerts
          level: critical
          final: true
        # Every other error, except from noisy channels.
        - transport: errors
          level: error
          channels: ['!event', '!doctrine', '!deprecation']
```

Put the webhook URLs in `.env.local` or in the [secrets vault](https://symfony.com/doc/current/configuration/secrets.html),
not in a committed file:

```bash
php bin/console secrets:set DISCORD_ALERTS_WEBHOOK --env=prod
```

Every option is described in the [configuration reference](configuration.md), and routes in
[Routing](routing.md).

## Plug the handler into Monolog

The bundle defines the handler; MonologBundle decides when it runs. Add it as a `service`
handler, usually in production only:

```yaml
# config/packages/monolog.yaml
when@prod:
    monolog:
        handlers:
            # ... your existing handlers
            discord:
                type: service
                id: aelith_monolog_discord.buffered_handler
```

Two handler services are available:

| Service | When records are sent |
| --- | --- |
| `aelith_monolog_discord.buffered_handler` | **Recommended.** At the end of the request, the console command or the Messenger message, grouped per channel, up to 10 per Discord message. Sent early when `buffer_limit` records are waiting. |
| `aelith_monolog_discord.handler` | Each record right away: one HTTP call per record, while the request runs. |

The bundle flushes the buffered handler at the end of each request (`kernel.terminate`), each
console command (`console.terminate`) and each Messenger message, and PHP flushes it on
shutdown. With PHP-FPM, Symfony has already sent the response by then, so visitors never wait
for Discord. This also holds on worker runtimes such as FrankenPHP or RoadRunner.

MonologBundle options on a `service` handler:

- `channels` works as usual, and is applied before the routes:
  `channels: ['!event', '!doctrine']`.
- `level`, `bubble` and `process_psr_3_messages` are **ignored** for `service` handlers, and
  `formatter` is refused: set them under `aelith_monolog_discord` instead (see the
  [configuration reference](configuration.md)).

To keep Discord out of a given environment, only declare the MonologBundle handler there
(`when@prod` above). The `aelith_monolog_discord` configuration can stay shared: nothing is
sent unless the handler is plugged in.

## Add the project, the tenant or the user to every log

Routes and embeds use the record's **context** (what you pass when logging) and **extra** (what
processors add). A processor tags every record without touching the logging calls:

```php
namespace App\Logging;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;

#[AsMonologProcessor]
final class TenantProcessor
{
    public function __construct(private readonly TenantContext $tenants)
    {
    }

    public function __invoke(LogRecord $record): LogRecord
    {
        $record->extra['tenant'] = $this->tenants->current()?->getSlug();
        $record->extra['project'] = 'shop';

        return $record;
    }
}
```

(`TenantContext` stands for whatever knows the current tenant in your application.) Routes can
then match `extra.tenant` and `extra.project`, and every embed shows them as fields.

## Logging

Nothing changes in your code: inject `Psr\Log\LoggerInterface` and log.

```php
$this->logger->error('Payment refused for order {order}', [
    'order' => $order->getId(),
    'exception' => $exception,
]);
```

`{order}` is replaced with the context value, and the exception is shown with its file, trace
and causes. See [Messages](messages.md).

## Testing your setup

Log something from a console command in the environment that has the handler plugged in:

```bash
php bin/console about --env=prod   # check the environment loads
```

```php
#[AsCommand('app:discord-test')]
final class DiscordTestCommand extends Command
{
    public function __construct(private readonly LoggerInterface $logger)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->logger->critical('Discord logging works', ['sent_by' => 'app:discord-test']);

        return Command::SUCCESS;
    }
}
```

If nothing arrives, see [Troubleshooting](troubleshooting.md).
