<?php

namespace App\Services;

use App\Models\ExpertAttribute;
use App\Models\ExpertConsultation;
use App\Models\ExpertRule;
use App\Models\Product;
use Illuminate\Support\Collection;

class ExpertSystemService
{
    public const SESSION_KEY = 'expert_consultation';

    /**
     * @return array{attributes: Collection<int, ExpertAttribute>, total:int}
     */
    public function wizardState(array $answers): array
    {
        $attributes = ExpertAttribute::query()
            ->where('is_active', true)
            ->with('options')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $answeredCount = collect($attributes)->filter(fn ($a) => array_key_exists($a->code, $answers))->count();
        $next = $this->nextQuestion($answers, $attributes);

        return [
            'attributes' => $attributes,
            'total' => $attributes->count(),
            'answered' => $answeredCount,
            'progress' => $attributes->count() > 0 ? (int) round(($answeredCount / $attributes->count()) * 100) : 0,
            'next' => $next,
            'isComplete' => $attributes->count() > 0 && $next === null,
        ];
    }

    public function nextQuestion(array $answers, ?Collection $attributes = null): ?ExpertAttribute
    {
        $attributes = $attributes ?? ExpertAttribute::query()->where('is_active', true)->with('options')->orderBy('sort_order')->orderBy('id')->get();
        $unanswered = $attributes->filter(fn ($a) => ! array_key_exists($a->code, $answers))->values();
        if ($unanswered->isEmpty()) {
            return null;
        }

        $possibleRules = $this->possibleRules($answers);
        $scores = [];
        foreach ($unanswered as $attribute) {
            $scores[$attribute->code] = 0;
        }
        foreach ($possibleRules as $rule) {
            foreach ((array) $rule->conditions as $code => $value) {
                if (array_key_exists($code, $scores)) {
                    $scores[$code]++;
                }
            }
        }

        return $unanswered->sortByDesc(fn ($a) => $scores[$a->code] ?? 0)
            ->sortBy('sort_order')
            ->first();
    }

    /**
     * @return Collection<int, ExpertRule>
     */
    public function possibleRules(array $answers): Collection
    {
        return ExpertRule::query()->where('is_active', true)->get()->filter(function (ExpertRule $rule) use ($answers) {
            foreach ((array) $rule->conditions as $code => $expected) {
                if (array_key_exists($code, $answers) && (string) $answers[$code] !== (string) $expected) {
                    return false;
                }
            }

            return true;
        })->values();
    }

    /**
     * @return array{matched: ?ExpertRule, confidence: int, explanation: array<int,string>, recommendations: Collection<int, Product>, fallback: bool, answers: array}
     */
    public function evaluate(array $answers): array
    {
        $rules = ExpertRule::query()->where('is_active', true)->get();
        $best = null;
        $bestScore = -1.0;
        $bestMatchedCount = 0;
        $bestTotal = 0;

        foreach ($rules as $rule) {
            $conditions = (array) $rule->conditions;
            $total = count($conditions);
            if ($total === 0) {
                continue;
            }

            $matched = 0;
            $conflict = false;
            foreach ($conditions as $code => $expected) {
                if (! array_key_exists($code, $answers)) {
                    continue;
                }
                if ((string) $answers[$code] === (string) $expected) {
                    $matched++;
                } else {
                    $conflict = true;
                    break;
                }
            }

            if ($conflict || $matched === 0) {
                continue;
            }

            $score = ($matched / $total) * (float) $rule->cf;
            $isBetter = $score > $bestScore
                || ($score === $bestScore && $matched > $bestMatchedCount)
                || ($score === $bestScore && $matched === $bestMatchedCount && (int) $rule->priority > (int) ($best->priority ?? -1));

            if ($isBetter) {
                $best = $rule;
                $bestScore = $score;
                $bestMatchedCount = $matched;
                $bestTotal = $total;
            }
        }

        $fallback = $best === null;
        $confidence = $fallback ? 0 : (int) round(min(1, $bestScore) * 100);
        $conclusion = $fallback ? $this->fallbackConclusion($answers) : (array) $best->conclusion;
        $recommendations = $this->recommendProducts($conclusion, $answers, $fallback);
        $explanation = $this->buildExplanation($best, $answers, $bestMatchedCount, $bestTotal, $fallback, $conclusion);

        $result = [
            'rule_id' => $best?->id,
            'rule_name' => $best?->name,
            'conclusion' => $conclusion,
            'matched_conditions' => $bestMatchedCount,
            'total_conditions' => $bestTotal,
            'explanation' => $explanation,
            'recommendation_ids' => $recommendations->pluck('id')->values()->all(),
        ];

        return [
            'matched' => $best,
            'confidence' => $confidence,
            'explanation' => $explanation,
            'recommendations' => $recommendations,
            'fallback' => $fallback,
            'answers' => $answers,
            'result' => $result,
            'conclusion' => $conclusion,
        ];
    }

    /**
     * @return Collection<int, Product>
     */
    public function recommendProducts(array $conclusion, array $answers, bool $fallback): Collection
    {
        $query = Product::query()->with('category')->where('stock', '>', 0);

        $categories = collect($conclusion['categories'] ?? [])->filter()->values();
        $maxBudget = $this->budgetMax($answers['budget'] ?? null);

        if ($categories->isNotEmpty()) {
            $query->whereHas('category', fn ($q) => $q->whereIn('name', $categories->all()));
        }
        if ($maxBudget !== null) {
            $query->where('price', '<=', $maxBudget);
        }

        $products = $query->withSum('transactionDetails as terjual', 'quantity')
            ->orderByDesc('terjual')
            ->orderByDesc('stock')
            ->limit(4)
            ->get();

        if ($products->isEmpty() && $categories->isNotEmpty()) {
            $fallbackQuery = Product::query()->with('category')->where('stock', '>', 0);
            if ($maxBudget !== null) {
                $fallbackQuery->where('price', '<=', $maxBudget);
            }
            $products = $fallbackQuery->withSum('transactionDetails as terjual', 'quantity')
                ->orderByDesc('terjual')
                ->orderByDesc('stock')
                ->limit(4)
                ->get();
        }

        if ($products->isEmpty()) {
            $products = Product::query()->with('category')->where('stock', '>', 0)
                ->withSum('transactionDetails as terjual', 'quantity')
                ->orderByDesc('terjual')
                ->orderByDesc('stock')
                ->limit(4)
                ->get();
        }

        return $products;
    }

    public function saveConsultation(array $evaluation, ?int $userId): ExpertConsultation
    {
        return ExpertConsultation::query()->create([
            'user_id' => $userId,
            'answers' => $evaluation['answers'],
            'result' => $evaluation['result'],
            'confidence' => $evaluation['confidence'],
            'is_fallback' => $evaluation['fallback'],
        ]);
    }

    public function answerLabels(array $answers): array
    {
        $attributes = ExpertAttribute::query()->with('options')->get()->keyBy('code');
        $labels = [];
        foreach ($answers as $code => $value) {
            $attribute = $attributes->get($code);
            $option = $attribute?->options->firstWhere('code', $value);
            $labels[] = [
                'code' => $code,
                'attribute' => $attribute?->name ?? $code,
                'value' => $value,
                'label' => $option?->label ?? $value,
            ];
        }

        return $labels;
    }

    private function fallbackConclusion(array $answers): array
    {
        $acara = $answers['acara'] ?? null;
        $categories = match ($acara) {
            'formal' => ['Atasan', 'Celana'],
            'olahraga' => ['Atasan', 'Celana'],
            default => ['Atasan', 'Outer'],
        };

        return [
            'style' => 'Rekomendasi umum',
            'categories' => $categories,
            'color_tone' => 'netral',
            'tip' => 'Pilih item dengan stok tersedia yang paling sesuai kebutuhan Anda.',
        ];
    }

    private function buildExplanation(?ExpertRule $rule, array $answers, int $matched, int $total, bool $fallback, array $conclusion): array
    {
        $labels = collect($this->answerLabels($answers))->map(fn ($a) => $a['attribute'].': '.$a['label'])->values()->all();
        $lines = [];
        if ($fallback) {
            $lines[] = 'Belum ada aturan pakar yang cocok persis dengan kombinasi jawaban Anda.';
            $lines[] = 'Sistem menampilkan produk terlaris yang masih tersedia sebagai rekomendasi awal.';
        } else {
            $lines[] = 'Aturan terpilih: '.$rule->name.'.';
            $lines[] = 'Kecocokan: '.$matched.' dari '.$total.' kondisi terpenuhi (CF '.$this->formatNumber((float) $rule->cf).').';
        }
        if (! empty($conclusion['style'])) {
            $lines[] = 'Gaya yang disarankan: '.$conclusion['style'].'.';
        }
        if (! empty($conclusion['categories'])) {
            $lines[] = 'Kategori produk: '.implode(', ', (array) $conclusion['categories']).'.';
        }
        if (! empty($labels)) {
            $lines[] = 'Jawaban Anda: '.implode('; ', $labels).'.';
        }

        return $lines;
    }

    private function budgetMax(?string $budget): ?float
    {
        return match ($budget) {
            'lt_150' => 150000,
            '150_300' => 300000,
            '300_500' => 500000,
            'gt_500' => null,
            default => null,
        };
    }

    private function formatNumber(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
    }
}
