# Reliability and security

Logging must never be the reason a request fails. This page lists what the handler does when
Discord does not cooperate, and what it keeps secret.

## When posting fails

A failure to post never reaches the code that logged. The handler writes one line to PHP's
error log (the web server's or PHP-FPM's error log, or `stderr` on the command line) and goes
on:

```text
[monolog-discord] 3 log record(s) for "alerts" were not sent: Discord webhook "alerts" answered HTTP 404: {"message": "Unknown Webhook", "code": 10015}
```

Each Discord message is sent on its own: if one channel fails, the others still get theirs.
The records that failed are not retried later. Keep a file or log-platform handler next to
Discord so nothing is lost.

Set `throw_on_error: true` (or `throwOnError` in PHP) to get a
`DiscordTransportException` instead, in development or tests for instance.

| Situation | What happens |
| --- | --- |
| Discord answers 2xx | Sent. |
| Rate limited (HTTP 429) for at most `max_retry_delay` seconds (default 2) | Waits that long, retries once. |
| Rate limited for longer, or again | Dropped, reported in the error log. |
| Any other HTTP error (400, 401, 403, 404, 5xx) | Dropped, reported with Discord's answer. |
| Network error, DNS failure | Dropped, reported. |
| No answer within `timeout` (default 5 s) | Dropped, reported. The whole call never takes more than twice `timeout`. |
| Webhook URL or bot token empty or invalid | Nothing is sent, reported. The application still starts. |

## Volume and rate limits

Discord limits how fast a webhook or a bot can post (a handful of messages per second per
channel; the exact limits are not published and change). Keep Discord for what someone should
look at:

- Use the **buffered handler**: a request's records go out together, up to 10 per message.
- Route `warning` or `error` and above, not `debug` or `info`.
- Exclude chatty channels (`'!event'`, `'!doctrine'`, `'!deprecation'`, `'!php'` for PHP
  notices).
- For a flood of identical errors (a database down), wrap the handler in Monolog's
  `DeduplicationHandler`, or rely on your log platform for alerting at scale.

## Performance

- Records no route wants cost a few array lookups: they are routed before being formatted.
- With the buffered handler, posting happens after Symfony has sent the response (PHP-FPM) or
  at the end of the request, command or Messenger message.
- With the direct handler, each matching record waits for Discord while the request runs: keep
  its routes to rare records.

## Secrets

- Webhook URLs and bot tokens are passed as `#[\SensitiveParameter]` (hidden from stack
  traces on PHP 8.2+).
- Error messages and error-log lines name the transport (`webhook "alerts"`), never its URL or
  token: both are removed from any message coming from the HTTP client or from Discord.
- The bundle's own HTTP client logs nothing, so requests to Discord, URL included, never end up
  in your logs.

## Mentions and logged content

Logs often contain text from visitors (an e-mail address, a search, a form field). The handler
makes sure it cannot be abused in Discord:

- **No pings from logged text.** Each message tells Discord which roles and users may be pinged:
  only those set on the route. A logged `@everyone`, `@here`, `<@&role>` or `<@user>` is shown
  but notifies nobody.
- **No Markdown from logged text.** Messages and values are escaped, so a logged `[Click
  here](https://evil.example)` shows as typed instead of as a disguised link.

Context values are still shown as they are: do not log passwords, tokens or personal data you
would not want in a Discord channel. A processor can remove or mask them before they reach any
handler.
