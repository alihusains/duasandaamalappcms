<?php

namespace Tests\Feature;

use App\Services\MajmuoApi;

class FakeMajmuoApi extends MajmuoApi
{
    public array $duas = [];

    /** @var array<int, array<int, array<string, mixed>>> */
    public array $lines = [];

    /** @var array<int, array<int, array<string, mixed>>> */
    public array $eventsByMonth = [];

    /** @var array<int, int> */
    public array $failingMonths = [];

    /** @var array<int, array<string, mixed>> */
    public array $categories = [];

    public function fetchDuas(): array
    {
        return array_values($this->duas);
    }

    public function fetchDuaLines(int $duaId): array
    {
        return $this->lines[$duaId] ?? [];
    }

    public function fetchDuaLinesBatch(array $duaIds, int $concurrency = 4): array
    {
        $out = [];
        foreach ($duaIds as $id) {
            $id = (int) $id;
            $out[$id] = array_key_exists($id, $this->lines) ? array_values($this->lines[$id]) : null;
        }

        return $out;
    }

    public function fetchEventsForMonth(int $month): array
    {
        if (in_array($month, $this->failingMonths, true)) {
            throw new \RuntimeException('Simulated failure for month '.$month);
        }

        return array_values($this->eventsByMonth[$month] ?? []);
    }

    public function fetchCategories(): array
    {
        return array_values($this->categories);
    }
}
