<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Formatter;

use Aelith\MonologDiscord\Message\Embed;
use Aelith\MonologDiscord\Message\EmbedField;
use Aelith\MonologDiscord\Message\Limits;
use Aelith\MonologDiscord\Message\Text;
use Monolog\Formatter\NormalizerFormatter;
use Monolog\Level;
use Monolog\LogRecord;

/**
 * Turns a record into a Discord embed: level and channel as the title, colored by level, the
 * message as the description, an exception in context as its own fields, then one field per
 * context entry and per extra entry.
 */
final class DiscordEmbedFormatter extends NormalizerFormatter
{
    /** A scalar this short sits beside its neighbours instead of on its own line. */
    private const INLINE_MAX = 40;

    /**
     * @param string|null $footer        shown under every embed, such as "my-app · prod"
     * @param string|null $projectDir    cut from the start of file paths in exceptions, such as the project directory
     * @param int         $maxTraceLines stack frames shown for an exception
     */
    public function __construct(
        private readonly ?string $footer = null,
        private readonly ?string $projectDir = null,
        private readonly int $maxTraceLines = 15,
    ) {
        parent::__construct(\DateTimeInterface::ATOM);
    }

    public function format(LogRecord $record): Embed
    {
        $context = $record->context;
        $fields = [];

        $exception = $context['exception'] ?? null;
        if ($exception instanceof \Throwable) {
            unset($context['exception']);
            $fields = $this->exceptionFields($exception);
        }
        foreach ($context as $key => $value) {
            $fields[] = $this->field((string) $key, $value);
        }
        foreach ($record->extra as $key => $value) {
            $fields[] = $this->field((string) $key, $value);
        }
        if (\count($fields) > Limits::EMBED_FIELDS) {
            $hidden = \count($fields) - Limits::EMBED_FIELDS + 1;
            $fields = [...\array_slice($fields, 0, Limits::EMBED_FIELDS - 1), new EmbedField('…', \sprintf('%d more entries not shown', $hidden))];
        }

        return new Embed(
            title: \sprintf('%s %s · %s', self::emoji($record->level), $record->level->getName(), $record->channel),
            description: Text::escapeMarkdown($record->message),
            color: self::color($record->level),
            fields: $fields,
            timestamp: $record->datetime,
            footer: $this->footer,
        );
    }

    /**
     * @param array<LogRecord> $records
     *
     * @return list<Embed>
     */
    public function formatBatch(array $records): array
    {
        return array_values(array_map($this->format(...), $records));
    }

    public static function color(Level $level): int
    {
        return match ($level) {
            Level::Debug => 0x95A5A6,
            Level::Info => 0x3498DB,
            Level::Notice => 0x1ABC9C,
            Level::Warning => 0xF1C40F,
            Level::Error => 0xE67E22,
            Level::Critical => 0xE74C3C,
            Level::Alert => 0x992D22,
            Level::Emergency => 0x71368A,
        };
    }

    private static function emoji(Level $level): string
    {
        return match ($level) {
            Level::Debug => '⚪',
            Level::Info => '🔵',
            Level::Notice => '🟢',
            Level::Warning => '🟡',
            Level::Error => '🟠',
            Level::Critical => '🔴',
            Level::Alert => '🚨',
            Level::Emergency => '💥',
        };
    }

    private function field(string $name, mixed $value): EmbedField
    {
        $normalized = $this->normalize($value);
        if (null === $normalized || \is_scalar($normalized)) {
            $text = match (true) {
                null === $normalized => 'null',
                \is_bool($normalized) => $normalized ? 'true' : 'false',
                default => (string) $normalized,
            };

            return new EmbedField($name, Text::escapeMarkdown($text), Text::length($text) <= self::INLINE_MAX);
        }

        return new EmbedField($name, Text::codeBlock(self::json($normalized), Limits::FIELD_VALUE, 'json'));
    }

    /**
     * @return list<EmbedField>
     */
    private function exceptionFields(\Throwable $exception): array
    {
        $data = $this->normalizeException($exception);
        $fields = [new EmbedField(
            'Exception',
            \sprintf('**%s**: %s', Text::escapeMarkdown(self::string($data['class'] ?? $exception::class)), Text::escapeMarkdown(self::string($data['message'] ?? ''))),
        )];
        $fields[] = new EmbedField('File', Text::escapeMarkdown($this->relative(self::string($data['file'] ?? ''))));

        $trace = \is_array($data['trace'] ?? null) ? \array_slice($data['trace'], 0, $this->maxTraceLines) : [];
        if ([] !== $trace) {
            $fields[] = new EmbedField('Trace', Text::codeBlock(implode("\n", array_map(fn (mixed $frame): string => $this->relative(self::string($frame)), $trace)), Limits::FIELD_VALUE));
        }

        $previous = [];
        for ($e = $exception->getPrevious(); null !== $e && \count($previous) < 3; $e = $e->getPrevious()) {
            $previous[] = \sprintf('**%s**: %s', Text::escapeMarkdown($e::class), Text::escapeMarkdown($e->getMessage()));
        }
        if ([] !== $previous) {
            $fields[] = new EmbedField('Previous', implode("\n", $previous));
        }

        return $fields;
    }

    /**
     * The path without the base path it starts with. Done here rather than with
     * NormalizerFormatter::setBasePath(), which older Monolog 3 releases lack.
     */
    private function relative(string $path): string
    {
        if (null === $this->projectDir || '' === $this->projectDir) {
            return $path;
        }
        $base = rtrim($this->projectDir, '/\\').\DIRECTORY_SEPARATOR;

        return str_starts_with($path, $base) ? substr($path, \strlen($base)) : $path;
    }

    private static function json(mixed $value): string
    {
        $json = json_encode($value, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_PARTIAL_OUTPUT_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION);

        return false === $json ? '' : $json;
    }

    private static function string(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : self::json($value);
    }
}
