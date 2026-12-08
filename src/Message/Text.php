<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Message;

/**
 * Length and truncation as Discord counts them, on text that is always valid UTF-8.
 *
 * @internal
 */
final class Text
{
    public static function clean(string $text): string
    {
        return mb_scrub($text, 'UTF-8');
    }

    public static function length(string $text): int
    {
        return mb_strlen($text, 'UTF-8');
    }

    /**
     * Cuts the text to at most $max characters, ending with an ellipsis when it was cut.
     */
    public static function truncate(string $text, int $max): string
    {
        $text = self::clean($text);
        if ($max <= 0) {
            return '';
        }
        if (self::length($text) <= $max) {
            return $text;
        }

        return mb_substr($text, 0, $max - 1, 'UTF-8').'…';
    }

    /**
     * Escapes the Markdown Discord renders, so logged text cannot bold, hide or mask links.
     */
    public static function escapeMarkdown(string $text): string
    {
        return addcslashes(self::clean($text), '\\*_~`|>[]#');
    }

    /**
     * A fenced code block of at most $max characters, whose content cannot close the fence early.
     */
    public static function codeBlock(string $content, int $max, string $language = ''): string
    {
        $open = '```'.$language."\n";
        $close = "\n```";
        $content = str_replace('```', "`\u{200B}``", self::clean($content));

        return $open.self::truncate($content, $max - self::length($open) - self::length($close)).$close;
    }
}
