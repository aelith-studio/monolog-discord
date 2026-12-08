# Messages

Each record becomes one Discord **embed**: a card with a colored side bar.

## What a record looks like

```php
$logger->error('Payment refused for order {order}', [
    'order' => 1042,
    'gateway' => 'stripe',
    'cart' => ['items' => 3, 'total' => 59.9],
    'exception' => $exception,
]);
```

with `footer: 'shop · prod'` and a processor adding a `tenant` extra, gives:

```text
┃ 🟠 ERROR · app
┃ Payment refused for order 1042
┃
┃ Exception
┃ RuntimeException: Card declined
┃ File
┃ src/Payment/Gateway.php:88
┃ Trace
┃ ┌──────────────────────────────────────┐
┃ │ src/Payment/Checkout.php:41          │
┃ │ src/Controller/CheckoutController…   │
┃ └──────────────────────────────────────┘
┃ order        gateway
┃ 1042         stripe
┃ cart
┃ ┌──────────────────────────────────────┐
┃ │ { "items": 3, "total": 59.9 }        │
┃ └──────────────────────────────────────┘
┃ tenant
┃ acme
┃ shop · prod • Today at 10:00
```

| Part | Content |
| --- | --- |
| Title | Level emoji, level name and Monolog channel. |
| Color | By level (below). |
| Description | The message, `{placeholders}` replaced when `process_psr_3_messages` is on. |
| Exception fields | When the context has an `exception` entry holding a `Throwable`: **Exception** (class and message), **File** (file and line), **Trace** (first 15 frames), **Previous** (up to 3 causes). File paths start from `base_path`. |
| Other fields | One per context entry, then one per extra entry. Short values (40 characters or fewer) sit side by side; longer values, arrays and objects take a full line, arrays and objects as pretty-printed JSON. |
| Footer | The `footer` option, if set. |
| Timestamp | The record's time, shown in each reader's time zone. |

| Level | Emoji | Color |
| --- | --- | --- |
| `debug` | ⚪ | grey `#95A5A6` |
| `info` | 🔵 | blue `#3498DB` |
| `notice` | 🟢 | teal `#1ABC9C` |
| `warning` | 🟡 | yellow `#F1C40F` |
| `error` | 🟠 | orange `#E67E22` |
| `critical` | 🔴 | red `#E74C3C` |
| `alert` | 🚨 | dark red `#992D22` |
| `emergency` | 💥 | purple `#71368A` |

Objects in the context are shown the way Monolog normalizes them: a `DateTimeInterface` as an
ISO 8601 date, a `JsonSerializable` as its JSON, a `Stringable` as its string, other objects as
their class name and public properties.

## Grouping

The buffered handler (or any Monolog `BufferHandler` around `DiscordHandler`) sends a request's
records together. They are grouped per transport, in the order they were logged, up to 10 embeds
per Discord message. 25 errors for the same channel make 3 messages, not 25.

## Discord's limits

Discord rejects a whole message when any part of it is too long. The handler fits each message
before sending it instead:

| Limit | What happens |
| --- | --- |
| Title: 256 characters | Cut, ending with `…`. |
| Description: 4,096 characters | Cut, ending with `…`. |
| Field name: 256, value: 1,024 characters | Cut, ending with `…`. Code blocks stay closed. |
| 25 fields per embed | The first 24 are kept, the 25th says how many more were not shown. |
| 6,000 characters per embed | The description is shortened first, then the last fields are dropped. |
| 10 embeds and 6,000 characters per message | The batch is split into more messages. |
| Text must be valid UTF-8 | Invalid bytes are replaced, so one bad string cannot make the payload invalid. |

The full record is still in your other log handlers: Discord is for noticing, your log files or
log platform for investigating.

## Escaping

Logged text is shown as typed, never as Markdown: `**now**`, `_x_` or a masked link
`[bank](https://...)` appear with their symbols, so a value coming from a visitor cannot format
the message or disguise a link. Mentions never ping either (see
[Routing › Mentions](routing.md#mentions)).

## Changing the format

Decorate or replace the formatter: see [Extending › A custom formatter](extending.md#a-custom-formatter).
