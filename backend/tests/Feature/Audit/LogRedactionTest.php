<?php

namespace Tests\Feature\Audit;

use App\Support\Logging\RedactingTap;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** SEC-07: no OTP, token, password, NIC or phone number reaches a log file. */
class LogRedactionTest extends TestCase
{
    public function test_secrets_and_identifiers_are_removed_from_log_lines(): void
    {
        $path = storage_path('logs/redaction-test-'.bin2hex(random_bytes(4)).'.log');
        config(['logging.channels.redaction_test' => [
            'driver' => 'single', 'path' => $path, 'level' => 'debug',
            'tap' => [RedactingTap::class],
        ]]);
        $nic = '19'.implode('', ['9', '0', '1', '2', '3', '4', '5', '6', '7', '8']);
        $old = implode('', ['8', '5', '1', '2', '3', '4', '5', '6', '7']).'X';

        Log::channel('redaction_test')->warning("login for +94700000003 / 0700000004 with Bearer abc.def-ghi {$nic} {$old} iwa_zzzzzzzzzzzzzzzz", [
            'password' => 'P4ssword-value',
            'code' => '123456',
            'user' => ['phone_e164' => '+94700000005', 'refresh_token' => 'iwr_yyyyyyyyyyyyyy', 'name' => 'Kept Name'],
            'error_count' => 3,
        ]);

        $line = (string) file_get_contents($path);
        @unlink($path);
        foreach (['+94700000003', '0700000004', 'abc.def-ghi', $nic, $old, 'iwa_zzz', 'P4ssword-value', '123456', '+94700000005', 'iwr_yyy'] as $secret) {
            $this->assertStringNotContainsString($secret, $line, "Leaked: {$secret}");
        }
        $this->assertStringContainsString('Kept Name', $line);
        $this->assertStringContainsString('"error_count":3', $line);
    }

    public function test_every_configured_channel_has_the_redacting_tap(): void
    {
        foreach (config('logging.channels') as $name => $channel) {
            if (($channel['driver'] ?? null) === 'stack') {
                continue;
            }
            $this->assertContains(RedactingTap::class, $channel['tap'] ?? [], "Channel {$name} is not redacted");
        }
    }
}
