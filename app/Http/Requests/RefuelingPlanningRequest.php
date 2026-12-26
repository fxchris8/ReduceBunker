<?php

namespace App\Http\Requests;

use App\Services\RefuelingPlanningMetrics;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RefuelingPlanningRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach (['rob_tanker_mfo', 'rob_tanker_hsd'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $raw = trim((string) $this->input($field));
                if ($raw === '') {
                    $merge[$field] = null;
                } else {
                    $normalized = str_replace('.', '', $raw);
                    $normalized = str_replace(',', '.', $normalized);
                    $merge[$field] = $normalized;
                }
            }
        }

        if (! empty($merge)) {
            $this->merge($merge);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isFetching = $this->boolean('hit_api');

        return [
            'hit_api' => ['nullable', 'boolean'],
            'report_date' => ['nullable', 'date_format:Y-m-d'],
            'next_week_date' => $this->filled('report_date')
                ? ['nullable', 'date_format:Y-m-d', 'after_or_equal:report_date']
                : ['nullable', 'date_format:Y-m-d'],
            'analysis_period' => ['nullable', 'string', Rule::in(array_keys(RefuelingPlanningMetrics::PERIOD_MONTHS))],
            'rob_tanker_mfo' => $isFetching ? ['required', 'numeric', 'min:0'] : ['nullable', 'numeric', 'min:0'],
            'rob_tanker_hsd' => $isFetching ? ['required', 'numeric', 'min:0'] : ['nullable', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'report_date.date_format' => 'Tanggal Awal harus berformat YYYY-MM-DD.',
            'next_week_date.date_format' => 'Tanggal Akhir harus berformat YYYY-MM-DD.',
            'next_week_date.after_or_equal' => 'Tanggal Akhir tidak boleh sebelum Tanggal Awal.',
            'analysis_period.in' => 'Periode analisis maritim harus 3 bulan, 6 bulan, atau 12 bulan.',
            'rob_tanker_mfo.required' => 'ROB Tanker MFO (kL) wajib diisi.',
            'rob_tanker_mfo.numeric' => 'ROB Tanker MFO (kL) harus berupa angka.',
            'rob_tanker_mfo.min' => 'ROB Tanker MFO (kL) tidak boleh negatif.',
            'rob_tanker_hsd.required' => 'ROB Tanker HSD (kL) wajib diisi.',
            'rob_tanker_hsd.numeric' => 'ROB Tanker HSD (kL) harus berupa angka.',
            'rob_tanker_hsd.min' => 'ROB Tanker HSD (kL) tidak boleh negatif.',
        ];
    }

    public function analysisPeriod(): string
    {
        $preset = (string) $this->input('analysis_period', RefuelingPlanningMetrics::DEFAULT_PERIOD);

        return isset(RefuelingPlanningMetrics::PERIOD_MONTHS[$preset])
            ? $preset
            : RefuelingPlanningMetrics::DEFAULT_PERIOD;
    }
}
