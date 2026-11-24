<?php

namespace App\Services;

use Illuminate\Container\Container;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Explicit spelling aliases, never fuzzy geography or vessel matching. */
class MaritimeNames
{
    private const PORT_ALIASES = [
        'MAKASSAR' => ['MAKASAR', 'MAKASSSAR', 'MAKASSASR', 'MAKKASAR', 'MAKASSARA', 'MAKSSAR',
            'MAKASSA', 'MAKAASAR', 'MAKASAAR', 'MAKASSAT', 'MKASSAR', 'MNAKASSAR', 'NAKASSAR',
            'KAKASSAR', 'MAKARSSAR', 'M<AKASSAR'],
        'SURABAYA' => ['SAURABAYA', 'SUARBAYA', 'SUARABAYA', 'SURABAY', 'SURBAYA', 'SSURABAYA',
            'SUIRABAYA', 'SURABYA', 'SURSBAYA', 'SUSRABAYA', 'SUARABYA', 'SURABAA', 'SURABAAYA',
            'SURABAYS', 'SURTABAYA', 'SYRABAYA'],
        'BALIKPAPAN' => ['BALIKAPAPAN', 'BALIKPAPAPN', 'BALLIKPAPAN', 'BALIKPAPA', 'BALIK PAPAN',
            'BALIKPAPAB', 'BALIPAPAN', 'BALIKAPAN', 'BALIKAPAPN', 'NBALIKPAPAN'],
        'BANJARMASIN' => ['BANAJARMASIN', 'BANJARMAISN', 'BANJARMASIH', 'BANJARMSIN', 'BANJARNASIN',
            'BAJARMASIN', 'BANJARAMASIN', 'BANJARAMSIN', 'BANJARMASOIN', 'BNJARMASIN', 'BANBJARMASIN',
            'BANJAMASIN', 'BANJARMASINA', 'BANJARMASINL'],
        'JAKARTA' => ['JAAKRTA', 'JAKARATA', 'JAKATA', 'JAKRTA', 'JAKARTRA', 'JKARTA', 'JEKARTA',
            'JAKAARTA', 'JAKARAT', 'JAKARRTA', 'JAKARTAQ', 'JAKARTTA', 'JAKRATA', 'JKAARTA'],
        'SAMARINDA' => ['ASAMARINDA', 'SAMRINDA', 'SMARINDA', 'SAAMRINDA', 'SAMAEINDA',
            'SAMAROINDA', 'SSAMARINDA', 'SAMAARINDA', 'SAMARNDA', 'SANARINDA'],
        'KETAPANG' => ['KETAPANAG', 'KETAPNG', 'KETPAANG', 'KEATAPANG', 'KETAPAANG', 'KETAPANNG',
            'KETAPNAG', 'KETPANAG', 'KETPANG'],
        'GORONTALO' => ['GOROTNALO', 'GRONTALO', 'G0RONTALO', 'GORONTALI', 'GORONTALOI'],
        'JAYAPURA' => ['JAYAPUTA', 'JAYPAURA', 'JAYAOPURA'],
        'KENDARI' => ['KENADRI'],
        'TIMIKA' => ['TIIMIKA', 'TIMKA'],
        'BAUBAU' => ['BAU BAU', 'BAU-BAU', 'BAU- BAU', 'BAU - BAU'],
        'KUALA TANJUNG' => ['KUALATANJUNG', 'KAUALA TANJUNG', 'KUALATANJUNGA', 'KUAL ATANJUNG',
            'KUALA TANUNG', 'KL TANJUMG', 'KL TANJUNG', 'K.TANJUNG', 'K.TANJJUNG'],
        'ADANG BAY' => ['ADANGBAY'],
        'APAR BAY' => ['APARBAY'],
        'FAKFAK' => ['FAK FAK', 'FAK-FAK'],
        'LUBUK TUTUNG' => ['LUBUKTUTUNG'],
        'OBI MAYOR' => ['OBIMAYOR'],
        'NABIRE' => ['NABIRA', 'NABIIRE'],
        'SORONG' => ['SRONG'],
        'PONTIANAK' => ['PONTIANKA', 'PONTINAK'],
        'MANOKWARI' => ['MANOKOWARI', 'MANUKWARI', 'MANOKWAR'],
        'MERAUKE' => ['MERAUKT', 'METAUKE', 'MEARUKE', 'MERAUKR', 'MERUAKE', 'MERUKE', 'MERA SUKE', 'MERASUKE', 'MERSUKE', 'M ERAUKE'],
        'BAHODOPI' => ['BAHODPOI', 'BAHUDOPI', 'BAJHODOPI'],
        'KALIORANG' => ['KALIOARANG', 'KALOIRANG'],
        'TERNATE' => ['TERANATE', 'TENATE'],
        'TOPOGARO' => ['TOPGARO'],
        'PERAWANG' => ['PERWANG'],
        'NUNUKAN' => ['NUNUKA', 'NUNNUKAN', 'NUUKAN'],
        'TABONEO' => ['TABONE', 'TABONWO'],
        'CILACAP' => ['CILCAP'],
        'BENGKULU' => ['BEENGKULU'],
        'BATULICIN' => ['BATU LICIN', 'BSTULICIN', 'BATLICIN', 'BATULUCIN'],
        'BONTANG' => ['BONTAMG'],
    ];

    public static function port(mixed $value): string
    {
        $port = preg_replace('/\s+/u', ' ', strtoupper(trim((string) $value, " \t\n\r\0\x0B`"))) ?? '';
        if (in_array($port, ['0', '-', '--', 'N/A', 'NULL'], true)) return '';
        foreach (self::PORT_ALIASES as $canonical => $aliases) {
            if ($port === $canonical || in_array($port, $aliases, true)) {
                return $canonical;
            }
        }

        return self::confirmedAliases()[$port] ?? $port;
    }

    private static function confirmedAliases(): array
    {
        $container = Container::getInstance();
        if (! $container->bound('db')) return [];
        if (! $container->bound('maritime.port.aliases')) {
            $container->instance('maritime.port.aliases', Schema::hasTable('maritime_port_aliases')
                ? DB::table('maritime_port_aliases')->pluck('canonical', 'alias')->all() : []);
        }

        return $container->make('maritime.port.aliases');
    }

    public static function forgetAliases(): void
    {
        Container::getInstance()->forgetInstance('maritime.port.aliases');
    }

    public static function suggestions(string $name, array $catalog): array
    {
        $name = self::port($name);
        if (strlen($name) < 5) return [];

        return array_slice(array_values(array_filter($catalog, fn ($candidate) => $candidate !== $name
            && levenshtein($name, $candidate) <= 2
            && levenshtein($name, $candidate) / max(strlen($name), strlen($candidate)) <= .25)), 0, 3);
    }

    /** Known full spellings; acronyms and named terminals remain distinct. */
    public static function knownPorts(): array
    {
        return array_keys(self::PORT_ALIASES);
    }

    /** Kode kapal dummy yang dikecualikan dari analisis laporan maritim. */
    public const EXCLUDED_VESSELS = ['DUM', 'ZZZ'];

    public static function vessel(mixed $value): string
    {
        return strtoupper(trim((string) $value));
    }

    public static function isExcludedVessel(mixed $value): bool
    {
        return in_array(self::vessel($value), self::EXCLUDED_VESSELS, true);
    }

    public static function route(?string $key): ?string
    {
        if ($key === null || ! str_contains($key, '|')) {
            return $key;
        }
        [$origin, $destination] = explode('|', $key, 2);

        return self::port($origin).'|'.self::port($destination);
    }
}
