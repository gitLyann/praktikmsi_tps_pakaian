<?php

namespace App\Services;

/**
 * Perhitungan Simple Additive Weighting (SAW).
 *
 * Langkah:
 * 1. Matriks keputusan X: baris = alternatif/pemasok, kolom = kriteria.
 * 2. Normalisasi:
 *    - benefit: r_ij = x_ij / max_i(x_ij)
 *    - cost   : r_ij = min_i(x_ij) / x_ij
 * 3. Bobot w_j total = 1 (100%).
 * 4. Skor preferensi V_i = SUM_j (w_j * r_ij).
 * 5. Ranking: V_i terbesar = peringkat 1.
 */
class SawService
{
    /**
     * @param  array<int|string, array<int|string, float|int|null>>  $decisionMatrix  [alternatif][kriteria] = nilai mentah
     * @param  array<int|string, float>  $weights  [kriteria] = bobot (dinormalisasi agar total 1)
     * @param  array<int|string, string>  $criterionTypes  [kriteria] = 'benefit' | 'cost'
     * @return array{
     *   matrix: array<int|string, array<int|string, float>>,
     *   normalized: array<int|string, array<int|string, float>>,
     *   weights: array<int|string, float>,
     *   weighted: array<int|string, array<int|string, float>>,
     *   scores: array<int|string, array{alternative_id: int|string, score: float, rank: int}>,
     *   ranking: array<int, int|string>
     * }
     */
    public function calculate(array $decisionMatrix, array $weights, array $criterionTypes): array
    {
        $criteriaIds = array_keys($weights);

        if ($criteriaIds === [] && $decisionMatrix !== []) {
            $first = reset($decisionMatrix);
            $criteriaIds = is_array($first) ? array_keys($first) : [];
        }

        if ($criteriaIds === [] || $decisionMatrix === []) {
            $normalizedWeights = $this->normalizeWeights($weights, $criteriaIds);

            return $this->emptyResult($normalizedWeights);
        }

        $normalizedWeights = $this->normalizeWeights($weights, $criteriaIds);

        $matrix = [];
        foreach ($decisionMatrix as $alternativeId => $row) {
            foreach ($criteriaIds as $criterionId) {
                $matrix[$alternativeId][$criterionId] = (float) ($row[$criterionId] ?? 0.0);
            }
        }

        $bestValues = [];
        $worstValues = [];
        foreach ($criteriaIds as $criterionId) {
            $column = [];
            foreach ($matrix as $row) {
                $column[] = (float) $row[$criterionId];
            }

            $bestValues[$criterionId] = $column === [] ? 0.0 : max($column);
            $worstValues[$criterionId] = $column === [] ? 0.0 : min($column);
        }

        $normalized = [];
        $weighted = [];
        $scoreValues = [];

        foreach ($matrix as $alternativeId => $row) {
            $sum = 0.0;

            foreach ($criteriaIds as $criterionId) {
                $value = (float) $row[$criterionId];
                $type = $criterionTypes[$criterionId] ?? 'benefit';
                $max = (float) $bestValues[$criterionId];
                $min = (float) $worstValues[$criterionId];

                if ($type === 'cost') {
                    // cost: r_ij = min_i(x_ij) / x_ij. Guard: x_ij == 0 atau min == 0.
                    if ($value <= 0.0) {
                        $r = $min <= 0.0 ? 0.0 : 0.0;
                    } else {
                        $r = $min <= 0.0 ? 0.0 : $min / $value;
                    }
                } else {
                    // benefit: r_ij = x_ij / max_i(x_ij). Guard: max == 0.
                    $r = $max > 0.0 ? $value / $max : 0.0;
                }

                // Jika semua nilai sama (tidak ada pembedaan), normalisasi netral = 1.
                $allSame = abs($max - $min) <= 1e-12;
                if ($allSame) {
                    $r = 1.0;
                }

                $normalized[$alternativeId][$criterionId] = $r;
                $weightedValue = $normalizedWeights[$criterionId] * $r;
                $weighted[$alternativeId][$criterionId] = $weightedValue;
                $sum += $weightedValue;
            }

            $scoreValues[$alternativeId] = $sum;
        }

        $ranking = array_keys($scoreValues);
        usort($ranking, function ($a, $b) use ($scoreValues): int {
            $diff = $scoreValues[$b] <=> $scoreValues[$a];
            if ($diff !== 0) {
                return $diff;
            }

            return $a <=> $b;
        });

        $scores = [];
        foreach ($ranking as $index => $alternativeId) {
            $scores[$alternativeId] = [
                'alternative_id' => $alternativeId,
                'score' => round((float) $scoreValues[$alternativeId], 6),
                'rank' => $index + 1,
            ];
        }

        return [
            'matrix' => $matrix,
            'normalized' => $normalized,
            'weights' => $normalizedWeights,
            'weighted' => $weighted,
            'scores' => $scores,
            'ranking' => array_values($ranking),
        ];
    }

    /**
     * @param  array<int|string, float>  $weights
     * @param  array<int, int|string>  $criteriaIds
     * @return array<int|string, float>
     */
    private function normalizeWeights(array $weights, array $criteriaIds): array
    {
        $values = [];
        foreach ($criteriaIds as $criterionId) {
            $values[$criterionId] = max(0.0, (float) ($weights[$criterionId] ?? 0.0));
        }

        $total = array_sum($values);
        if ($total <= 0.0) {
            $equal = count($criteriaIds) > 0 ? 1.0 / count($criteriaIds) : 0.0;
            foreach ($criteriaIds as $criterionId) {
                $values[$criterionId] = $equal;
            }

            return $values;
        }

        foreach ($criteriaIds as $criterionId) {
            $values[$criterionId] = $values[$criterionId] / $total;
        }

        return $values;
    }

    /**
     * @param  array<int|string, float>  $weights
     * @return array{
     *   matrix: array,
     *   normalized: array,
     *   weights: array<int|string, float>,
     *   weighted: array,
     *   scores: array,
     *   ranking: array
     * }
     */
    private function emptyResult(array $weights = []): array
    {
        return [
            'matrix' => [],
            'normalized' => [],
            'weights' => $weights,
            'weighted' => [],
            'scores' => [],
            'ranking' => [],
        ];
    }
}
