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
