<?php

namespace Tests\Unit;

use App\Services\MaritimeNames;
use PHPUnit\Framework\TestCase;

class MaritimeNamesTest extends TestCase
{
    public function test_explicit_aliases_normalize_without_merging_unknown_locations(): void
    {
        foreach ([' makasar ', 'MAKASSSAR', 'makassasr', '`Makassar', 'MAKKASAR'] as $name) {
            $this->assertSame('MAKASSAR', MaritimeNames::port($name));
        }
        $this->assertSame('SURABAYA|MAKASSAR', MaritimeNames::route('suarabaya|makasssar'));
        foreach (['MAK', 'MKS', 'REDE TIMIKA', 'TIMIKA-MERAUKE', 'SURABAYA VIA TANGKIANG', 'SURALAYA'] as $name) {
            $this->assertSame($name, MaritimeNames::port($name));
        }
        $this->assertSame('AKA', MaritimeNames::vessel(' aka '));
    }
}
