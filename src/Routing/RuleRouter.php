<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Routing;

use Monolog\LogRecord;

/**
 * Sends a record to the destination of every route it matches, in route order, until a final
 * route matches. A record matching two routes to the same channel goes there once, with the
 * mentions of the first.
 */
final class RuleRouter implements RouterInterface
{
    /** @var list<Route> */
    private readonly array $routes;

    /**
     * @param iterable<Route> $routes
     */
    public function __construct(iterable $routes)
    {
        $this->routes = \is_array($routes) ? array_values($routes) : iterator_to_array($routes, false);
    }

    public function route(LogRecord $record): array
    {
        $destinations = [];
        foreach ($this->routes as $route) {
            if (!$route->matches($record)) {
                continue;
            }
            $destinations[spl_object_id($route->destination->transport)] ??= $route->destination;
            if ($route->final) {
                break;
            }
        }

        return array_values($destinations);
    }
}
