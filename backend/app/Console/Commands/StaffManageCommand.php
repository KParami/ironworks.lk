<?php

namespace App\Console\Commands;

use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\StaffAccountService;
use Illuminate\Console\Command;

/** Server-side emergency controls for staff accounts (break-glass runbook). */
class StaffManageCommand extends Command
{
    protected $signature = 'ironworks:staff {action : suspend | activate | disable | reissue-mfa | unlock} {email}';

    protected $description = 'Suspend, re-activate, disable, unlock a staff account or re-issue its MFA (lost phone)';

    public function handle(StaffAccountService $accounts): int
    {
        $staff = StaffUser::query()->where('email', mb_strtolower(trim((string) $this->argument('email'))))->first();
        if ($staff === null) {
            $this->error('No staff account with that email.');

            return self::FAILURE;
        }

        match ((string) $this->argument('action')) {
            'suspend' => $accounts->setStatus($staff, StaffUser::STATUS_SUSPENDED),
            'activate' => $accounts->setStatus($staff, StaffUser::STATUS_ACTIVE),
            'disable' => $accounts->setStatus($staff, StaffUser::STATUS_DISABLED),
            'reissue-mfa' => $accounts->reissueMfa($staff),
            'unlock' => $staff->forceFill(['locked_until' => null, 'failed_logins' => 0])->save(),
            default => null,
        };
        if (! in_array($this->argument('action'), ['suspend', 'activate', 'disable', 'reissue-mfa', 'unlock'], true)) {
            $this->error('Unknown action.');

            return self::FAILURE;
        }

        $this->info('Done. Open admin sessions of this account end on their next request.');

        return self::SUCCESS;
    }
}
