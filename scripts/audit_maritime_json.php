<?php

// Read-only source audit: docker compose exec -T app php scripts/audit_maritime_json.php
require __DIR__.'/../vendor/autoload.php';
if (in_array('--dates', $argv, true) || in_array('--coverage', $argv, true)) {
    $app = require __DIR__.'/../bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $summary = app(App\Services\SummaryReportService::class);
}

foreach (glob(__DIR__.'/../*.json') as $file) {
    if (! preg_match('/^(noon|bunker)/', basename($file))) {
        continue;
    }
    $decoded = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    $rows = $decoded['data'] ?? $decoded;
    $reports = App\Services\Eav::pivot($rows);
    if (in_array('--coverage', $argv, true)) {
        if (! str_starts_with(basename($file), 'noon')) {
            continue;
        }
        // Audit-only access reuses the exact ingestion normalizer, not a second set of port aliases.
        $port = new ReflectionMethod($summary, 'port');
        $arrival = str_starts_with(basename($file), 'noon13');
        $stored = array_fill_keys(Illuminate\Support\Facades\DB::table($arrival ? 'voyages' : 'voyage_departure_reports')
            ->pluck('source_key')->all(), true);
        $identities = [];
        $missing = [];
        $unidentifiable = [];
        foreach ($reports as $index => $report) {
            $date = $summary->parseSourceDate($report[$arrival ? 'ARRIVAL DATE' : 'FULL AWAY'] ?? $report['DATE'] ?? $report['tanggal'] ?? null);
            if (! $date) {
                continue;
            }
            $parts = [strtoupper(trim($report['vesselid'] ?? ''))];
            if ($arrival) {
                $parts[] = $port->invoke($summary, $report['DEPARTURE PORT'] ?? null);
            }
            $parts[] = $port->invoke($summary, $report['DESTINATION'] ?? null);
            $parts[] = $date->toIso8601String();
            if (in_array('', $parts, true)) {
                $unidentifiable[] = ['logical_row' => $index + 1, 'vessel' => $report['vesselid']];

                continue;
            }
            $key = hash('sha256', implode('|', $parts));
            $identities[$key] = true;
            if (! isset($stored[$key])) {
                $missing[$key] = ['logical_row' => $index + 1, 'vessel' => $report['vesselid'],
                    'event' => $date->toDateTimeString(), 'distance' => $report['TOTAL STEAM. DIST.'] ?? null];
            }
        }
        echo json_encode(['file' => basename($file), 'unique_event_identities' => count($identities),
            'missing_from_database' => count($missing), 'examples' => array_values(array_slice($missing, 0, 5)),
            'unidentifiable_reports' => $unidentifiable], JSON_UNESCAPED_UNICODE).PHP_EOL;

        continue;
    }
    if (in_array('--dates', $argv, true)) {
        $stats = ['logical_reports' => count($reports), 'invalid_event_dates' => 0,
            'date_only_events' => 0, 'event_offset_dates' => 0, 'submission_only_events' => 0,
            'daily_explicit_report_date' => 0, 'submission_utc_to_jakarta_day_changes' => 0,
            'eav_conflicting_fields' => 0, 'eav_missing_identity' => 0];
        $attributes = [];
        foreach ($rows as $row) {
            if (! isset($row['fieldname']) || ! array_key_exists('value', $row)) {
                continue;
            }
            $stats['eav_missing_identity'] += (int) (empty($row['vesselid']) || empty($row['tanggal']));
            $key = json_encode([$row['vesselid'] ?? null, $row['tanggal'] ?? null, $row['reportname'] ?? null,
                strtolower(trim($row['fieldname']))]);
            if (array_key_exists($key, $attributes) && $attributes[$key] != $row['value']) {
                $stats['eav_conflicting_fields']++;
            }
            $attributes[$key] = $row['value'];
        }
        $examples = [];
        $isNoon = str_starts_with(basename($file), 'noon');
        foreach ($reports as $index => $report) {
            $event = $report['FULL AWAY'] ?? $report['ARRIVAL DATE'] ?? $report['DATE'] ?? null;
            if ($isNoon) {
                $dateOnly = $event !== null && preg_match('/^(?:\d{4}-\d{2}-\d{2}|\d{1,2}[-\/]\d{1,2}[-\/]\d{4})$/D', trim((string) $event));
                $invalid = $event !== null && $summary->parseSourceDate($event) === null;
                $stats['submission_only_events'] += (int) ($event === null);
                $stats['date_only_events'] += (int) (bool) $dateOnly;
                $stats['invalid_event_dates'] += (int) $invalid;
                $stats['event_offset_dates'] += (int) (bool) preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/D', (string) $event);
                if (($invalid || $dateOnly || $event === null) && count($examples) < 3) {
                    $examples[] = ['logical_row' => $index + 1, 'vessel' => $report['vesselid'], 'event' => $event];
                }
            } else {
                $stats['daily_explicit_report_date'] += (int) ! empty($report['report_date'] ?? $report['reportdate'] ?? null);
            }
            $submit = $report['tanggal'] ?? '';
            $parsed = $summary->parseSourceDate($submit);
            $stats['submission_utc_to_jakarta_day_changes'] += (int) ($parsed && substr($submit, 0, 10) !== $parsed->toDateString());
        }
        echo json_encode(['file' => basename($file), 'date_audit' => $stats, 'examples' => $examples], JSON_UNESCAPED_UNICODE).PHP_EOL;

        continue;
    }
    if (in_array('--remarks', $argv, true)) {
        $shown = 0;
        foreach ($reports as $index => $report) {
            $notes = array_intersect_key($report, array_flip(['REMARKS', 'REMARKS (DURATION)', 'remarks', 'remarks_duration']));
            if (! array_filter($notes, fn ($value) => trim((string) $value) !== '' && trim((string) $value) !== '0')) {
                continue;
            }
            echo json_encode(['file' => basename($file), 'logical_row' => $index + 1,
                'vessel_id' => $report['vesselid'] ?? null, 'notes' => $notes], JSON_UNESCAPED_UNICODE).PHP_EOL;
            if (++$shown >= 8) {
                break;
            }
        }

        continue;
    }
    $groups = [];
    $dates = [];
    $speedCount = 0;
    foreach ($reports as $index => $report) {
        if (! is_array($report)) {
            continue;
        }
        $vessel = $report['vesselid'] ?? '';
        $date = $report['tanggal'] ?? $report['report_date'] ?? '';
        $groups[$vessel.'|'.substr($date, 0, 10)][] = $index + 1;
        if ($date !== '') {
            $dates[] = $date;
        }
        if (isset($report['ship_speed']) && $report['ship_speed'] !== '') {
            $speedCount++;
        }
    }
    $duplicates = array_filter($groups, fn ($indices) => count($indices) > 1);
    sort($dates);
    echo json_encode([
        'file' => basename($file), 'sha256' => hash_file('sha256', $file),
        'rows' => count($rows), 'logical_reports' => count($reports),
        'first_timestamp' => $dates[0] ?? null, 'last_timestamp' => end($dates) ?: null,
        'reported_ship_speed' => $speedCount,
        'same_vessel_date_groups' => count($duplicates),
        'examples_logical_row_numbers' => array_slice($duplicates, 0, 3, true),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).PHP_EOL;
    if (in_array('--duplicates', $argv, true)) {
        foreach (array_slice($duplicates, 0, 2, true) as $indices) {
            foreach ($indices as $index) {
                echo json_encode(['logical_row' => $index] + array_intersect_key($reports[$index - 1], array_flip([
                    'id', 'vesselid', 'tanggal', 'me_mfo', 'ae_mfo', 'ae_hsd', 'steam_time', 'steam_dist',
                    'ship_speed', 'me_rpm', 'load_ae_1', 'prop_slip', 'propeller_slip', 'rob_mfo', 'rob_hsd',
                ])), JSON_UNESCAPED_UNICODE).PHP_EOL;
            }
        }
    }
}
