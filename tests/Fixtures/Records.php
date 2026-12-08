<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Tests\Fixtures;

use Monolog\Level;
use Monolog\LogRecord;

final class Records
{
    /**
     * @param array<mixed> $context
     * @param array<mixed> $extra
     */
    public static function make(Level $level = Level::Error, string $message = 'Something broke', string $channel = 'app', array $context = [], array $extra = []): LogRecord
    {
        return new LogRecord(new \DateTimeImmutable('2026-12-08 10:00:00+00:00'), $channel, $level, $message, $context, $extra);
    }
}
