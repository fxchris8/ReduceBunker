@php
    // Rumus satu pelayaran dari angka laporan hariannya; laporan yang tidak dipakai disebut beserta alasannya.
    $calcRows = collect($passage['rows']);
    $used = static fn (string $flag) => $calcRows->where($flag, true);
    $skipped = static fn (string $flag, string $metric) => $calcRows->reject(fn ($row) => $row[$flag])
        ->map(fn ($row) => $day($row['date']).' ('.implode(' ', $row['metric_reasons'][$metric]).')')->implode(', ');
    $speedRows = $calcRows->filter(fn ($row) => $row['speed_used'] !== null);
    $speedSkipped = $calcRows->filter(fn ($row) => $row['speed_used'] === null)
        ->map(fn ($row) => $day($row['date']).' ('.implode(' ', $row['metric_reasons']['speed']).')')->implode(', ');
@endphp
<ul class="mt-2 space-y-2 text-xs leading-relaxed text-gray-700" data-calc="passage">
    <li><strong>Hari di laut {{ $passage['days'] }}</strong>. Ini jumlah laporan At Sea di pelayaran ini, karena satu laporan dihitung satu hari.</li>
    @foreach([['hours', 'hours_ok', 'Jam berlayar', 'jam', 'hours_known'], ['nm', 'distance_ok', 'Jarak', 'NM', 'distance_known']] as [$field, $flag, $label, $unit, $known])
        @php $metric = $field === 'nm' ? 'distance' : 'hours'; $total = $field === 'nm' ? $passage['distance'] : $passage['hours']; @endphp
        <li><strong>{{ $label }}</strong>
            @if($total !== null)
                {{ $fmt($total) }} {{ $unit }} {{ $passage['days'] === 1 ? 'dari 1 laporan' : '= '.$terms($used($flag)->pluck($field)->all()) }}.
            @else
                belum bisa dijumlahkan. Yang tidak terpakai: {{ $skipped($flag, $metric) }}.
                @if($used($flag)->isNotEmpty()) Yang terpakai: {{ $terms($used($flag)->pluck($field)->all()) }} = {{ $fmt($passage[$known]) }} {{ $unit }} ({{ $used($flag)->count() }} dari {{ $passage['days'] }} laporan).@endif
            @endif
        </li>
    @endforeach
    <li><strong>Kecepatan</strong>
        @if($speedRows->count() === 1)
            diambil dari speed yang ditulis kru di 1 laporan: {{ $fmt($passage['speed'], 2) }} knot.
        @elseif($passage['speed'] !== null)
            adalah rata-rata speed yang ditulis kru di {{ $speedRows->count() }} laporan:
            @if($speedRows->count() <= 8)
                ({{ $speedRows->map(fn ($row) => $fmt($row['speed_used'], 2))->implode(' + ') }}) ÷ {{ $speedRows->count() }} = {{ $fmt($passage['speed'], 2) }} knot.
            @else
                jumlah speed {{ $speedRows->count() }} laporan ÷ {{ $speedRows->count() }} = {{ $fmt($passage['speed'], 2) }} knot (angkanya ada di tabel laporan harian).
            @endif
        @else
            belum tersedia karena tidak ada laporan yang speed-nya lolos pemeriksaan.
        @endif
        @if($speedSkipped !== '') Tidak dipakai: {{ $speedSkipped }}.@endif
        @if($passage['days'] > 1 && $passage['speed'] !== null && $passage['hours'] && $passage['distance'] !== null)
            Pembanding: jarak ÷ jam = {{ $fmt($passage['distance']) }} ÷ {{ $fmt($passage['hours']) }} = {{ $fmt($passage['distance'] / $passage['hours'], 2) }} knot. Hasilnya bisa sedikit berbeda karena setiap laporan diberi bobot sama.
        @endif
    </li>
    <li><strong>BBM {{ $fmt($passage['fuel_noon'], 0) }} L</strong>. Ini jumlah BBM dari {{ $passage['days'] }} laporan: mesin utama, mesin bantu, boiler, dan genset.</li>
    <li>
        @if($passage['arrival_id'])
            <strong>Pembanding dari laporan tiba</strong> (tidak dijumlahkan): tiba {{ $day($passage['arrival_at']) }}, jarak {{ $fmt($passage['arrival_distance'], 0) }} NM, BBM {{ $fmt($passage['fuel_arrival'], 0) }} L.
            Kru mengisi laporan tiba dengan cara berbeda-beda (ada yang menulis sisa perjalanan, ada yang menulis total), jadi angkanya tidak ditambahkan ke laporan At Sea.
            <a class="font-semibold text-red-700 underline" href="{{ route('report.analysis.voyage', $passage['arrival_id']) }}">Lihat laporan tiba</a>
        @else
            Belum ada laporan tiba yang tersambung ke pelayaran ini.
        @endif
    </li>
</ul>
