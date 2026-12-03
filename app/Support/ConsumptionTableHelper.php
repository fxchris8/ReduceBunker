<?php

namespace App\Support;

use App\Helpers\NumberFormatter;

class ConsumptionTableHelper
{
    /**
     * @var array<int, string>
     */
    public const EXCLUDED_PORT_HEADERS = [
        'DEPARTURE PORT',
        'DESTINATION',
        'STEAM. DIST.',
        'STEAM TIME (HOUR : MINUTE)',
        'SHIP SPEED',
        'PROPELLER SLIP',
        'ME RPM',
        'BL L/NM',
        'L/NM',
        'EXCESS ME L/NM (%)',
        'BL MFO',
        'BL HSD',
        'BL REFFER',
        'SELISIH ME Maneuvering',
        'EXCESS ME',
        'EXCESS AE Tolerance',
        '_anomalies',
    ];

    /**
     * @var array<int, string>
     */
    public const COMPACT_PORT_HEADERS = [
        'tanggal',
        'POSITION',
        'M/E HSD',
        'GENSET CONSUMPTION - HSD',
        'M/E MFO',
        'A/E MFO',
        'A/E HSD',
        'MANEUVERING TIME (HOURS)',
        'CRANE DURATION',
        'TOTAL CRANE',
        'LOAD A/E 1 (KW)',
        'LOAD A/E 2 (KW)',
        'LOAD A/E 3 (KW)',
        'LOAD A/E 4 (KW)',
        'AE PARAREL DURATION',
        'REEFER 20"',
        'REEFER 40"',
        'BL M/E',
        'ME Maneuvering Cons. (L/H)',
        'BL A/E (L/Day)',
        'AE Consumption',
        'EXCESS AE',
    ];

    /**
     * @var array<int, string>
     */
    public const EXCLUDED_SEA_HEADERS = [
        'POSITION',
        'SELISIH ME Maneuvering',
        'BL MFO',
        'BL HSD',
        'BL REFFER',
        'EXCESS ME',
        'EXCESS AE Tolerance',
        '_anomalies',
        'REMARKS',
        'DECK DAILY WORK',
        'ENGINE DAILY WORK',
    ];

    /**
     * @var array<int, string>
     */
    public const COMPACT_SEA_HEADERS = [
        'tanggal',
        'DEPARTURE PORT',
        'DESTINATION',
        'STEAM. DIST.',
        'STEAM TIME (HOUR : MINUTE)',
        'M/E MFO',
        'M/E HSD',
        'A/E MFO',
        'A/E HSD',
        'GENSET CONSUMPTION - HSD',
        'MANEUVERING TIME (HOURS)',
        'CRANE DURATION',
        'LOAD A/E 1 (KW)',
        'LOAD A/E 2 (KW)',
        'LOAD A/E 3 (KW)',
        'LOAD A/E 4 (KW)',
        'AE PARAREL DURATION',
        'REEFER 20"',
        'REEFER 40"',
        'ME Maneuvering Cons. (L/H)',
        'BL M/E Static (L/Day)',
        'BL A/E (L/Day)',
        'BL L/NM',
        'L/NM',
        'EXCESS ME L/NM (%)',
        'AE Consumption',
        'EXCESS AE',
    ];

    /**
     * @var array<int, string>
     */
    public const DINAMIS_COLS = [
        'Ideal Consumption Static (L/Day)',
        'DAYA ME (KW)',
        'Ideal Consumption Dynamic (L)',
        'Konsumsi M/E MFO Aktual',
        'Gap',
        'Error',
    ];

    /**
     * @var array<int, string>
     */
    public const EXCLUDED_COMBINED_HEADERS = [
        'Vessel ID',
        '_row_class',
        '_anomalies',
        'REMARKS',
        'DECK DAILY WORK',
        'ENGINE DAILY WORK',
        'remarks',
        'deck daily work',
        'engine daily work',
    ];

    /**
     * @return array<int, string>
     */
    public static function compactCombinedHeaders(): array
    {
        return array_values(array_unique(array_merge(self::COMPACT_PORT_HEADERS, self::COMPACT_SEA_HEADERS)));
    }

    public static function formatCellValue(mixed $value): string
    {
        if (is_numeric($value)) {
            return NumberFormatter::idFormat($value);
        }

        return (string) ($value ?? '');
    }

    public static function formatCombinedCellValue(mixed $value): string
    {
        if (! is_numeric($value)) {
            return (string) ($value ?? '');
        }

        $floatVal = (float) $value;
        $isInt = floor($floatVal) == $floatVal;

        return number_format($floatVal, $isInt ? 0 : 2, ',', '.');
    }

    public static function isSeaCompactColumn(string $column): bool
    {
        if (in_array($column, self::DINAMIS_COLS, true)) {
            return false;
        }

        return in_array($column, self::COMPACT_SEA_HEADERS, true);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public static function buildPortDetail(array $row): array
    {
        $anomalies = $row['_anomalies']['value'] ?? [];

        return [
            'vesselId' => $row['Vessel ID']['value'] ?? '',
            'vesselType' => 'At Port',
            'meMfo' => $row['M/E MFO']['value'] ?? 0,
            'meHsd' => $row['M/E HSD']['value'] ?? 0,
            'aeMfo' => $row['A/E MFO']['value'] ?? 0,
            'aeHsd' => $row['A/E HSD']['value'] ?? 0,
            'gensetHsd' => $row['GENSET CONSUMPTION - HSD']['value'] ?? 0,
            'reefer20' => $row['REEFER 20"']['value'] ?? 0,
            'reefer40' => $row['REEFER 40"']['value'] ?? 0,
            'blMfo' => $row['BL MFO']['value'] ?? 0,
            'blHsd' => $row['BL HSD']['value'] ?? 0,
            'blReffer' => $row['BL REFFER']['value'] ?? 0,
            'maneuvTime' => $row['MANEUVERING TIME (HOURS)']['value'] ?? 0,
            'steamTime' => $row['STEAM TIME (HOUR : MINUTE)']['value'] ?? 0,
            'propSlip' => $row['PROPELLER SLIP']['value'] ?? 0,
            'craneDur' => $row['CRANE DURATION']['value'] ?? 0,
            'craneQty' => $row['TOTAL CRANE']['value'] ?? 0,
            'loadAe1' => $row['LOAD A/E 1 (KW)']['value'] ?? 0,
            'loadAe2' => $row['LOAD A/E 2 (KW)']['value'] ?? 0,
            'loadAe3' => $row['LOAD A/E 3 (KW)']['value'] ?? 0,
            'loadAe4' => $row['LOAD A/E 4 (KW)']['value'] ?? 0,
            'aePararelDur' => $row['AE PARAREL DURATION']['value'] ?? 0,
            'remarks' => '',
            'deckWork' => '',
            'engineWork' => '',
            'blAeParallel2' => 0,
            'tanggal' => $row['tanggal']['value'] ?? '',
            'position' => $row['POSITION']['value'] ?? '',
            'departurePort' => '',
            'destination' => '',
            'blLNm' => $row['BL L/NM']['value'] ?? 0,
            'lnmAktual' => 0,
            'lnmExceed' => 0,
            'excessAe' => $row['EXCESS AE']['value'] ?? 0,
            'excessAeTolerance' => $row['EXCESS AE Tolerance']['value'] ?? 0,
            'excessMe' => $row['EXCESS ME']['value'] ?? 0,
            'shipSpeed' => 0,
            'idealDynamic' => 0,
            'anomalies' => $anomalies,
            'steamDist' => 0,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public static function buildSeaDetail(array $row): array
    {
        $anomalies = $row['_anomalies']['value'] ?? [];
        $idealDynamicRaw = $row['Ideal Consumption Dynamic (L)']['value'] ?? 0;

        return [
            'vesselId' => $row['Vessel ID']['value'] ?? '',
            'vesselType' => 'At Sea',
            'meMfo' => $row['M/E MFO']['value'] ?? 0,
            'meHsd' => $row['M/E HSD']['value'] ?? 0,
            'aeMfo' => $row['A/E MFO']['value'] ?? 0,
            'aeHsd' => $row['A/E HSD']['value'] ?? 0,
            'gensetHsd' => $row['GENSET CONSUMPTION - HSD']['value'] ?? 0,
            'reefer20' => $row['REEFER 20"']['value'] ?? 0,
            'reefer40' => $row['REEFER 40"']['value'] ?? 0,
            'blMfo' => $row['BL MFO']['value'] ?? 0,
            'blHsd' => $row['BL HSD']['value'] ?? 0,
            'blReffer' => $row['BL REFFER']['value'] ?? 0,
            'maneuvTime' => $row['MANEUVERING TIME (HOURS)']['value'] ?? 0,
            'steamTime' => $row['STEAM TIME (HOUR : MINUTE)']['value'] ?? 0,
            'propSlip' => $row['PROPELLER SLIP']['value'] ?? 0,
            'craneDur' => $row['CRANE DURATION']['value'] ?? 0,
            'craneQty' => $row['TOTAL CRANE']['value'] ?? 0,
            'loadAe1' => $row['LOAD A/E 1 (KW)']['value'] ?? 0,
            'loadAe2' => $row['LOAD A/E 2 (KW)']['value'] ?? 0,
            'loadAe3' => $row['LOAD A/E 3 (KW)']['value'] ?? 0,
            'loadAe4' => $row['LOAD A/E 4 (KW)']['value'] ?? 0,
            'aePararelDur' => $row['AE PARAREL DURATION']['value'] ?? 0,
            'remarks' => $row['REMARKS']['value'] ?? '-',
            'deckWork' => $row['DECK DAILY WORK']['value'] ?? '-',
            'engineWork' => $row['ENGINE DAILY WORK']['value'] ?? '-',
            'blAeParallel2' => $row['BL AE PARALLEL 2']['value'] ?? 0,
            'tanggal' => $row['tanggal']['value'] ?? '',
            'position' => '',
            'departurePort' => $row['DEPARTURE PORT']['value'] ?? '',
            'destination' => $row['DESTINATION']['value'] ?? '',
            'blLNm' => $row['BL L/NM']['value'] ?? 0,
            'lnmAktual' => $row['L/NM']['value'] ?? 0,
            'lnmExceed' => $row['EXCESS ME L/NM (%)']['value'] ?? 0,
            'excessAe' => $row['EXCESS AE']['value'] ?? 0,
            'excessAeTolerance' => $row['EXCESS AE Tolerance']['value'] ?? 0,
            'excessMe' => $row['EXCESS ME']['value'] ?? 0,
            'shipSpeed' => $row['SHIP SPEED']['value'] ?? 0,
            'idealDynamic' => $idealDynamicRaw === '' ? 0 : $idealDynamicRaw,
            'anomalies' => $anomalies,
            'steamDist' => $row['STEAM. DIST.']['value'] ?? 0,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $anomalies
     * @return array<string, mixed>
     */
    public static function buildCombinedDetail(array $row, string $mode, array $anomalies): array
    {
        $vesselId = $row['Vessel ID'][$mode] ?? '';
        $suffix = $mode === 'port' ? ' (Port)' : ' (Sea)';

        return [
            'vesselId' => $vesselId.$suffix,
            'vesselType' => 'Port & Sea',
            'meMfo' => $mode === 'port' ? 0 : ($row['M/E MFO'][$mode] ?? 0),
            'meHsd' => $row['M/E HSD'][$mode] ?? 0,
            'aeMfo' => $row['A/E MFO'][$mode] ?? 0,
            'aeHsd' => $row['A/E HSD'][$mode] ?? 0,
            'gensetHsd' => $row['GENSET CONSUMPTION - HSD'][$mode] ?? 0,
            'reefer20' => $row['REEFER 20"'][$mode] ?? 0,
            'reefer40' => $row['REEFER 40"'][$mode] ?? 0,
            'blMfo' => $row['BL MFO'][$mode] ?? 0,
            'blHsd' => $row['BL HSD'][$mode] ?? 0,
            'blReffer' => $row['BL REFFER'][$mode] ?? 0,
            'maneuvTime' => 0,
            'steamTime' => 0,
            'propSlip' => 0,
            'craneDur' => 0,
            'craneQty' => 0,
            'loadAe1' => 0,
            'loadAe2' => 0,
            'loadAe3' => 0,
            'loadAe4' => 0,
            'aePararelDur' => 0,
            'remarks' => '',
            'deckWork' => '',
            'engineWork' => '',
            'blAeParallel2' => 0,
            'tanggal' => '',
            'position' => '',
            'departurePort' => '',
            'destination' => '',
            'blLNm' => 0,
            'lnmAktual' => 0,
            'lnmExceed' => 0,
            'excessAe' => 0,
            'excessAeTolerance' => 0,
            'excessMe' => 0,
            'shipSpeed' => 0,
            'idealDynamic' => 0,
            'anomalies' => $anomalies,
            'steamDist' => 0,
        ];
    }
}
