<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Config\Services\ConfigService;
use App\Http\Controllers\Controller;
use Illuminate\View\View;

/**
 * Launch settings at a glance (IW-121): what is connected and what still waits. Read-only. It shows only whether a
 * secret is set — never its value — because keys and passwords live in the server .env, outside the admin console.
 */
class IntegrationsController extends Controller
{
    public function index(ConfigService $config): View
    {
        $filled = fn (string $key): bool => filled(config($key));
        $sms = (string) config('ironworks.sms.driver');
        $sender = (string) (($config->effectiveValues()['notify.sms.sender_id'] ?? '') ?: config('ironworks.sms.notifylk.sender_id'));
        $mailer = (string) config('mail.default');
        $push = (string) config('ironworks.push.driver');
        $cred = (string) config('ironworks.push.fcm_credentials');
        $scanner = (string) config('ironworks.files.scanner');
        $prod = app()->environment('production');

        // [key, state ok|wait|bad, value shown, what to do]
        $rows = [
            ['env', $prod ? 'ok' : 'wait', app()->environment(), null],
            ['url', str_starts_with((string) config('app.url'), 'https://') ? 'ok' : 'bad', (string) config('app.url'), null],
            ['debug', config('app.debug') && $prod ? 'bad' : 'ok', config('app.debug') ? 'on' : 'off', null],
            ['test_code', filled(config('ironworks.otp.test_code')) && ! app()->environment('local', 'testing') ? 'bad' : 'ok', filled(config('ironworks.otp.test_code')) ? 'on' : 'off', null],
            ['sms', match (true) {
                $sms === 'notifylk' && $filled('ironworks.sms.notifylk.user_id') && $filled('ironworks.sms.notifylk.api_key') && $sender !== '' => 'ok',
                $sms === 'notifylk' => 'bad',
                default => 'wait',
            }, $sms === '' ? 'null' : $sms, 'sms'],
            ['sms_keys', $filled('ironworks.sms.notifylk.user_id') && $filled('ironworks.sms.notifylk.api_key') ? 'ok' : 'wait',
                ($filled('ironworks.sms.notifylk.user_id') && $filled('ironworks.sms.notifylk.api_key')) ? 'set' : 'not set', 'sms'],
            ['sms_sender', $sender !== '' ? 'ok' : 'wait', $sender !== '' ? $sender : '—', 'sender'],
            ['mail', in_array($mailer, ['log', 'array', ''], true) ? 'wait' : 'ok', $mailer.($mailer === 'smtp' ? ' · '.config('mail.from.address') : ''), 'mail'],
            ['push', $push === 'fcm' ? (is_readable($cred) ? 'ok' : 'bad') : 'wait', $push === 'fcm' ? (is_readable($cred) ? 'Firebase key found' : 'key file missing') : 'off', 'push'],
            ['scanner', match ($scanner) {
                'images' => 'ok', '', 'null' => 'wait', default => 'ok'
            }, $scanner === '' ? 'null' : $scanner, 'scanner'],
            ['queue', config('queue.default') === 'database' ? 'ok' : 'wait', (string) config('queue.default'), null],
        ];

        return view('admin.integrations.index', ['rows' => $rows]);
    }
}
