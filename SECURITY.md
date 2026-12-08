# Security policy

## Supported versions

| Version | Supported |
| --- | --- |
| 1.x | Yes |

## Reporting a vulnerability

Please **do not open a public issue**. Report it privately through GitHub:
[Security › Report a vulnerability](https://github.com/aelith-studio/monolog-discord/security/advisories/new).

Include the affected version, a description of the issue and, if possible, steps to reproduce.
You will get an answer within a week. Once a fix is released, the advisory is published with
credit to you, unless you prefer otherwise.

## What this package guarantees

These are treated as security bugs if they fail:

- A webhook URL or a bot token never appears in an exception message or in the error log.
- A logged message cannot ping anyone: only the roles and users configured on a route are
  allowed in `allowed_mentions`, never `@everyone`, `@here` or a mention found in the text.
- Logged text cannot render Markdown (masked links, hidden text) in Discord.
