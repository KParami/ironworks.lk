<?php

namespace App\Support;

use App\Domain\Config\Services\ConfigService;
use App\Domain\Identity\Models\AuthSession;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Http\Request;

/**
 * Visitors who are not signed in see a short preview of each list on the website (IW-124, owner decision 2026-12-17:
 * "ලොග්වෙලා නැති අයට පෙන්නන්න ටිකක්, ලිමිට් කරලා, ඇඩ් මින් එකෙන් control කරන්න පුලුවන් වෙන්න"). The switch and the
 * number are admin settings (site.guest_limit_enabled / site.guest_limit_count, changed with the usual approval).
 * Signed-in people see everything. Public detail pages keep their existing privacy rules.
 */
final class GuestPreview
{
    public static function limit(Request $request): ?int
    {
        if ($request->attributes->get(AuthSession::class)?->user !== null) {
            return null;
        }
        $values = app(ConfigService::class)->effectiveValues();
        if (($values['site.guest_limit_enabled'] ?? true) !== true) {
            return null;
        }

        return max(1, (int) ($values['site.guest_limit_count'] ?? 6));
    }

    /**
     * @param  array<int, mixed>  $items  items of the first page
     * @return array{0: array<int, mixed>, 1: array{shown: int, total: int}|null}
     */
    public static function cut(Request $request, array $items, Paginator $page): array
    {
        $limit = self::limit($request);
        if ($limit === null) {
            return [$items, null];
        }
        $total = method_exists($page, 'total') ? (int) $page->total() : count($items);
        $shown = array_slice($items, 0, $limit);
        $hasMore = $total > count($shown) || $page->hasMorePages();

        return [$shown, $hasMore ? ['shown' => count($shown), 'total' => max($total, count($shown))] : null];
    }
}
