<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Routing;

use Monolog\Level;
use Monolog\LogRecord;

/**
 * Sends the records that pass all its conditions to one destination.
 */
final class Route
{
    public readonly Level $level;
    public readonly ?Level $maxLevel;
    /** @var list<string> */
    private readonly array $channels;
    private readonly bool $excludeChannels;
    /** @var array<string, list<string|null>> */
    private readonly array $match;

    /**
     * @param list<string>                                                         $channels Monolog channels: only these, or all but
     *                                                                                       these when each starts with "!"; all if empty
     * @param array<string, scalar|\Stringable|list<scalar|\Stringable|null>|null> $match    path => value, or values one of
     *                                                                                       which must match. A path starts with "context."
     *                                                                                       or "extra." and goes down nested arrays with
     *                                                                                       dots: "extra.tenant", "context.order.id". A null
     *                                                                                       value matches a missing or null entry.
     * @param bool                                                                 $final    no later route is tried once this one matches
     */
    public function __construct(
        public readonly Destination $destination,
        int|string|Level $level = Level::Debug,
        int|string|Level|null $maxLevel = null,
        array $channels = [],
        array $match = [],
        public readonly bool $final = false,
    ) {
        $this->level = Levels::parse($level);
        $this->maxLevel = null === $maxLevel ? null : Levels::parse($maxLevel);
        if (null !== $this->maxLevel && $this->maxLevel->isLowerThan($this->level)) {
            throw new \InvalidArgumentException(\sprintf('The route to "%s" has a max level (%s) below its level (%s).', $destination->name, $this->maxLevel->getName(), $this->level->getName()));
        }

        $excluded = array_filter($channels, static fn (string $channel): bool => str_starts_with($channel, '!'));
        if ([] !== $excluded && \count($excluded) !== \count($channels)) {
            throw new \InvalidArgumentException(\sprintf('The route to "%s" mixes included and excluded ("!") channels: list one kind only.', $destination->name));
        }
        $this->excludeChannels = [] !== $excluded;
        $this->channels = array_map(static fn (string $channel): string => ltrim($channel, '!'), $channels);

        $normalized = [];
        foreach ($match as $path => $expected) {
            if (1 !== preg_match('/^(context|extra)\.[^.]+(\.[^.]+)*$/', $path)) {
                throw new \InvalidArgumentException(\sprintf('The route to "%s" matches on "%s": a path starts with "context." or "extra.", as in "extra.tenant".', $destination->name, $path));
            }
            foreach (\is_array($expected) ? $expected : [$expected] as $value) {
                $string = self::stringify($value);
                if (false === $string) {
                    throw new \InvalidArgumentException(\sprintf('The route to "%s" matches "%s" on a %s: give a scalar, null, an enum or a list of those.', $destination->name, $path, get_debug_type($value)));
                }
                $normalized[$path][] = $string;
            }
        }
        $this->match = $normalized;
    }

    public function matches(LogRecord $record): bool
    {
        if ($record->level->isLowerThan($this->level) || (null !== $this->maxLevel && $record->level->isHigherThan($this->maxLevel))) {
            return false;
        }
        if ([] !== $this->channels && \in_array($record->channel, $this->channels, true) === $this->excludeChannels) {
            return false;
        }
        foreach ($this->match as $path => $expected) {
            if (!\in_array(self::stringify(self::valueAt($record, $path)), $expected, true)) {
                return false;
            }
        }

        return true;
    }

    private static function valueAt(LogRecord $record, string $path): mixed
    {
        $segments = explode('.', $path);
        $value = 'context' === array_shift($segments) ? $record->context : $record->extra;
        foreach ($segments as $segment) {
            if (!\is_array($value) || !\array_key_exists($segment, $value)) {
                return null;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    /**
     * Compares as strings, so 42 matches "42" and an enum matches its value. Anything that has
     * no string form (an array, a plain object) never matches.
     */
    private static function stringify(mixed $value): string|false|null
    {
        return match (true) {
            null === $value => null,
            \is_bool($value) => $value ? '1' : '0',
            \is_scalar($value), $value instanceof \Stringable => (string) $value,
            $value instanceof \BackedEnum => (string) $value->value,
            $value instanceof \UnitEnum => $value->name,
            default => false,
        };
    }
}
