# Discord setup

The handler posts through a **transport**: one Discord channel, reached either through a
webhook or as a bot. You can mix both in one application.

| | Webhook | Bot |
| --- | --- | --- |
| Setup | One webhook per channel, two clicks each. | One application for all channels. |
| Configuration | One secret URL per channel. | One token, plus a channel ID per channel. |
| Author name and avatar | Set per transport. | Always the bot's. |
| Threads and forum posts | Yes, with `thread_id`. | Yes: use the thread's ID as `channel_id`. |
| Best for | A few fixed channels. | Many channels, or channels created often (one per tenant...). |

## Webhook

1. In Discord, open the channel's settings (the gear next to its name) › **Integrations** ›
   **Webhooks** › **New Webhook**.
2. Optionally rename it and give it an avatar: that is the default author of the messages.
3. Click **Copy Webhook URL**. It looks like
   `https://discord.com/api/webhooks/123456789012345678/AbCdEf...`.

Treat the URL as a password: anyone who has it can post to the channel. Keep it in an
environment variable or a secrets vault, never in the code or a committed file.

To post in a thread or an existing forum post of that channel, also note the thread's ID (see
[Finding an ID](#finding-an-id)) and set it as `thread_id`.

## Bot

1. On the [Discord Developer Portal](https://discord.com/developers/applications), create an
   application, then open **Bot** and click **Reset Token** to get the token. Keep it secret,
   like a webhook URL.
2. Under **OAuth2** › **URL Generator**, tick the `bot` scope, then the permissions **View
   Channels**, **Send Messages** and **Embed Links** (and **Send Messages in Threads** to post in
   threads). Open the generated URL to add the bot to your server.
3. Make sure the bot can see each channel you will post to: a private channel needs the bot (or
   one of its roles) added to it.
4. Note the ID of each channel (see below).

Discord asks a bot to have connected to its Gateway (the real-time WebSocket API) at least once
before it can post with the HTTP API, which is what this package uses. If posting fails with
HTTP 403 or 401 on a brand-new bot although the token and permissions are right, connect it
once with any Discord library, or use a webhook instead.

## Finding an ID

Role, user, channel and thread IDs are long numbers (17 to 20 digits).

1. Enable **Developer Mode**: User Settings › **Advanced** › **Developer Mode**.
2. Right-click a channel, a thread, a role (Server Settings › Roles) or a user, then **Copy ID**.

In YAML, quote IDs (`'112233445566778899'`) so they stay text.

## Mentions

To ping people on some logs (`critical` errors for the on-call team, say), give the route the
IDs of the roles or users to ping: see [Routing › Mentions](routing.md#mentions). If a role
shows up in the message but nobody gets notified, allow it to be pinged: Server Settings ›
Roles › the role › **Allow anyone to @mention this role**, or, for a bot, give it the **Mention
@everyone, @here, and All Roles** permission.
