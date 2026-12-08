<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Message;

/**
 * Discord's message limits: a payload over any of them is rejected with a 400.
 *
 * @see https://discord.com/developers/docs/resources/message#embed-object-embed-limits
 *
 * @internal
 */
final class Limits
{
    public const CONTENT = 2000;
    public const EMBEDS_PER_MESSAGE = 10;
    public const EMBED_TITLE = 256;
    public const EMBED_DESCRIPTION = 4096;
    public const EMBED_FIELDS = 25;
    public const FIELD_NAME = 256;
    public const FIELD_VALUE = 1024;
    public const EMBED_FOOTER = 2048;
    /** Title, description, field names and values and footer of all the embeds of one message. */
    public const EMBEDS_TOTAL = 6000;
    public const MENTIONS_PER_KIND = 100;
}
