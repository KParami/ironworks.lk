<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Audit\Models\AuditEvent;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Read-only audit trail viewer (SEC-07). Metadata is already redacted at write time. */
class AuditController extends Controller
{
    public function index(Request $request): View
    {
        $action = preg_replace('/[^a-z0-9_.]/', '', strtolower((string) $request->query('action', ''))) ?? '';
        $events = AuditEvent::query()
            ->when($action !== '', fn ($q) => $q->where('action', 'like', $action.'%'))
            ->orderByDesc('seq')->paginate(50)->withQueryString();

        return view('admin.audit.index', ['events' => $events, 'action' => $action]);
    }
}
