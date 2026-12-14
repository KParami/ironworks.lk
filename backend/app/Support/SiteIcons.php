<?php

namespace App\Support;

/** Line icon ids for the website (IW-050s, resources/views/site/partials/icons.blade.php). */
final class SiteIcons
{
    private const FAMILY = ['A' => 'f-A', 'B' => 'f-B', 'C' => 'f-C', 'D' => 'f-D', 'E' => 'f-E', 'F' => 'f-F',
        'G' => 'i-rental', 'H' => 'i-labour', 'I' => 'i-hardware', 'J' => 'i-property', 'K' => 'i-services'];

    public static function family(string $code): string
    {
        return self::FAMILY[substr($code, 0, 1)] ?? 'i-services';
    }

    /** Sample photo for a service family, where we have one (IW-050v, /img/site/photos). */
    public static function photo(string $code): ?string
    {
        return ['A' => 'steel-tall', 'B' => 'roofing', 'C' => 'gates', 'D' => 'welding', 'G' => 'welding-machine', 'I' => 'steel', 'H' => 'welder'][substr($code, 0, 1)] ?? null;
    }

    /**
     * Sample picture for a result card (IW-050x): placeholders until sellers can upload real photos (file uploads
     * stay off until the scanner, OD-12). Cards using one say "Sample picture" so nobody takes it for the real item.
     */
    public static function sample(string $kind, int $i, ?string $code = null): string
    {
        $exact = ['I.13' => 'welding', 'I.09' => 'roofing', 'I.04' => 'steel', 'I.07' => 'steel-tall', 'G.12' => 'welding-machine', 'G.14' => 'steel-tall'][$code ?? ''] ?? null;
        if ($exact !== null) {
            return $exact;
        }
        $family = $code !== null ? self::photo($code) : null;
        if ($kind === 'provider' && $family !== null) {
            return $family;
        }
        $sets = ['material' => ['steel', 'steel-tall', 'drill', 'welding'], 'rental' => ['welding-machine', 'drill', 'welding', 'steel-tall'],
            'property' => ['roofing', 'gate-tall', 'gates'], 'job' => ['welder', 'welding', 'roofing', 'steel'], 'provider' => ['welding', 'gates', 'roofing', 'steel']];
        $set = $sets[$kind] ?? $sets['provider'];

        return $set[$i % count($set)];
    }

    /** One of six soft background tints, so a row of icons is not all one colour. */
    public static function tint(string $code): string
    {
        return 't'.(ord(substr($code, 0, 1)) % 6);
    }

    /** Icon for a selling role (My business). */
    public static function role(string $role): string
    {
        return ['SERVICE_PROVIDER' => 'i-services', 'MATERIAL_SUPPLIER' => 'i-hardware', 'TOOL_RENTAL_PROVIDER' => 'i-rental',
            'LABOUR_PROVIDER' => 'i-labour', 'PROPERTY_PROVIDER' => 'i-property', 'EMPLOYER' => 'i-jobs', 'ADVERTISER' => 'i-megaphone'][$role] ?? 'i-store';
    }
}
