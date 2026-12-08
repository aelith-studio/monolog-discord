# Configuration reference

All options live under `aelith_monolog_discord`. `php bin/console config:dump-reference
aelith_monolog_discord` prints the same tree with defaults.

## Full example

```yaml
aelith_monolog_discord:
    level: debug
    bubble: true
    throw_on_error: false
    process_psr_3_messages: true
    buffer_limit: 100
    http_client: null
    timeout: 5.0
    max_retry_delay: 2.0
    bot_token: '%env(default::DISCORD_BOT_TOKEN)%'
    footer: 'my-app · %kernel.environment%'
    base_path: '%kernel.project_dir%'
    router: null

    transports:
        alerts:
            type: webhook
            url: '%env(DISCORD_ALERTS_WEBHOOK)%'
            username: 'My App'
            avatar_url: 'https://example.com/logo.png'
            thread_id: null
        billing:
            type: bot
            channel_id: '112233445566778899'
            token: null          # falls back to bot_token

    routes:
        - transport: alerts
          level: critical
          max_level: null
          channels: []
          match: {}
          mention_roles: ['123456789012345678']
          mention_users: []
          final: true
        - transport: billing
          level: error
          channels: [billing]
```

## Handler

| Option | Default | Description |
| --- | --- | --- |
| `level` | `debug` | Lowest level the handler takes at all. Routes then choose among these records, so this is mostly a cheap first filter. A name (`error`, case-insensitive) or a value (`400`). |
| `bubble` | `true` | Whether records go on to the handlers after this one. |
| `throw_on_error` | `false` | When posting fails, throw to the code that logged instead of writing a line to PHP's error log. Leave it off in production: a Discord outage would turn every logged error into a failed request. |
| `process_psr_3_messages` | `true` | Replace `{placeholders}` in messages with the matching context values (MonologBundle does not do it for `service` handlers). |
| `buffer_limit` | `100` | How many records `aelith_monolog_discord.buffered_handler` keeps before sending them early. `0` keeps everything until the end of the request. |
| `footer` | `null` | Text under every embed, such as `'my-app · %kernel.environment%'`, to tell environments or applications apart in a shared channel. |
| `base_path` | `%kernel.project_dir%` | Removed from the start of file paths in exceptions, so they read `src/Controller/...`. `null` keeps full paths. |

## HTTP

| Option | Default | Description |
| --- | --- | --- |
| `http_client` | `null` | ID of a `Symfony\Contracts\HttpClient\HttpClientInterface` service to post with (to go through a proxy, say). By default the bundle creates its own client, which logs nothing. **A client that logs its requests to a logger that posts to Discord would loop**: do not pass the framework's `http_client` unless its `http_client` Monolog channel is excluded from this handler. |
| `timeout` | `5.0` | Seconds each call to Discord may take before it is given up. |
| `max_retry_delay` | `2.0` | When Discord rate-limits a call and asks to wait at most this many seconds, the handler waits and retries once. A longer wait drops the message (and writes it to PHP's error log). |

## Transports

`transports` maps a name of your choice to a Discord channel. Names appear in routes and in
error messages.

| Option | Applies to | Description |
| --- | --- | --- |
| `transports.<name>.type` | both | `webhook` or `bot`. Required. |
| `transports.<name>.url` | webhook | The webhook URL. Required for a webhook. A secret: use `%env()%`. |
| `transports.<name>.username` | webhook | Author name shown instead of the webhook's. Discord refuses names containing "discord" or "clyde". |
| `transports.<name>.avatar_url` | webhook | Author avatar shown instead of the webhook's. |
| `transports.<name>.thread_id` | webhook | ID of a thread or forum post of the webhook's channel to post in. |
| `transports.<name>.token` | bot | The bot token. Defaults to `bot_token`. A secret: use `%env()%`. |
| `transports.<name>.channel_id` | bot | ID of the channel (or thread) to post in. Required for a bot. Quote it in YAML. |

| Option | Default | Description |
| --- | --- | --- |
| `bot_token` | `null` | Token shared by every `bot` transport that does not set its own `token`. |

A webhook URL or bot token that resolves to an empty value at runtime (an unset
`%env(default::...)%`) does not break the application: that transport fails when it sends, and
the failure is written to PHP's error log.

## Routes

`routes` is a list. Each record goes to the transport of **every** route it matches, in order,
until a matching route has `final: true`. Records matching no route are not sent. See
[Routing](routing.md) for examples.

| Option | Default | Description |
| --- | --- | --- |
| `routes[].transport` | | Name of a transport. Required. |
| `routes[].level` | `debug` | Lowest level the route takes. |
| `routes[].max_level` | `null` | Highest level the route takes. `null` for no limit. |
| `routes[].channels` | `[]` | Monolog channels the route takes: only those listed, or all but those listed with a `!` prefix (`['!event', '!doctrine']`). Do not mix both kinds. Empty for all. |
| `routes[].match` | `{}` | Values the record must have: `context.<key>` or `extra.<key>` mapped to a value or a list of values. Every path must match. See [Routing › Matching values](routing.md#matching-values). |
| `routes[].mention_roles` | `[]` | IDs of the roles to ping. |
| `routes[].mention_users` | `[]` | IDs of the users to ping. |
| `routes[].final` | `false` | Try no later route once this one matches. |

| Option | Default | Description |
| --- | --- | --- |
| `router` | `null` | ID of a service implementing `Aelith\MonologDiscord\Routing\RouterInterface`, used instead of `routes` (you cannot set both). See [Extending › A custom router](extending.md#a-custom-router). |

## Services

| Service ID | Class | Description |
| --- | --- | --- |
| `aelith_monolog_discord.buffered_handler` | `Monolog\Handler\BufferHandler` | The handler to plug into MonologBundle (recommended). |
| `aelith_monolog_discord.handler` (alias `Aelith\MonologDiscord\Handler\DiscordHandler`) | `DiscordHandler` | Sends each record right away. |
| `aelith_monolog_discord.router` (alias `Aelith\MonologDiscord\Routing\RouterInterface`) | `RuleRouter` | Built from `routes`, or your `router` service. |
| `aelith_monolog_discord.formatter` | `DiscordEmbedFormatter` | Turns records into embeds. Decorate it to change them: see [Extending › A custom formatter](extending.md#a-custom-formatter). |
| `aelith_monolog_discord.transport.<name>` | `WebhookTransport` or `BotTransport` | One per transport. |
| `aelith_monolog_discord.http_client` | `HttpClientInterface` | The client transports post with. |
