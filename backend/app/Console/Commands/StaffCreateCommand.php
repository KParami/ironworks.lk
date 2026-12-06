<?php

namespace App\Console\Commands;

use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Support\Api\DomainException;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 * Creates a staff account from the server command line (first admin, break-glass account).
 * The password is typed at a hidden prompt — never passed as an argument, so it never
 * lands in shell history or process lists. MFA is enrolled at first sign-in.
 */
class StaffCreateCommand extends Command
{
    protected $signature = 'ironworks:staff-create
        {email : Work email of the staff member}
        {--name= : Display name}
        {--role=* : Role(s), e.g. --role=security_admin}
        {--break-glass : Emergency account (every sign-in is alerted and reviewed)}';

    protected $description = 'Create an admin-console staff account (password asked at a hidden prompt)';

    public function handle(StaffAccountService $accounts): int
    {
        $roles = [];
        foreach ((array) $this->option('role') as $value) {
            $role = StaffRole::tryFrom((string) $value);
            if ($role === null) {
                $this->error("Unknown role: {$value}. Allowed: ".implode(', ', array_column(StaffRole::cases(), 'value')));

                return self::FAILURE;
            }
            $roles[] = $role;
        }

        $name = (string) ($this->option('name') ?: $this->ask('Display name'));
        $password = (string) $this->secret('Password (min '.config('ironworks.staff.min_password_length').' characters, upper + lower case + number)');
        if ($password !== (string) $this->secret('Repeat password')) {
            $this->error('Passwords do not match.');

            return self::FAILURE;
        }

        try {
            $staff = $accounts->create((string) $this->argument('email'), $name, $password, $roles, (bool) $this->option('break-glass'));
        } catch (ValidationException $e) {
            foreach ($e->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->error($message);
                }
            }

            return self::FAILURE;
        } catch (DomainException $e) {
            $this->error($e->errorCode === 'staff.email_taken' ? 'A staff account with this email already exists.' : $e->errorCode);

            return self::FAILURE;
        }

        $this->info("Staff account created ({$staff->email}). Sign in at the admin host and set up MFA within "
            .config('ironworks.staff.mfa_enrol_days').' days.');

        return self::SUCCESS;
    }
}
