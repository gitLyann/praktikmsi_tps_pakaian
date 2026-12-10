<?php

namespace Tests\Unit;

use App\Services\SawService;
use PHPUnit\Framework\TestCase;

class SawServiceTest extends TestCase
{
    public function test_calculates_saw_for_three_suppliers_and_three_mixed_criteria(): void
    {
        $service = new SawService;

        // A1..A3, C1(cost), C2(benefit), C3(cost)
        $matrix = [
            'A1' => ['C1' => 100, 'C2' => 80, 'C3' => 5],
            'A2' => ['C1' => 150, 'C2' => 90, 'C3' => 7],
            'A3' => ['C1' => 120, 'C2' => 70, 'C3' => 4],
        ];
        $weights = ['C1' => 0.40, 'C2' => 0.35, 'C3' => 0.25];
        $types = ['C1' => 'cost', 'C2' => 'benefit', 'C3' => 'cost'];

        $result = $service->calculate($matrix, $weights, $types);

        // Normalisasi
        // C1 cost min=100: A1=100/100=1, A2=100/150=0.6667, A3=100/120=0.8333
        $this->assertEqualsWithDelta(1.0, $result['normalized']['A1']['C1'], 0.0001);
        $this->assertEqualsWithDelta(0.6667, $result['normalized']['A2']['C1'], 0.001);
        $this->assertEqualsWithDelta(0.8333, $result['normalized']['A3']['C1'], 0.001);
        // C2 benefit max=90: A1=80/90=0.8889, A2=1, A3=70/90=0.7778
        $this->assertEqualsWithDelta(0.8889, $result['normalized']['A1']['C2'], 0.001);
        $this->assertEqualsWithDelta(1.0, $result['normalized']['A2']['C2'], 0.0001);
        $this->assertEqualsWithDelta(0.7778, $result['normalized']['A3']['C2'], 0.001);
        // C3 cost min=4: A1=4/5=0.8, A2=4/7=0.5714, A3=4/4=1
        $this->assertEqualsWithDelta(0.8, $result['normalized']['A1']['C3'], 0.001);
        $this->assertEqualsWithDelta(0.5714, $result['normalized']['A2']['C3'], 0.001);
        $this->assertEqualsWithDelta(1.0, $result['normalized']['A3']['C3'], 0.0001);

        // V
        // A1 = 0.4*1 + 0.35*0.8889 + 0.25*0.8 = 0.4 + 0.311115 + 0.2 = 0.911115
        $this->assertEqualsWithDelta(0.9111, $result['scores']['A1']['score'], 0.001);
        // A2 = 0.4*0.6667 + 0.35*1 + 0.25*0.5714 = 0.26668 + 0.35 + 0.14285 = 0.75953
        $this->assertEqualsWithDelta(0.7595, $result['scores']['A2']['score'], 0.001);
        // A3 = 0.4*0.8333 + 0.35*0.7778 + 0.25*1 = 0.33332 + 0.27223 + 0.25 = 0.85555
        $this->assertEqualsWithDelta(0.8556, $result['scores']['A3']['score'], 0.001);

        $this->assertSame(['A1', 'A3', 'A2'], $result['ranking']);
        $this->assertSame(1, $result['scores']['A1']['rank']);
        $this->assertSame(2, $result['scores']['A3']['rank']);
        $this->assertSame(3, $result['scores']['A2']['rank']);
    }

    public function test_handles_edge_cases_without_division_errors(): void
    {
        $service = new SawService;

        // single supplier / all same values / zero cost values
        $matrix = [
            1 => ['C1' => 0, 'C2' => 50],
            2 => ['C1' => 0, 'C2' => 50],
        ];
        $result = $service->calculate($matrix, ['C1' => 0.5, 'C2' => 0.5], ['C1' => 'cost', 'C2' => 'benefit']);

        $this->assertCount(2, $result['scores']);
        $this->assertEqualsWithDelta(1.0, $result['normalized'][1]['C2'], 0.0001);
        // all same => neutral 1.0
        $this->assertEqualsWithDelta(1.0, $result['normalized'][1]['C1'], 0.0001);
        $this->assertEqualsWithDelta(1.0, $result['scores'][1]['score'], 0.0001);

        // empty
        $empty = $service->calculate([], ['C1' => 1.0], ['C1' => 'benefit']);
        $this->assertSame([], $empty['ranking']);

        // missing weights => equal fallback
        $fallback = $service->calculate([10 => ['C1' => 5]], [], ['C1' => 'benefit']);
        $this->assertSame([10], $fallback['ranking']);
        $this->assertEqualsWithDelta(1.0, $fallback['scores'][10]['score'], 0.0001);
    }
}
