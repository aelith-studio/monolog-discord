<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Message;

/**
 * One Discord embed, cut to fit Discord's limits: the description is shortened and the last
 * fields are dropped rather than having Discord reject the whole message.
 */
final class Embed
{
    public readonly string $title;
    public readonly string $description;
    public readonly ?string $footer;
    /** @var list<EmbedField> */
    public readonly array $fields;

    /**
     * @param list<EmbedField> $fields in order of importance: the last ones go first when space runs out
     */
    public function __construct(
        string $title,
        string $description = '',
        public readonly ?int $color = null,
        array $fields = [],
        public readonly ?\DateTimeInterface $timestamp = null,
        ?string $footer = null,
    ) {
        $this->title = Text::truncate($title, Limits::EMBED_TITLE);
        $this->footer = null === $footer ? null : Text::truncate($footer, Limits::EMBED_FOOTER);

        $budget = Limits::EMBEDS_TOTAL - Text::length($this->title) - Text::length($this->footer ?? '');
        $this->description = Text::truncate($description, min(Limits::EMBED_DESCRIPTION, $budget));
        $budget -= Text::length($this->description);

        $kept = [];
        foreach (\array_slice($fields, 0, Limits::EMBED_FIELDS) as $field) {
            $budget -= $field->length();
            if ($budget < 0) {
                break;
            }
            $kept[] = $field;
        }
        $this->fields = $kept;
    }

    /**
     * The characters this embed counts towards the limit Discord sets on all the embeds of a message.
     */
    public function length(): int
    {
        $length = Text::length($this->title) + Text::length($this->description) + Text::length($this->footer ?? '');
        foreach ($this->fields as $field) {
            $length += $field->length();
        }

        return $length;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $embed = [];
        if ('' !== $this->title) {
            $embed['title'] = $this->title;
        }
        if ('' !== $this->description) {
            $embed['description'] = $this->description;
        }
        if (null !== $this->color) {
            $embed['color'] = $this->color;
        }
        if ([] !== $this->fields) {
            $embed['fields'] = array_map(static fn (EmbedField $field): array => $field->toArray(), $this->fields);
        }
        if (null !== $this->timestamp) {
            $embed['timestamp'] = $this->timestamp->format(\DateTimeInterface::ATOM);
        }
        if (null !== $this->footer) {
            $embed['footer'] = ['text' => $this->footer];
        }

        return $embed;
    }
}
