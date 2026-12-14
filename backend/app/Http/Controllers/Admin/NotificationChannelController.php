<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Config\Services\ConfigService;
use App\Domain\Staff\Models\StaffUser;
use App\Http\Controllers\Controller;
use App\Infrastructure\Sms\SmsGateway;
use App\Infrastructure\Sms\SmsUnavailable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Throwable;

/**
 * SMS and email notifications at a glance (IW-106): whether the provider is set up on the server, today's SMS against
 * the daily limit, and the latest attempts (kind, channel, result — never a number, address or text). A test message
 * can be sent to a number or address typed here; it is not stored, and the audit records only the channel.
 */
class NotificationChannelController extends Controller
{
    public function index(ConfigService $config): View
    {
        $values = $config->effectiveValues();
        $since = now('Asia/Colombo')->startOfDay()->utc();

        return view('admin.notifications.index', [
            'values' => $values,
            'smsReady' => config('ironworks.sms.driver', 'null') !== 'null',
            'mailReady' => ! in_array(config('mail.default'), ['log', 'array', null], true),
            'smsToday' => DB::table('notification_deliveries')->where('channel', 'sms')->where('status', 'sent')->where('created_at', '>=', $since)->count(),
            'recent' => DB::table('notification_deliveries')->orderByDesc('created_at')->limit(50)->get(['channel', 'kind', 'status', 'reason', 'created_at']),
        ]);
    }

    public function test(Request $request, SmsGateway $sms, AuditLog $audit): RedirectResponse
    {
        $d = $request->validate(['channel' => ['required', 'in:sms,email'], 'to' => ['required', 'string', 'max:190']]);
        if ($d['channel'] === 'sms' && preg_match('/^\+94\d{9}$/', $d['to']) !== 1) {
            return back()->withErrors(['to' => __('admin.notifications.bad_number')]);
        }
        if ($d['channel'] === 'email' && filter_var($d['to'], FILTER_VALIDATE_EMAIL) === false) {
            return back()->withErrors(['to' => __('admin.notifications.bad_email')]);
        }
        try {
            if ($d['channel'] === 'sms') {
                $sms->send($d['to'], 'IRONWORKS.LK test message.');
            } else {
                Mail::raw('IRONWORKS.LK test message.', fn ($m) => $m->to($d['to'])->subject('IRONWORKS.LK test message'));
            }
            $ok = true;
        } catch (SmsUnavailable|Throwable) {
            $ok = false;
        }
        $audit->record('notifications.test_sent', $this->me(), null, ['channel' => $d['channel'], 'ok' => $ok]);

        return back()->with($ok ? 'status' : 'error', __($ok ? 'admin.notifications.test_ok' : 'admin.notifications.test_failed'));
    }

    private function me(): StaffUser
    {
        /** @var StaffUser $me */
        $me = Auth::guard('staff')->user();

        return $me;
    }
}
