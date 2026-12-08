<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Routing;

use Monolog\Level;

/**
 * @internal
 */
final class Levels
{
    /**
     * A Monolog level from its name in any case ("error", "ERROR") or its value (400).
     *
     * @throws \InvalidArgumentException when it names no level
     */
    public static function parse(int|string|Level $level): Level
    {
        if ($level instanceof Level) {
            return $level;
        }
        if (is_numeric($level)) {
            return Level::tryFrom((int) $level) ?? throw self::unknown($level);
        }
        foreach (Level::cases() as $case) {
            if (0 === strcasecmp($case->name, $level)) {
                return $case;
            }
        }

        throw self::unknown($level);
    }

    private static function unknown(int|string $level): \InvalidArgumentException
    {
        return new \InvalidArgumentException(\sprintf('"%s" is not a Monolog level: use debug, info, notice, warning, error, critical, alert or emergency.', $level));
    }
}
