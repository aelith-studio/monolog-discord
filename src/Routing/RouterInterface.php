<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Routing;

use Monolog\LogRecord;

/**
 * Decides which Discord channels a record goes to. Implement it to route from data the
 * configuration cannot hold, such as a webhook stored per tenant.
 */
interface RouterInterface
{
    /**
     * @return list<Destination> none to drop the record
     */
    public function route(LogRecord $record): array;
}
