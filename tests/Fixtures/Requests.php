<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Tests\Fixtures;

use PHPUnit\Framework\Assert;
use Symfony\Component\HttpClient\Response\MockResponse;

final class Requests
{
    /**
     * @return array<string, mixed> the JSON body of the request the response answered
     */
    public static function body(MockResponse $response): array
    {
        $body = $response->getRequestOptions()['body'] ?? null;
        Assert::assertIsString($body);

        return self::decode($body);
    }

    /**
     * @return list<string> the request headers, as "Name: value"
     */
    public static function headers(MockResponse $response): array
    {
        $headers = $response->getRequestOptions()['headers'] ?? null;
        Assert::assertIsArray($headers);

        return array_values(array_map(static fn (mixed $header): string => \is_string($header) ? $header : '', $headers));
    }

    /**
     * @return array<string, mixed>
     */
    public static function decode(string $json): array
    {
        $decoded = json_decode($json, true);
        Assert::assertIsArray($decoded);
        $typed = [];
        foreach ($decoded as $key => $value) {
            $typed[(string) $key] = $value;
        }

        return $typed;
    }
}
