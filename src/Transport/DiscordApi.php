<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Transport;

use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Posts JSON to Discord, waits out a short rate limit once, and turns every failure into a
 * DiscordTransportException free of secrets.
 *
 * Its default HTTP client has no logger on purpose: a client that logs its requests to a
 * logger that posts to Discord would loop.
 *
 * @internal
 */
final class DiscordApi
{
    private readonly HttpClientInterface $httpClient;

    public function __construct(
        ?HttpClientInterface $httpClient = null,
        private readonly float $timeout = 5.0,
        private readonly float $maxRetryDelay = 2.0,
    ) {
        $this->httpClient = $httpClient ?? HttpClient::create();
    }

    /**
     * @param array<string, mixed>  $payload
     * @param array<string, string> $headers
     * @param list<string>          $secrets text to blank out of error messages
     */
    public function post(string $url, array $payload, string $target, array $headers = [], array $secrets = []): void
    {
        $secrets[] = $url;

        for ($attempt = 1;; ++$attempt) {
            try {
                $response = $this->httpClient->request('POST', $url, [
                    'json' => $payload,
                    'headers' => $headers,
                    'timeout' => $this->timeout,
                    'max_duration' => 2 * $this->timeout,
                ]);
                $status = $response->getStatusCode();
                if ($status < 300) {
                    return;
                }
                if (429 === $status && 1 === $attempt && ($delay = $this->retryAfter($response)) <= $this->maxRetryDelay) {
                    usleep((int) ($delay * 1_000_000));
                    continue;
                }
                $body = $response->getContent(false);
            } catch (ExceptionInterface $e) {
                throw new DiscordTransportException(\sprintf('Could not reach Discord %s: %s', $target, self::redact($e->getMessage(), $secrets)));
            }

            throw new DiscordTransportException(\sprintf('Discord %s answered HTTP %d: %s', $target, $status, self::redact(mb_strimwidth($body, 0, 500, '…'), $secrets)));
        }
    }

    /**
     * Seconds Discord asks to wait, from the JSON body or else the Retry-After header.
     */
    private function retryAfter(ResponseInterface $response): float
    {
        try {
            $body = json_decode($response->getContent(false), true);
            if (\is_array($body) && is_numeric($body['retry_after'] ?? null)) {
                return (float) $body['retry_after'];
            }
            $header = $response->getHeaders(false)['retry-after'][0] ?? null;
        } catch (ExceptionInterface) {
            return \INF;
        }

        return is_numeric($header) ? (float) $header : \INF;
    }

    /**
     * @param list<string> $secrets
     */
    private static function redact(string $text, array $secrets): string
    {
        $secrets = array_filter($secrets, static fn (string $secret): bool => '' !== $secret);

        return str_replace($secrets, '[redacted]', $text);
    }
}
