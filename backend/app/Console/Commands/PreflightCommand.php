<?php

namespace App\Console\Commands;

use App\Support\Preflight\DatabasePreflight;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Hosting preflight (INF-01, INF-02, docs/planning/03 §3.3).
 * Read-only checks plus one temporary table inside a rolled-back transaction.
 * Prints PASS/FAIL lines that the owner pastes into docs/planning/03 §5.
 */
class PreflightCommand extends Command
{
    protected $signature = 'ironworks:preflight {--outbound : Also test outbound HTTPS to the configured URLs}';

    protected $description = 'Check that this server can run IRONWORKS.LK (PHP, PostgreSQL, locking, decimals, UTC, outbound HTTPS)';

    public function handle(DatabasePreflight $database): int
    {
        $results = [];

        $results[] = ['PHP version >= 8.3', version_compare(PHP_VERSION, '8.3.0', '>='), PHP_VERSION];
        foreach (['pdo_pgsql', 'mbstring', 'openssl', 'intl', 'fileinfo', 'curl', 'tokenizer', 'ctype', 'gd'] as $ext) {
            $results[] = ["PHP extension {$ext}", extension_loaded($ext), extension_loaded($ext) ? 'loaded' : 'missing'];
        }
        // Recommended (faster exact maths / modern crypto); the app still works without them.
        foreach (['bcmath', 'sodium', 'exif'] as $ext) {
            $results[] = ["PHP extension {$ext} (recommended)", extension_loaded($ext) ? true : null, extension_loaded($ext) ? 'loaded' : 'missing - ask host to enable'];
        }
        $results[] = ['App timezone is UTC', config('app.timezone') === 'UTC', (string) config('app.timezone')];
        $mock = app()->environment('local', 'testing');
        $results[] = ['Phone lookup key set (IRONWORKS_LOOKUP_KEY)', $mock || config('ironworks.security.lookup_key') !== '', config('ironworks.security.lookup_key') !== '' ? 'set' : ($mock ? 'not set (allowed locally)' : 'MISSING')];
        // Production is strict; a staging copy may run without SMS (sign-in then refuses safely) — IW-008.
        $production = app()->environment('production');
        $smsDriver = (string) config('ironworks.sms.driver');
        $smsOk = ! in_array($smsDriver, ['', 'null', 'fake'], true);
        $results[] = ['Real SMS provider configured', $mock ? null : ($smsOk ? true : ($production ? false : null)), $smsDriver === '' ? 'none' : $smsDriver];
        $scanner = (string) config('ironworks.files.scanner');
        // Without a scanner, uploads stay in quarantine and are never shown: safe, so a warning, not a failure.
        $results[] = ['Upload malware scanner configured (OD-12)', $mock ? null : (! in_array($scanner, ['', 'null', 'fake', 'images'], true) ? true : null),
            match ($scanner) {
                '', 'null' => 'none - uploads stay in quarantine', 'images' => 'pictures only (re-drawn); documents stay in quarantine', default => $scanner
            }];
        $results[] = ['Debug mode off outside local', app()->environment('local', 'testing') || ! config('app.debug'), config('app.debug') ? 'debug ON' : 'debug off'];
        if (! $mock) {
            $url = (string) config('app.url');
            $results[] = ['App key set', (string) config('app.key') !== '', (string) config('app.key') !== '' ? 'set' : 'MISSING - php artisan key:generate --show'];
            $results[] = ['Site address uses https', str_starts_with($url, 'https://'), $url];
            $results[] = ['Test sign-in code switched off', ! filled(config('ironworks.otp.test_code')), filled(config('ironworks.otp.test_code')) ? 'IRONWORKS_TEST_OTP must be empty' : 'off'];
            $results[] = ['Secure session cookie', (bool) config('session.secure'), config('session.secure') ? 'on' : 'SESSION_SECURE_COOKIE=true'];
            $mailer = (string) config('mail.default');
            $results[] = ['Email sending configured', in_array($mailer, ['log', 'array', ''], true) ? ($production ? false : null) : true, $mailer];
            $push = (string) config('ironworks.push.driver');
            $cred = (string) config('ironworks.push.fcm_credentials');
            $results[] = ['Push notifications', $push === 'fcm' ? (is_readable($cred) && ! str_contains(realpath($cred) ?: '', DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR)) : null,
                $push === 'fcm' ? (is_readable($cred) ? 'Firebase key found' : 'Firebase key file not readable') : 'off'];
            $results[] = ['Queue uses the database', config('queue.default') === 'database', (string) config('queue.default')];
        }

        foreach ($database->run() as $check) {
            $results[] = $check;
        }

        if ($this->option('outbound')) {
            foreach (config('ironworks.preflight.outbound_urls') as $url) {
                try {
                    $status = Http::timeout(10)->get($url)->status();
                    $results[] = ["Outbound HTTPS {$url}", $status > 0 && $status < 500, 'HTTP '.$status];
                } catch (Throwable $e) {
                    $results[] = ["Outbound HTTPS {$url}", false, class_basename($e)];
                }
            }
        }

        $failed = 0;
        foreach ($results as [$label, $ok, $detail]) {
            $state = $ok === null ? 'WARN' : ($ok ? 'PASS' : 'FAIL');
            $this->line(sprintf('%s  %-45s %s', $state, $label, $detail));
            $failed += $ok === false ? 1 : 0;
        }
        $this->newLine();
        $failed === 0
            ? $this->info('All preflight checks passed.')
            : $this->error("{$failed} check(s) failed — see docs/planning/03 §3 for what to do.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
