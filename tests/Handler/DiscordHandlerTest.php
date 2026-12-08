<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Tests\Handler;

use Aelith\MonologDiscord\Handler\DiscordHandler;
use Aelith\MonologDiscord\Message\Mentions;
use Aelith\MonologDiscord\Routing\Destination;
use Aelith\MonologDiscord\Routing\Route;
use Aelith\MonologDiscord\Routing\RuleRouter;
use Aelith\MonologDiscord\Tests\Fixtures\Records;
use Aelith\MonologDiscord\Tests\Fixtures\SpyTransport;
use Aelith\MonologDiscord\Transport\DiscordTransportException;
use Monolog\Handler\BufferHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use Monolog\Processor\PsrLogMessageProcessor;
use PHPUnit\Framework\TestCase;

final class DiscordHandlerTest extends TestCase
{
    private SpyTransport $alerts;
    private SpyTransport $acme;
    private DiscordHandler $handler;

    protected function setUp(): void
    {
        $this->alerts = new SpyTransport();
        $this->acme = new SpyTransport();
        $this->handler = new DiscordHandler(new RuleRouter([
            new Route(new Destination('alerts', $this->alerts, new Mentions(['111'])), Level::Critical),
            new Route(new Destination('acme', $this->acme), Level::Warning, match: ['extra.tenant' => 'acme']),
        ]));
    }

    public function testALoggedRecordReachesTheChannelsOfItsRoutes(): void
    {
        $logger = new Logger('app', [$this->handler]);
        $logger->pushProcessor(static fn (LogRecord $record): LogRecord => $record->with(extra: ['tenant' => 'acme']));

        $logger->critical('Database unreachable', ['host' => 'db1']);
        $logger->warning('Slow page');
        $logger->info('Page shown');

        self::assertSame(['Database unreachable'], $this->alerts->descriptions());
        self::assertSame('<@&111>', $this->alerts->sent[0]->content);
        self::assertSame(['Database unreachable', 'Slow page'], $this->acme->descriptions());
    }

    public function testABufferedRequestIsSentInAsFewMessagesAsPossible(): void
    {
        $logger = new Logger('app', [new BufferHandler($this->handler)]);
        for ($i = 1; $i <= 12; ++$i) {
            $logger->critical('Failure '.$i);
        }

        self::assertSame([], $this->alerts->descriptions());
        $logger->close();

        self::assertCount(2, $this->alerts->sent);
        self::assertCount(10, $this->alerts->sent[0]->embeds);
        self::assertSame('<@&111>', $this->alerts->sent[0]->content);
        self::assertSame('', $this->alerts->sent[1]->content);
        self::assertSame('Failure 11', $this->alerts->sent[1]->embeds[0]->description);
    }

    public function testRecordsBelowTheHandlerLevelAreIgnored(): void
    {
        $handler = new DiscordHandler(new RuleRouter([new Route(new Destination('acme', $this->acme))]), Level::Error);

        self::assertFalse($handler->isHandling(Records::make(Level::Warning)));
        $handler->handleBatch([Records::make(Level::Warning), Records::make(Level::Error, 'Kept')]);

        self::assertSame(['Kept'], $this->acme->descriptions());
    }

    public function testProcessorsRunBeforeRouting(): void
    {
        $this->handler->pushProcessor(static fn (LogRecord $record): LogRecord => $record->with(extra: ['tenant' => 'acme']));
        $this->handler->pushProcessor(new PsrLogMessageProcessor());

        $this->handler->handle(Records::make(Level::Warning, 'Order {id} failed', context: ['id' => 7]));

        self::assertSame(['Order 7 failed'], $this->acme->descriptions());
    }

    public function testAFailureToPostDoesNotReachTheCodeThatLogged(): void
    {
        $log = tempnam(sys_get_temp_dir(), 'discord');
        self::assertIsString($log);
        $previous = ini_set('error_log', $log);
        try {
            $handler = new DiscordHandler(new RuleRouter([new Route(new Destination('alerts', new SpyTransport('Discord answered HTTP 500')))]));

            $handler->handle(Records::make());

            self::assertStringContainsString('[monolog-discord] 1 log record(s) for "alerts" were not sent: Discord answered HTTP 500', (string) file_get_contents($log));
        } finally {
            ini_set('error_log', (string) $previous);
            unlink($log);
        }
    }

    public function testAFailureCanBeThrownInstead(): void
    {
        $handler = new DiscordHandler(new RuleRouter([new Route(new Destination('alerts', new SpyTransport('down')))]), throwOnError: true);

        $this->expectException(DiscordTransportException::class);

        $handler->handle(Records::make());
    }

    public function testItBubblesUnlessToldNotTo(): void
    {
        $router = new RuleRouter([]);

        self::assertFalse((new DiscordHandler($router))->handle(Records::make()));
        self::assertTrue((new DiscordHandler($router, bubble: false))->handle(Records::make()));
    }
}
