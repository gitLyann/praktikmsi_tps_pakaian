<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class EisWeightsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'weights' => ['required', 'array', 'min:1'],
            'weights.*.criterion_id' => ['required', 'integer', 'distinct', 'exists:eis.eis_criteria,id'],
            'weights.*.weight_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'weights.*.type' => ['nullable', 'in:benefit,cost'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $rows = $this->input('weights', []);
            if (! is_array($rows) || $rows === []) {
                return;
            }

            $total = 0.0;
            foreach ($rows as $row) {
                $total += (float) ($row['weight_percent'] ?? 0);
            }

            if (abs($total - 100.0) > 0.01) {
                $validator->errors()->add('weights', 'Total bobot harus 100%. Saat ini '.$this->formatPercent($total).'%.');
            }
        });
    }

    private function formatPercent(float $value): string
    {
        $formatted = number_format($value, 2, '.', '');
        $formatted = rtrim(rtrim($formatted, '0'), '.');

        return $formatted === '' ? '0' : $formatted;
    }
}
