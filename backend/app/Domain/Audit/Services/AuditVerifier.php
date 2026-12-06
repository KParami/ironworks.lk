<?php

namespace App\Domain\Audit\Services;

use App\Domain\Audit\Models\AuditEvent;

/** Re-computes the whole hash chain in order. Returns null when intact, or the first broken seq. */
class AuditVerifier
{
    /** @return array{checked:int, broken_seq:int|null, reason:string|null} */
    public function verify(): array
    {
        $expectedPrev = AuditLog::GENESIS;
        $checked = 0;
        foreach (AuditEvent::query()->orderBy('seq')->lazyById(500, 'seq') as $event) {
            if ($event->prev_hash !== $expectedPrev) {
                return ['checked' => $checked, 'broken_seq' => $event->seq, 'reason' => 'previous hash does not match (event missing or re-ordered)'];
            }
            if (! hash_equals($event->hash, AuditLog::hashOf($event))) {
                return ['checked' => $checked, 'broken_seq' => $event->seq, 'reason' => 'event content was changed'];
            }
            $expectedPrev = $event->hash;
            $checked++;
        }

        return ['checked' => $checked, 'broken_seq' => null, 'reason' => null];
    }
}
