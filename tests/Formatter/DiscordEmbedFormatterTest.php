<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Tests\Formatter;

use Aelith\MonologDiscord\Formatter\DiscordEmbedFormatter;
use Aelith\MonologDiscord\Message\EmbedField;
use Aelith\MonologDiscord\Tests\Fixtures\Records;
use Monolog\Level;
use PHPUnit\Framework\TestCase;

final class DiscordEmbedFormatterTest extends TestCase
{
    public function testItShowsLevelChannelMessageAndTime(): void
    {
        $embed = (new DiscordEmbedFormatter('my-app · prod'))->format(Records::make(Level::Critical, 'Payment failed', 'billing'));

        self::assertSame('🔴 CRITICAL · billing', $embed->title);
        self::assertSame('Payment failed', $embed->description);
        self::assertSame(0xE74C3C, $embed->color);
        self::assertSame('my-app · prod', $embed->footer);
        self::assertSame('2026-12-08T10:00:00+00:00', $embed->toArray()['timestamp']);
    }

    public function testItGivesEachContextAndExtraEntryAField(): void
    {
        $embed = (new DiscordEmbedFormatter())->format(Records::make(
            context: ['tenant' => 'acme', 'order' => ['id' => 42, 'total' => 9.5], 'paid' => false, 'note' => null],
            extra: ['request_id' => 'abc'],
        ));

        self::assertSame(
            [
                ['name' => 'tenant', 'value' => 'acme', 'inline' => true],
                ['name' => 'order', 'value' => "```json\n{\n    \"id\": 42,\n    \"total\": 9.5\n}\n```", 'inline' => false],
                ['name' => 'paid', 'value' => 'false', 'inline' => true],
                ['name' => 'note', 'value' => 'null', 'inline' => true],
                ['name' => 'request_id', 'value' => 'abc', 'inline' => true],
            ],
            array_map(static fn (EmbedField $field): array => $field->toArray(), $embed->fields),
        );
    }

    public function testItShowsAnExceptionWithItsTraceAndCauses(): void
    {
        $exception = new \RuntimeException('Gateway down', 0, new \LogicException('Socket closed'));

        $embed = (new DiscordEmbedFormatter(projectDir: \dirname(__DIR__, 2)))->format(Records::make(context: ['exception' => $exception, 'tenant' => 'acme']));

        $fields = array_column(array_map(static fn (EmbedField $field): array => $field->toArray(), $embed->fields), 'value', 'name');
        self::assertSame('**RuntimeException**: Gateway down', $fields['Exception']);
        self::assertSame('tests/Formatter/DiscordEmbedFormatterTest.php:'.$exception->getLine(), $fields['File']);
        self::assertStringStartsWith("```\n", $fields['Trace']);
        self::assertSame('**LogicException**: Socket closed', $fields['Previous']);
        self::assertSame('acme', $fields['tenant']);
    }

    public function testLoggedMarkdownIsShownAsTypedNotRendered(): void
    {
        $embed = (new DiscordEmbedFormatter())->format(Records::make(message: 'Login from [bank](https://evil.example) **now**', context: ['email' => '_x_']));

        self::assertSame('Login from \[bank\](https://evil.example) \*\*now\*\*', $embed->description);
        self::assertSame('\_x\_', $embed->fields[0]->value);
    }

    public function testItSummarizesEntriesBeyondDiscordsFieldLimit(): void
    {
        $context = [];
        for ($i = 1; $i <= 30; ++$i) {
            $context['key'.$i] = $i;
        }

        $embed = (new DiscordEmbedFormatter())->format(Records::make(context: $context));

        self::assertCount(25, $embed->fields);
        self::assertSame('6 more entries not shown', $embed->fields[24]->value);
    }
}
