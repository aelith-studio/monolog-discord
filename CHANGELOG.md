# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project follows
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.0.0] - 2026-12-08

First release.

### Added

- `DiscordHandler`, a Monolog 3 handler that posts records to Discord as embeds.
- Two transports: `WebhookTransport` (a channel webhook, with optional author name, avatar and
  thread) and `BotTransport` (a bot token and a channel ID).
- Routing with `RuleRouter` and `Route`: by minimum and maximum level, by Monolog channel
  (included or excluded) and by any value of the record's context or extra (`context.tenant`,
  `extra.project`...), with `final` routes. `RouterInterface` to route from your own data.
- Role and user mentions per route; no other mention can ping, whatever the logged text says.
- `DiscordEmbedFormatter`: one embed per record, colored by level, one field per context and
  extra entry, exceptions shown with their file, trace and causes. Logged Markdown is escaped.
- Discord's limits enforced before sending: 10 embeds and 6,000 characters per message,
  25 fields per embed, and the per-part lengths.
- Batches (from Monolog's `BufferHandler`) grouped per channel in as few messages as possible.
- One retry after a short rate limit; failures written to PHP's error log instead of thrown,
  unless `throwOnError` is set. Error messages never contain a webhook URL or a bot token.
- `AelithMonologDiscordBundle` for Symfony 6.4, 7.x and 8.x, with a direct and a buffered handler
  service. The buffered handler is flushed at the end of each request, console command and
  Messenger message, also on worker runtimes (FrankenPHP, RoadRunner).

[Unreleased]: https://github.com/aelith-studio/monolog-discord/compare/v1.0.0...HEAD
[1.0.0]: https://github.com/aelith-studio/monolog-discord/releases/tag/v1.0.0
