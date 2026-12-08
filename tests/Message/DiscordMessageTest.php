<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Tests\Message;

use Aelith\MonologDiscord\Message\DiscordMessage;
use Aelith\MonologDiscord\Message\Embed;
use Aelith\MonologDiscord\Message\Mentions;
use PHPUnit\Framework\TestCase;

final class DiscordMessageTest extends TestCase
{
    public function testItNeverLetsTextPingAnyoneButTheGivenMentions(): void
    {
        $message = new DiscordMessage([new Embed('@everyone look')], new Mentions(['111'], [222]), '@here');

        self::assertSame([
            'allowed_mentions' => ['parse' => [], 'roles' => ['111'], 'users' => ['222']],
            'content' => '<@&111> <@222> @here',
            'embeds' => [['title' => '@everyone look']],
        ], $message->toArray());
    }

    public function testItRejectsAMentionThatIsNotAnId(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Mentions(['@everyone']);
    }

    public function testItRejectsAnEmptyMessage(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new DiscordMessage();
    }

    public function testSplitKeepsAtMostTenEmbedsPerMessageAndPingsOnlyOnce(): void
    {
        $embeds = array_map(static fn (int $i): Embed => new Embed('Record '.$i), range(1, 23));

        $messages = DiscordMessage::split($embeds, new Mentions(['111']));

        self::assertSame([10, 10, 3], array_map(static fn (DiscordMessage $m): int => \count($m->embeds), $messages));
        self::assertSame(['<@&111>', '', ''], array_map(static fn (DiscordMessage $m): string => $m->content, $messages));
        self::assertSame('Record 11', $messages[1]->embeds[0]->title);
    }

    public function testSplitStartsANewMessageBeforeGoingOverTheTotalLength(): void
    {
        $embeds = array_map(static fn (): Embed => new Embed('T', str_repeat('d', 2500)), range(1, 3));

        $messages = DiscordMessage::split($embeds);

        self::assertSame([2, 1], array_map(static fn (DiscordMessage $m): int => \count($m->embeds), $messages));
    }
}
