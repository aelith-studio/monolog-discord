<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Message;

final class DiscordMessage
{
    public readonly string $content;

    /**
     * @param list<Embed> $embeds
     */
    public function __construct(
        public readonly array $embeds = [],
        public readonly Mentions $mentions = new Mentions(),
        string $content = '',
    ) {
        if (\count($embeds) > Limits::EMBEDS_PER_MESSAGE) {
            throw new \InvalidArgumentException(\sprintf('A Discord message holds at most %d embeds, %d given.', Limits::EMBEDS_PER_MESSAGE, \count($embeds)));
        }
        $this->content = Text::truncate(trim($mentions->toContent().' '.$content), Limits::CONTENT);
        if ([] === $embeds && '' === $this->content) {
            throw new \InvalidArgumentException('A Discord message needs content or at least one embed.');
        }
    }

    /**
     * Splits embeds into as few messages as Discord accepts, in order. Only the first message pings.
     *
     * @param list<Embed> $embeds
     *
     * @return list<self>
     */
    public static function split(array $embeds, Mentions $mentions = new Mentions()): array
    {
        $chunks = [];
        $chunk = [];
        $length = 0;
        foreach ($embeds as $embed) {
            $embedLength = $embed->length();
            if ([] !== $chunk && (Limits::EMBEDS_PER_MESSAGE === \count($chunk) || $length + $embedLength > Limits::EMBEDS_TOTAL)) {
                $chunks[] = $chunk;
                $chunk = [];
                $length = 0;
            }
            $chunk[] = $embed;
            $length += $embedLength;
        }
        if ([] !== $chunk) {
            $chunks[] = $chunk;
        }

        $messages = [];
        foreach ($chunks as $i => $chunk) {
            $messages[] = new self($chunk, 0 === $i ? $mentions : new Mentions());
        }

        return $messages;
    }

    /**
     * The JSON body Discord expects, for a webhook as for a bot.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $payload = ['allowed_mentions' => $this->mentions->toAllowedMentions()];
        if ('' !== $this->content) {
            $payload['content'] = $this->content;
        }
        if ([] !== $this->embeds) {
            $payload['embeds'] = array_map(static fn (Embed $embed): array => $embed->toArray(), $this->embeds);
        }

        return $payload;
    }
}
