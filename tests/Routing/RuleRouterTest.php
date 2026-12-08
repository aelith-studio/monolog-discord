<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Tests\Routing;

use Aelith\MonologDiscord\Message\Mentions;
use Aelith\MonologDiscord\Routing\Destination;
use Aelith\MonologDiscord\Routing\Route;
use Aelith\MonologDiscord\Routing\RuleRouter;
use Aelith\MonologDiscord\Tests\Fixtures\Records;
use Aelith\MonologDiscord\Tests\Fixtures\SpyTransport;
use Aelith\MonologDiscord\Tests\Fixtures\TenantSlug;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RuleRouterTest extends TestCase
{
    /**
     * @param \Closure(Destination): Route $route
     */
    #[DataProvider('routes')]
    public function testARouteTakesOnlyTheRecordsMatchingAllItsConditions(\Closure $route, LogRecord $record, bool $expected): void
    {
        $destination = new Destination('alerts', new SpyTransport());
        $router = new RuleRouter([$route($destination)]);

        self::assertSame($expected ? [$destination] : [], $router->route($record));
    }

    /**
     * @return iterable<string, array{\Closure(Destination): Route, LogRecord, bool}>
     */
    public static function routes(): iterable
    {
        yield 'at its level' => [static fn (Destination $d): Route => new Route($d, level: 'error'), Records::make(Level::Error), true];
        yield 'above its level' => [static fn (Destination $d): Route => new Route($d, level: Level::Error), Records::make(Level::Alert), true];
        yield 'below its level' => [static fn (Destination $d): Route => new Route($d, level: 'error'), Records::make(Level::Warning), false];
        yield 'above its max level' => [static fn (Destination $d): Route => new Route($d, level: 'info', maxLevel: 'warning'), Records::make(Level::Error), false];
        yield 'in an included channel' => [static fn (Destination $d): Route => new Route($d, channels: ['billing']), Records::make(channel: 'billing'), true];
        yield 'outside the included channels' => [static fn (Destination $d): Route => new Route($d, channels: ['billing']), Records::make(channel: 'app'), false];
        yield 'in an excluded channel' => [static fn (Destination $d): Route => new Route($d, channels: ['!doctrine', '!event']), Records::make(channel: 'event'), false];
        yield 'outside the excluded channels' => [static fn (Destination $d): Route => new Route($d, channels: ['!doctrine']), Records::make(channel: 'app'), true];
        yield 'context value' => [static fn (Destination $d): Route => new Route($d, match: ['context.tenant' => 'acme']), Records::make(context: ['tenant' => 'acme']), true];
        yield 'other context value' => [static fn (Destination $d): Route => new Route($d, match: ['context.tenant' => 'acme']), Records::make(context: ['tenant' => 'beta']), false];
        yield 'one of the values' => [static fn (Destination $d): Route => new Route($d, match: ['extra.tenant' => ['acme', 'beta']]), Records::make(extra: ['tenant' => 'beta']), true];
        yield 'nested value' => [static fn (Destination $d): Route => new Route($d, match: ['context.site.slug' => 'acme']), Records::make(context: ['site' => ['slug' => 'acme']]), true];
        yield 'number as string' => [static fn (Destination $d): Route => new Route($d, match: ['extra.tenant_id' => '42']), Records::make(extra: ['tenant_id' => 42]), true];
        yield 'enum value' => [static fn (Destination $d): Route => new Route($d, match: ['extra.tenant' => 'acme']), Records::make(extra: ['tenant' => TenantSlug::Acme]), true];
        yield 'missing value' => [static fn (Destination $d): Route => new Route($d, match: ['extra.tenant' => 'acme']), Records::make(), false];
        yield 'null for missing' => [static fn (Destination $d): Route => new Route($d, match: ['extra.tenant' => null]), Records::make(), true];
        yield 'array never matches' => [static fn (Destination $d): Route => new Route($d, match: ['context.tenant' => 'acme']), Records::make(context: ['tenant' => ['acme']]), false];
        yield 'all conditions' => [
            static fn (Destination $d): Route => new Route($d, 'error', channels: ['app'], match: ['extra.project' => 'shop', 'extra.tenant' => 'acme']),
            Records::make(Level::Error, extra: ['project' => 'shop', 'tenant' => 'acme']),
            true,
        ];
        yield 'all but one condition' => [
            static fn (Destination $d): Route => new Route($d, 'error', channels: ['app'], match: ['extra.project' => 'shop', 'extra.tenant' => 'acme']),
            Records::make(Level::Error, extra: ['project' => 'shop', 'tenant' => 'beta']),
            false,
        ];
    }

    public function testARecordGoesToEveryMatchingRouteUntilAFinalOne(): void
    {
        $critical = new Destination('critical', new SpyTransport());
        $acme = new Destination('acme', new SpyTransport());
        $all = new Destination('all', new SpyTransport());
        $router = new RuleRouter([
            new Route($critical, Level::Critical, final: true),
            new Route($acme, match: ['extra.tenant' => 'acme']),
            new Route($all, Level::Error),
        ]);

        self::assertSame([$critical], $router->route(Records::make(Level::Critical, extra: ['tenant' => 'acme'])));
        self::assertSame([$acme, $all], $router->route(Records::make(Level::Error, extra: ['tenant' => 'acme'])));
        self::assertSame([$acme], $router->route(Records::make(Level::Info, extra: ['tenant' => 'acme'])));
        self::assertSame([], $router->route(Records::make(Level::Info)));
    }

    public function testTwoRoutesToTheSameChannelSendOnceWithTheFirstMentions(): void
    {
        $transport = new SpyTransport();
        $paging = new Destination('ops', $transport, new Mentions(['111']));
        $router = new RuleRouter([
            new Route($paging, Level::Critical),
            new Route(new Destination('ops', $transport), Level::Error),
        ]);

        self::assertSame([$paging], $router->route(Records::make(Level::Critical)));
    }

    public function testAMatchPathMustStartWithContextOrExtra(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Route(new Destination('x', new SpyTransport()), match: ['tenant' => 'acme']);
    }

    public function testAMatchValueMustHaveAStringForm(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Route(new Destination('x', new SpyTransport()), match: ['context.tags' => [['a']]]); // @phpstan-ignore argument.type (the invalid value under test)
    }

    public function testChannelsAreAllIncludedOrAllExcluded(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Route(new Destination('x', new SpyTransport()), channels: ['app', '!event']);
    }

    public function testTheMaxLevelCannotBeBelowTheLevel(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Route(new Destination('x', new SpyTransport()), Level::Error, Level::Info);
    }
}
