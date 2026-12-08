<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Tests\Message;

use Aelith\MonologDiscord\Message\Embed;
use Aelith\MonologDiscord\Message\EmbedField;
use Aelith\MonologDiscord\Message\Limits;
use PHPUnit\Framework\TestCase;

final class EmbedTest extends TestCase
{
    public function testItSerializesOnlyTheSetParts(): void
    {
        $embed = new Embed('Title', 'Body', 0xFF0000, [new EmbedField('tenant', 'acme', true)], new \DateTimeImmutable('2026-12-08 10:00:00+00:00'), 'my-app · prod');

        self::assertSame([
            'title' => 'Title',
            'description' => 'Body',
            'color' => 0xFF0000,
            'fields' => [['name' => 'tenant', 'value' => 'acme', 'inline' => true]],
            'timestamp' => '2026-12-08T10:00:00+00:00',
            'footer' => ['text' => 'my-app · prod'],
        ], $embed->toArray());
        self::assertSame(['title' => 'Only'], (new Embed('Only'))->toArray());
    }

    public function testItCutsEachPartToDiscordsLimit(): void
    {
        $embed = new Embed(str_repeat('t', 300), str_repeat('d', 5000), footer: str_repeat('f', 3000));

        self::assertSame(Limits::EMBED_TITLE, mb_strlen($embed->title));
        self::assertStringEndsWith('…', $embed->title);
        self::assertSame(Limits::EMBED_FOOTER, mb_strlen((string) $embed->footer));
        self::assertLessThanOrEqual(Limits::EMBEDS_TOTAL, $embed->length());
    }

    public function testItDropsTheLastFieldsRatherThanGoOverTheTotalLimit(): void
    {
        $fields = [];
        for ($i = 0; $i < 30; ++$i) {
            $fields[] = new EmbedField('field '.$i, str_repeat('v', 1000));
        }

        $embed = new Embed('Title', str_repeat('d', 1000), fields: $fields);

        self::assertLessThanOrEqual(Limits::EMBEDS_TOTAL, $embed->length());
        self::assertCount(4, $embed->fields);
        self::assertSame('field 0', $embed->fields[0]->name);
    }

    public function testAFieldIsNeverBlankAndNeverTooLong(): void
    {
        $field = new EmbedField('', str_repeat('é', 2000));

        self::assertSame("\u{200B}", $field->name);
        self::assertSame(Limits::FIELD_VALUE, mb_strlen($field->value));
    }

    public function testInvalidUtf8IsRepairedSoThePayloadStaysJson(): void
    {
        $embed = new Embed("bad \xC3\x28 byte", "and \xFF here");

        self::assertNotFalse(json_encode($embed->toArray()));
    }
}
