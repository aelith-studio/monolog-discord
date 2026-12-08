# Routing

A **route** sends the records that pass all its conditions to one transport (a Discord
channel). The handler checks routes in order:

- a record goes to the transport of **every** route it matches;
- it stops at the first matching route with `final: true`;
- if two matching routes point to the same transport, the record is sent there once, with the
  mentions of the first;
- a record matching no route is not sent.

The examples use the bundle's YAML. The same rules exist in PHP as `Route` objects: see
[Without Symfony](standalone.md).

## Conditions

| Condition | Takes a record when |
| --- | --- |
| `level` | its level is at least this one (default `debug`). |
| `max_level` | its level is at most this one. |
| `channels` | its Monolog channel is listed, or, with `!` prefixes, is not listed. |
| `match` | each listed path of its context or extra has one of the given values. |

All the conditions of a route must hold. Levels, from lowest to highest: `debug`, `info`,
`notice`, `warning`, `error`, `critical`, `alert`, `emergency`.

## By severity

```yaml
aelith_monolog_discord:
    transports:
        alerts: { type: webhook, url: '%env(DISCORD_ALERTS_WEBHOOK)%' }
        errors: { type: webhook, url: '%env(DISCORD_ERRORS_WEBHOOK)%' }
        warnings: { type: webhook, url: '%env(DISCORD_WARNINGS_WEBHOOK)%' }
    routes:
        - { transport: alerts, level: critical, final: true }
        - { transport: errors, level: error }
        - { transport: warnings, level: warning, max_level: warning }
```

Critical, alert and emergency go to `alerts` only; errors to `errors`; warnings to `warnings`.
Without `final: true`, critical records would also reach `errors`.

## By Monolog channel

Symfony and your services log on named channels (`request`, `security`, `doctrine`, or your
own with `#[WithMonologChannel('billing')]`).

```yaml
aelith_monolog_discord:
    transports:
        billing: { type: webhook, url: '%env(DISCORD_BILLING_WEBHOOK)%' }
        errors: { type: webhook, url: '%env(DISCORD_ERRORS_WEBHOOK)%' }
    routes:
        # Warnings and worse from the billing code.
        - { transport: billing, level: warning, channels: [billing] }
        # Errors from everything else, minus the noise.
        - { transport: errors, level: error, channels: ['!billing', '!event', '!doctrine', '!deprecation'] }
```

## Matching values

`match` looks into the record's **context** (the array passed when logging) and **extra** (what
processors add). Each key is a path, each value what it must equal:

```yaml
match:
    context.tenant: acme             # the "tenant" context entry is "acme"
    extra.project: [shop, blog]      # the "project" extra is "shop" or "blog"
    context.order.status: failed     # dots go down nested arrays: $context['order']['status']
    extra.user_id: null              # no "user_id" extra, or a null one
```

- A path starts with `context.` or `extra.`.
- A list means "one of these".
- Values compare as text: `42` matches `'42'`, `true` matches `1`, a backed enum matches its
  value (`TenantSlug::Acme` matches `acme`), any `Stringable` object its string.
- `null` matches a missing entry as well as a `null` one.
- An array or an object without a string form never matches.

### By project

When several applications share a Discord server, tag each one's logs with a processor (see
[Symfony › Add the project, the tenant or the user to every log](symfony.md#add-the-project-the-tenant-or-the-user-to-every-log)),
then route on it:

```yaml
aelith_monolog_discord:
    transports:
        shop: { type: bot, channel_id: '111111111111111111' }
        blog: { type: bot, channel_id: '222222222222222222' }
    bot_token: '%env(DISCORD_BOT_TOKEN)%'
    routes:
        - { transport: shop, level: error, match: { extra.project: shop } }
        - { transport: blog, level: error, match: { extra.project: blog } }
```

If each application has its own configuration, the `footer` option (`'shop · prod'`) is often
enough to tell them apart in a shared channel.

### By tenant

```yaml
aelith_monolog_discord:
    bot_token: '%env(DISCORD_BOT_TOKEN)%'
    transports:
        platform: { type: bot, channel_id: '333333333333333333' }
        acme: { type: bot, channel_id: '444444444444444444' }
    routes:
        # Acme's own channel: its warnings and errors.
        - { transport: acme, level: warning, match: { extra.tenant: acme } }
        # The platform team sees every tenant's errors.
        - { transport: platform, level: error }
```

With many tenants, or tenants created at runtime, list them in code rather than in YAML: see
[Extending › A custom router](extending.md#a-custom-router).

## Mentions

A route can ping roles or users, so that some logs notify people instead of waiting to be read:

```yaml
routes:
    - transport: alerts
      level: critical
      mention_roles: ['123456789012345678']   # the on-call role
      mention_users: ['876543210987654321']
      final: true
```

- The mentions are written at the top of the message, above the embeds.
- When a batch of records takes several messages, only the first one pings.
- Nothing else can ping: Discord is told to allow exactly these roles and users. A logged
  `@everyone`, `@here` or `<@id>` stays plain text.

See [Discord setup › Finding an ID](discord-setup.md#finding-an-id) for the IDs, and
[Mentions](discord-setup.md#mentions) if a role is not notified.

## Order matters

Routes are checked top to bottom, so put `final` routes first:

```yaml
routes:
    # 1. Security incidents: their own channel, and nowhere else.
    - { transport: security, level: warning, channels: [security], final: true }
    # 2. Anything critical: page the on-call team, and go on.
    - { transport: alerts, level: critical, mention_roles: ['123456789012345678'] }
    # 3. All errors, critical ones included.
    - { transport: errors, level: error }
```

A critical database error goes to `alerts` (with a ping) **and** `errors`; a security warning
goes to `security` only.
