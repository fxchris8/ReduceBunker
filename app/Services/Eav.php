<?php

namespace App\Services;

final class Eav
{
    /**
     * Lipat baris EAV {vesselid, tanggal, reportname, fieldname, value}
     * menjadi satu record per laporan: {fieldname => value}.
     * Baris yang sudah datar (tanpa fieldname) diteruskan apa adanya.
     * Duplikat fieldname: nilai terakhir menang.
     *
     * @param  array<int, mixed>  $rows
     * @return array<int, array<string, mixed>>
     */
    public static function pivot(array $rows): array
    {
        $grouped = [];
        $flat = [];
        foreach ($rows as $row) {
            if (! is_array($row) || ! isset($row['fieldname']) || ! array_key_exists('value', $row)) {
                $flat[] = $row;
                continue;
            }
            $key = ($row['vesselid'] ?? '').'|'.($row['tanggal'] ?? '').'|'.($row['reportname'] ?? '');
            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'vesselid' => $row['vesselid'] ?? null,
                    'tanggal' => $row['tanggal'] ?? null,
                    'reportname' => $row['reportname'] ?? null,
                ];
            }
            $name = trim((string) $row['fieldname']);
            if ($name === '') {
                continue;
            }
            $grouped[$key][$name] = $row['value'];
            $lower = strtolower($name);
            if ($lower !== $name) {
                $grouped[$key][$lower] = $row['value'];
            }
        }

        return array_merge(array_values($grouped), $flat);
    }
}
