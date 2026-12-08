<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Handler;

use Aelith\MonologDiscord\Formatter\DiscordEmbedFormatter;
use Aelith\MonologDiscord\Message\DiscordMessage;
use Aelith\MonologDiscord\Message\Embed;
use Aelith\MonologDiscord\Routing\Destination;
use Aelith\MonologDiscord\Routing\RouterInterface;
use Monolog\Formatter\FormatterInterface;
use Monolog\Handler\AbstractHandler;
use Monolog\Handler\FormattableHandlerInterface;
use Monolog\Handler\FormattableHandlerTrait;
use Monolog\Handler\ProcessableHandlerInterface;
use Monolog\Handler\ProcessableHandlerTrait;
use Monolog\Level;
use Monolog\LogRecord;

/**
 * Posts records to the Discord channels its router picks.
 *
 * A batch (from a BufferHandler, for instance) is grouped per channel and sent in as few
 * messages as Discord allows, up to 10 records each. A failure to post does not reach the
 * code that logged: it is written to PHP's error log, unless $throwOnError is set.
 */
final class DiscordHandler extends AbstractHandler implements ProcessableHandlerInterface, FormattableHandlerInterface
{
    use FormattableHandlerTrait;
    use ProcessableHandlerTrait;

    public function __construct(
        private readonly RouterInterface $router,
        int|string|Level $level = Level::Debug,
        bool $bubble = true,
        private readonly bool $throwOnError = false,
    ) {
        parent::__construct($level, $bubble);
    }

    public function handle(LogRecord $record): bool
    {
        if (!$this->isHandling($record)) {
            return false;
        }
        $this->handleBatch([$record]);

        return false === $this->bubble;
    }

    public function handleBatch(array $records): void
    {
        /** @var array<string, array{Destination, list<Embed>}> $groups */
        $groups = [];
        foreach ($records as $record) {
            if (!$this->isHandling($record)) {
                continue;
            }
            if ([] !== $this->processors) {
                $record = $this->processRecord($record);
            }
            // Routed before formatting: a record no route wants costs nothing more.
            $destinations = $this->router->route($record);
            if ([] === $destinations) {
                continue;
            }
            $embed = $this->getFormatter()->format($record);
            if (!$embed instanceof Embed) {
                throw new \UnexpectedValueException(\sprintf('The formatter of %s must return a %s, %s returned.', self::class, Embed::class, get_debug_type($embed)));
            }
            foreach ($destinations as $destination) {
                $groups[$destination->key()] ??= [$destination, []];
                $groups[$destination->key()][1][] = $embed;
            }
        }

        foreach ($groups as [$destination, $embeds]) {
            foreach (DiscordMessage::split($embeds, $destination->mentions) as $message) {
                $this->send($destination, $message);
            }
        }
    }

    public function reset(): void
    {
        parent::reset();
        $this->resetProcessors();
    }

    protected function getDefaultFormatter(): FormatterInterface
    {
        return new DiscordEmbedFormatter();
    }

    private function send(Destination $destination, DiscordMessage $message): void
    {
        try {
            $destination->transport->send($message);
        } catch (\Throwable $e) {
            if ($this->throwOnError) {
                throw $e;
            }
            error_log(\sprintf('[monolog-discord] %d log record(s) for "%s" were not sent: %s', \count($message->embeds), $destination->name, $e->getMessage()));
        }
    }
}
