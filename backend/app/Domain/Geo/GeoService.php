<?php

namespace App\Domain\Geo;

use App\Domain\Config\Services\ConfigService;
use App\Domain\Geo\Support\SriLankaGeo;

/**
 * Districts and whether the marketplace is open there (GEO-01, OD-05). All 25 districts are known
 * everywhere (profiles, addresses, search filters); new marketplace activity can be limited to
 * open districts by the endpoints that create it (jobs, listings — later tickets).
 */
class GeoService
{
    public function __construct(private readonly ConfigService $config) {}

    /** @return list<string> */
    public function openDistricts(): array
    {
        return $this->config->effectiveValues()['geo.open_districts'];
    }

    public function exists(string $code): bool
    {
        return array_key_exists($code, SriLankaGeo::DISTRICTS);
    }

    public function isOpen(string $code): bool
    {
        return in_array($code, $this->openDistricts(), true);
    }

    /** @return list<array<string, mixed>> provinces with their districts, names in all three languages */
    public function tree(): array
    {
        $open = $this->openDistricts();
        $out = [];
        foreach (SriLankaGeo::PROVINCES as $pCode => $p) {
            $districts = [];
            foreach (SriLankaGeo::DISTRICTS as $dCode => $d) {
                if ($d['province'] === $pCode) {
                    $districts[] = ['code' => $dCode, 'name' => ['en' => $d['en'], 'si' => $d['si'], 'ta' => $d['ta']], 'open' => in_array($dCode, $open, true)];
                }
            }
            $out[] = ['code' => $pCode, 'name' => $p, 'districts' => $districts];
        }

        return $out;
    }
}
