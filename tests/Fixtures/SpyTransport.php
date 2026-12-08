<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Tests\Fixtures;

use Aelith\MonologDiscord\Message\DiscordMessage;
use Aelith\MonologDiscord\Transport\DiscordTransportException;
use Aelith\MonologDiscord\Transport\DiscordTransportInterface;

final class SpyTransport implements DiscordTransportInterface
{
    /** @var list<DiscordMessage> */
    public array $sent = [];

    public function __construct(private readonly ?string $failWith = null)
    {
    }

    public function send(DiscordMessage $message): void
    {
        if (null !== $this->failWith) {
            throw new DiscordTransportException($this->failWith);
        }
        $this->sent[] = $message;
    }

    /**
     * @return list<string> the description of every embed sent, in order
     */
    public function descriptions(): array
    {
        $descriptions = [];
        foreach ($this->sent as $message) {
            foreach ($message->embeds as $embed) {
                $descriptions[] = $embed->description;
            }
        }

        return $descriptions;
    }
}
