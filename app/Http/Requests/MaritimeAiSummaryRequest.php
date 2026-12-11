<?php

namespace App\Http\Requests;

use App\Services\FuelRates;
use App\Services\MaritimeNames;
use App\Services\VesselPassages;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;

class MaritimeAiSummaryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'vessel_id' => [
                'required',
                'string',
                'max:20',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $normalized = MaritimeNames::vessel((string) $value);
                    if ($normalized === '' || MaritimeNames::isExcludedVessel($normalized)) {
                        $fail('Kapal yang dipilih tidak ditemukan. Pilih kapal dari daftar.');

                        return;
                    }
                    $vessels = app(VesselPassages::class)->vessels();
                    if (! isset($vessels[$normalized])) {
                        $fail('Kapal yang dipilih tidak ditemukan. Pilih kapal dari daftar.');
                    }
                },
            ],
            'start_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'end_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:start_date'],
            'hsd' => ['nullable', 'string', 'regex:/^(none|(ae|boiler|genset)(,(ae|boiler|genset))*)$/'],
            'force' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'vessel_id.required' => 'Kapal harus dipilih terlebih dahulu.',
            'vessel_id.max' => 'Kode kapal terlalu panjang. Pilih kapal dari daftar.',
            'start_date.required' => 'Tanggal mulai wajib diisi.',
            'start_date.date_format' => 'Tanggal harus berformat tahun-bulan-tanggal.',
            'start_date.before_or_equal' => 'Tanggal tidak boleh setelah hari ini.',
            'end_date.required' => 'Tanggal selesai wajib diisi.',
            'end_date.date_format' => 'Tanggal harus berformat tahun-bulan-tanggal.',
            'end_date.before_or_equal' => 'Tanggal tidak boleh setelah hari ini.',
            'end_date.after_or_equal' => 'Tanggal mulai harus sebelum tanggal selesai.',
            'hsd.string' => 'Sumber HSD tidak dikenal. Pilih A/E, boiler, atau genset.',
            'hsd.regex' => 'Sumber HSD tidak dikenal. Pilih A/E, boiler, atau genset.',
        ];
    }

    public function vesselId(): string
    {
        return MaritimeNames::vessel((string) $this->validated('vessel_id'));
    }

    public function startDate(): Carbon
    {
        return Carbon::parse((string) $this->validated('start_date'), 'Asia/Jakarta')->startOfDay();
    }

    public function endDate(): Carbon
    {
        return Carbon::parse((string) $this->validated('end_date'), 'Asia/Jakarta')->endOfDay();
    }

    /**
     * @return ?list<string>
     */
    public function hsdSources(): ?array
    {
        $value = $this->validated('hsd');
        if (! is_string($value) || $value === '') {
            return null;
        }
        $sources = array_values(array_intersect(array_keys(FuelRates::HSD_SOURCES), explode(',', $value)));

        return count($sources) === count(FuelRates::HSD_SOURCES) ? null : $sources;
    }

    public function forceRefresh(): bool
    {
        return (bool) $this->validated('force', false);
    }
}
