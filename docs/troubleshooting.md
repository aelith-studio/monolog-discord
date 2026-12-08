# Troubleshooting

## Nothing shows up in Discord

Work down this list:

1. **Is the handler plugged in for this environment?** The bundle configuration alone sends
   nothing: MonologBundle must have a `service` handler with the ID
   `aelith_monolog_discord.buffered_handler` or `aelith_monolog_discord.handler`, in the
   environment you are testing (often only `when@prod`). Check with
   `php bin/console debug:config monolog --env=prod`.
2. **Does a route take the record?** Compare its level, Monolog channel and context with your
   routes: a record matching no route is not sent. Remember the handler-wide `level` too, and the
   `channels` of the MonologBundle handler.
3. **Is something written to PHP's error log?** Every failure to post leaves a line starting with
   `[monolog-discord]`. On the command line it goes to `stderr`; under PHP-FPM, to the pool's
   error log. Set `throw_on_error: true` temporarily to see it as an exception instead.
4. **Is the buffer flushed?** With the buffered handler, records leave at the end of the
   request, command or message. A script that never ends (or is killed) never flushes: call
   `$logger->reset()` in long-running loops.
5. **Does another handler stop the record first?** A handler with `bubble: false` placed before
   this one keeps records from reaching it.

## Errors in the error log

| Message | Cause and fix |
| --- | --- |
| `The URL of Discord webhook "x" is missing or is not an https:// URL.` | The environment variable is unset or empty in this environment. |
| `The bot token of Discord transport "x" is missing.` | Set `bot_token`, or `token` on the transport. |
| `The channel ID of Discord transport "x" should be digits only` | Use the numeric ID (see [Finding an ID](discord-setup.md#finding-an-id)), quoted in YAML. |
| `answered HTTP 401` | Wrong or reset bot token. |
| `answered HTTP 403` with code `50001` (Missing Access) or `50013` (Missing Permissions) | The bot cannot see or post in the channel: check its permissions there (View Channels, Send Messages, Embed Links). A brand-new bot may also need to connect to the Gateway once: see [Discord setup › Bot](discord-setup.md#bot). |
| `answered HTTP 404` with code `10015` (Unknown Webhook) | The webhook was deleted or its URL is wrong. |
| `answered HTTP 404` with code `10003` (Unknown Channel) | Wrong `channel_id`, or the bot is not on that server. |
| `answered HTTP 400` with code `50035` (Invalid Form Body) | Discord refused the content. Most often a webhook `username` containing "discord" or "clyde", or an invalid `avatar_url`. Otherwise please [open an issue](https://github.com/aelith-studio/monolog-discord/issues) with the message. |
| `answered HTTP 429` | Rate limited for longer than `max_retry_delay`: send fewer records (see [Volume and rate limits](reliability.md#volume-and-rate-limits)). |
| `Could not reach Discord` | Network, DNS, proxy or firewall issue between the server and `discord.com`, or the `timeout` was reached. |

## A role is shown but nobody is notified

The role must allow mentions: see [Discord setup › Mentions](discord-setup.md#mentions). Also
check that the role ID is in `mention_roles` of the route that matched first: when two routes
send to the same transport, the first one's mentions are used.

## Some fields are missing or cut

Discord limits the size of messages; the handler shortens the description and drops the last
fields rather than have Discord refuse the message. See
[Messages › Discord's limits](messages.md#discords-limits).

## `{placeholders}` are not replaced

Keep `process_psr_3_messages: true` (the default). MonologBundle's own option of the same name
has no effect on `service` handlers.

## The application logs about its own Discord calls

If you set `http_client` to the framework's client, its requests are logged on the
`http_client` channel and can reach this handler. Remove `http_client` to use the bundle's own
silent client, or exclude the channel: `channels: ['!http_client']` on the MonologBundle
handler.
