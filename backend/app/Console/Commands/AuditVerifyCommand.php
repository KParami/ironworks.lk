<?php

namespace App\Console\Commands;

use App\Domain\Audit\Services\AuditVerifier;
use App\Domain\Audit\Services\SecurityAlerts;
use Illuminate\Console\Command;

class AuditVerifyCommand extends Command
{
    protected $signature = 'ironworks:audit-verify';

    protected $description = 'Check the audit trail hash chain for changed, missing or re-ordered events';

    public function handle(AuditVerifier $verifier, SecurityAlerts $alerts): int
    {
        $result = $verifier->verify();
        if ($result['broken_seq'] === null) {
            $this->info("Audit chain intact ({$result['checked']} events checked).");

            return self::SUCCESS;
        }
        $alerts->raise('audit_chain_broken', ['seq' => $result['broken_seq']]);
        $this->error("Audit chain BROKEN at event #{$result['broken_seq']}: {$result['reason']}. Follow docs/runbooks/AUDIT_LOG.md.");

        return self::FAILURE;
    }
}
