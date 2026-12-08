<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Message;

final class EmbedField
{
    /** Discord rejects an empty name or value: a zero-width space stands in for it. */
    private const BLANK = "\u{200B}";

    public readonly string $name;
    public readonly string $value;

    public function __construct(string $name, string $value, public readonly bool $inline = false)
    {
        $this->name = Text::truncate('' === $name ? self::BLANK : $name, Limits::FIELD_NAME);
        $this->value = Text::truncate('' === $value ? self::BLANK : $value, Limits::FIELD_VALUE);
    }

    public function length(): int
    {
        return Text::length($this->name) + Text::length($this->value);
    }

    /**
     * @return array{name: string, value: string, inline: bool}
     */
    public function toArray(): array
    {
        return ['name' => $this->name, 'value' => $this->value, 'inline' => $this->inline];
    }
}
