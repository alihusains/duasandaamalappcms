<?php

namespace App\Services;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * HTTP client for the public majmuo.com webservices API.
 */
class MajmuoApi
{
    public const BASE_URL = 'https://majmuo.com/webservices/';

    public const AUDIO_BASE_URL = 'https://majmuo.com/data/audio/';

    public const HEADERS = [
        'accept' => 'application/json',
        'accept-language' => 'en-US,en;q=0.9',
        'referer' => 'https://majmuo.com/',
        'user-agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36',
    ];

    /**
     * Authoritative list of Majmuo duas.
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetchDuas(): array
    {
        $response = $this->getJson(self::BASE_URL.'duas.php');
        if (! is_array($response)) {
            throw new \RuntimeException('duas.php returned an unexpected response shape.');
        }

        return array_values($response);
    }

    /**
     * Content lines for one dua.
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetchDuaLines(int $duaId): array
    {
        $response = Http::withHeaders(self::HEADERS)
            ->timeout(45)
            ->retry(4, 1500)
            ->get(self::BASE_URL.'dua.php?id='.$duaId)
            ->throw();

        $lines = $this->linesFromResponse($response);
        if ($lines === null) {
            throw new \RuntimeException('dua.php returned an unexpected response shape for dua '.$duaId.'.');
        }

        return $lines;
    }

    /**
     * Fetch content lines for several duas with a small concurrent pool.
     * Failed duas are returned as null so the sync can continue and report them.
     *
     * @param  array<int, int>  $duaIds
     * @return array<int, array<int, array<string, mixed>>|null>
     */
    public function fetchDuaLinesBatch(array $duaIds, int $concurrency = 4): array
    {
        $duaIds = array_values(array_unique(array_map('intval', $duaIds)));
        $result = [];

        foreach (array_chunk($duaIds, 100) as $chunk) {
            $responses = Http::pool(function (Pool $pool) use ($chunk) {
                foreach ($chunk as $id) {
                    $pool->as((string) $id)
                        ->withHeaders(self::HEADERS)
                        ->timeout(45)
                        ->retry(4, 1500, null, false)
                        ->get(self::BASE_URL.'dua.php?id='.$id);
                }
            }, $concurrency);

            foreach ($chunk as $id) {
                $key = (string) $id;
                $response = $responses[$key] ?? null;
                $lines = null;

                if ($response instanceof Response && $response->successful()) {
                    $lines = $this->linesFromResponse($response);
                }

                $result[$id] = $lines;
            }
        }

        return $result;
    }

    /**
     * Events for one Hijri month.
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetchEventsForMonth(int $month): array
    {
        $response = $this->getJson(self::BASE_URL.'events.php?day=0&month='.$month);
        if (! is_array($response)) {
            throw new \RuntimeException('events.php returned an unexpected response shape for month '.$month.'.');
        }

        return array_values($response);
    }

    /**
     * Category tree from majmuo.com.
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetchCategories(): array
    {
        $response = $this->getJson(self::BASE_URL.'categories.php');
        if (! is_array($response)) {
            throw new \RuntimeException('categories.php returned an unexpected response shape.');
        }

        return array_values($response);
    }

    /**
     * Extract the lines payload from a HTTP response.
     *
     * @return array<int, array<string, mixed>>|null
     */
    private function linesFromResponse(Response $response): ?array
    {
        return $this->linesFromJson($response->json());
    }

    /**
     * Extract the lines payload from a decoded JSON payload.
     *
     * A "No Records Found." response means the dua has no content lines.
     *
     * @return array<int, array<string, mixed>>|null
     */
    private function linesFromJson(mixed $json): ?array
    {
        if (! is_array($json) || ! array_key_exists('response', $json)) {
            return null;
        }

        $payload = $json['response'];
        if (is_array($payload)) {
            return array_values($payload);
        }

        if (is_string($payload) && $payload === 'No Records Found.') {
            return [];
        }

        return null;
    }

    /**
     * @return array<int, mixed>|null
     */
    private function getJson(string $url): ?array
    {
        $response = Http::withHeaders(self::HEADERS)
            ->timeout(45)
            ->retry(4, 1500)
            ->get($url)
            ->throw();

        $json = $response->json();
        if (! is_array($json) || ! array_key_exists('response', $json) || ! is_array($json['response'])) {
            return null;
        }

        return array_values($json['response']);
    }
}
