<?php

namespace Tests\Unit;

use App\Services\SawService;
use PHPUnit\Framework\TestCase;

class EisSawTest extends TestCase
{
    public function test_saw_normalizes_benefit_and_cost_and_ranks_descending(): void
    {
        $service = new SawService;

        $result = $service->calculate(
            [
                1 => ['sales' => 100000.0, 'response' => 0.5],
                2 => ['sales' => 50000.0, 'response' => 5.0],
                3 => ['sales' => 20000.0, 'response' => 20.0],
            ],
            ['sales' => 0.7, 'response' => 0.3],
            ['sales' => 'benefit', 'response' => 'cost']
        );

        // Benefit: max sales = 100000 => A1=1, A2=0.5, A3=0.2
        $this->assertEqualsWithDelta(1.0, $result['normalized'][1]['sales'], 0.00001);
        $this->assertEqualsWithDelta(0.5, $result['normalized'][2]['sales'], 0.00001);
        $this->assertEqualsWithDelta(0.2, $result['normalized'][3]['sales'], 0.00001);

        // Cost: min response = 0.5 => A1=1, A2=0.1, A3=0.025
        $this->assertEqualsWithDelta(1.0, $result['normalized'][1]['response'], 0.00001);
        $this->assertEqualsWithDelta(0.1, $result['normalized'][2]['response'], 0.00001);
        $this->assertEqualsWithDelta(0.025, $result['normalized'][3]['response'], 0.00001);

        $this->assertSame([1, 2, 3], $result['ranking']);
        $this->assertSame(1, $result['scores'][1]['rank']);
        $this->assertSame(3, $result['scores'][3]['rank']);
        $this->assertGreaterThan($result['scores'][2]['score'], $result['scores'][1]['score']);
    }

    public function test_saw_handles_single_staff(): void
    {
        $service = new SawService;

        $result = $service->calculate(
            [10 => ['sales' => 50000.0, 'trx' => 3.0]],
            ['sales' => 0.6, 'trx' => 0.4],
            ['sales' => 'benefit', 'trx' => 'benefit']
        );

        $this->assertSame([10], $result['ranking']);
        $this->assertEqualsWithDelta(1.0, $result['scores'][10]['score'], 0.00001);
        $this->assertSame(1, $result['scores'][10]['rank']);
    }

    public function test_saw_handles_tied_scores_with_stable_ranking(): void
    {
        $service = new SawService;

        $result = $service->calculate(
            [
                1 => ['sales' => 100.0],
                2 => ['sales' => 100.0],
            ],
            ['sales' => 1.0],
            ['sales' => 'benefit']
        );

        // Nilai sama => skor sama. Urutan ranking stabil (tie-break by id), rank berurutan.
        $this->assertEqualsWithDelta($result['scores'][1]['score'], $result['scores'][2]['score'], 0.00001);
        $this->assertSame(1, $result['scores'][1]['rank']);
        $this->assertSame(2, $result['scores'][2]['rank']);
        $this->assertCount(2, $result['ranking']);
    }

    public function test_saw_handles_zero_values_without_division_error(): void
    {
        $service = new SawService;

        $result = $service->calculate(
            [
                1 => ['sales' => 0.0, 'response' => 0.0],
                2 => ['sales' => 0.0, 'response' => 0.0],
            ],
            ['sales' => 0.5, 'response' => 0.5],
            ['sales' => 'benefit', 'response' => 'cost']
        );

        // Semua nilai identik (0) => normalisasi netral 1.0, tidak ada division error.
        $this->assertEqualsWithDelta(1.0, $result['normalized'][1]['sales'], 0.00001);
        $this->assertEqualsWithDelta(1.0, $result['normalized'][1]['response'], 0.00001);
        $this->assertEqualsWithDelta(1.0, $result['scores'][1]['score'], 0.00001);
        $this->assertEqualsWithDelta(1.0, $result['scores'][2]['score'], 0.00001);
    }
}
