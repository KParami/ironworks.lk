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
        $smsDriver = (string) config('ironworks.sms.driver');
        $results[] = ['Real SMS provider configured', $mock ? null : ! in_array($smsDriver, ['', 'null', 'fake'], true), $smsDriver === '' ? 'none' : $smsDriver];
        $scanner = (string) config('ironworks.files.scanner');
        $results[] = ['Upload malware scanner configured (OD-12)', $mock ? null : ! in_array($scanner, ['', 'null', 'fake'], true), $scanner === '' ? 'none' : $scanner.($scanner === 'null' ? ' - uploads stay in quarantine' : '')];
        $results[] = ['Debug mode off outside local', app()->environment('local', 'testing') || ! config('app.debug'), config('app.debug') ? 'debug ON' : 'debug off'];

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
