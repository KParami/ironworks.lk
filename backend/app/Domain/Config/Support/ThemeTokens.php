<?php

namespace App\Domain\Config\Support;

/**
 * Colour tokens for the app and website (BRAND-01/02/04). Only these tokens exist; every
 * text colour must reach WCAG AA (4.5:1) on its background or the theme is refused.
 * Status colours (error/success/warning) are NOT themeable, so their meaning never changes (BRAND-02).
 */
final class ThemeTokens
{
    /** token pairs: background token => text token */
    public const PAIRS = ['primary' => 'on_primary', 'secondary' => 'on_secondary', 'background' => 'on_background', 'surface' => 'on_surface'];

    /** @return array{light: array<string, string>, dark: array<string, string>} */
    public static function defaults(): array
    {
        return [
            // OD-04 direction (proposed), as in the app/website design canvas (IW-050r): navy, industrial orange, soft grey, white. All pairs ≥ 4.5:1.
            'light' => ['primary' => '#1E2640', 'on_primary' => '#FFFFFF', 'secondary' => '#C2410C', 'on_secondary' => '#FFFFFF',
                'background' => '#F6F7FB', 'on_background' => '#1E2640', 'surface' => '#FFFFFF', 'on_surface' => '#1E2640'],
            'dark' => ['primary' => '#FB923C', 'on_primary' => '#1C1007', 'secondary' => '#D1D5DB', 'on_secondary' => '#18191C',
                'background' => '#17181B', 'on_background' => '#E5E7EB', 'surface' => '#222428', 'on_surface' => '#E5E7EB'],
        ];
    }

    /** @return array{ok: bool, value?: mixed, error?: string, detail?: string} */
    public static function validate(mixed $value): array
    {
        if (! is_array($value) || array_diff(array_keys($value), ['light', 'dark']) !== [] || array_diff(['light', 'dark'], array_keys($value)) !== []) {
            return ['ok' => false, 'error' => 'theme'];
        }
        $tokens = array_merge(array_keys(self::PAIRS), array_values(self::PAIRS));
        $out = [];
        foreach (['light', 'dark'] as $mode) {
            $set = $value[$mode] ?? null;
            if (! is_array($set) || array_diff(array_keys($set), $tokens) !== [] || array_diff($tokens, array_keys($set)) !== []) {
                return ['ok' => false, 'error' => 'theme'];
            }
            foreach ($tokens as $t) {
                if (! is_string($set[$t]) || preg_match('/^#[0-9A-Fa-f]{6}$/', $set[$t]) !== 1) {
                    return ['ok' => false, 'error' => 'theme'];
                }
                $out[$mode][$t] = strtoupper($set[$t]);
            }
            foreach (self::PAIRS as $bg => $fg) {
                if (Contrast::ratio($out[$mode][$bg], $out[$mode][$fg]) < Contrast::AA) {
                    return ['ok' => false, 'error' => 'theme_contrast', 'detail' => "{$mode}.{$fg}/{$bg}"];
                }
            }
        }

        return ['ok' => true, 'value' => ['light' => $out['light'], 'dark' => $out['dark']]];
    }
}
