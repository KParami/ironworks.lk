<?php

namespace App\Console\Commands;

use App\Domain\Verification\Services\VerificationService;
use Illuminate\Console\Command;

class VerificationExpiryCommand extends Command
{
    protected $signature = 'ironworks:verification-expiry';

    protected $description = 'Return roles whose verification approval has expired to "pending verification" (re-verify)';

    public function handle(VerificationService $verification): int
    {
        $this->info('Expired approvals: '.$verification->expireApprovals());

        return self::SUCCESS;
    }
}
