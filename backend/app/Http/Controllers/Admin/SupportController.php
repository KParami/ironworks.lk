<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffPermission;
use App\Domain\Support\Models\SupportTicket;
use App\Domain\Support\Services\SupportService;
use App\Http\Controllers\Admin\Concerns\HandlesDomainErrors;
use App\Http\Controllers\Controller;
use App\Support\Api\DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Support queue and ticket page (BOP-03). support.cases only. Masked phone; no tokens, no private chats. */
class SupportController extends Controller
{
    use HandlesDomainErrors;

    private const VIEWS = ['unassigned', 'mine', 'waiting_user', 'escalated', 'late', 'resolved'];

    public function index(Request $request): View
    {
        $view = in_array($request->query('view'), self::VIEWS, true) ? $request->query('view') : 'unassigned';
        $q = SupportTicket::query()->with('assignee');
        match ($view) {
            'mine' => $q->open()->where('assigned_staff_id', $this->me()->id)->orderBy('first_response_due_at'),
            'waiting_user' => $q->where('status', 'pending_user')->latest('last_activity_at'),
            'escalated' => $q->open()->where('escalated', true)->orderBy('resolution_due_at'),
            'late' => $q->open()->where(fn ($w) => $w->where(fn ($a) => $a->whereNull('first_response_at')->where('first_response_due_at', '<', now()))
                ->orWhere('resolution_due_at', '<', now()))->orderBy('first_response_due_at'),
            'resolved' => $q->whereIn('status', ['resolved', 'closed'])->latest('resolved_at'),
            default => $q->where('status', 'open')->whereNull('assigned_staff_id')->orderBy('first_response_due_at'),
        };
        $stats = [
            'open' => SupportTicket::query()->open()->count(),
            'rated' => (float) SupportTicket::query()->whereNotNull('csat_score')->where('resolved_at', '>', now()->subDays(30))->avg('csat_score'),
        ];

        return view('admin.support.index', ['tickets' => $q->paginate(30)->withQueryString(), 'view' => $view, 'stats' => $stats]);
    }

    public function show(string $ticketId, SupportService $support): View
    {
        $ticket = SupportTicket::query()->with(['user.profile', 'assignee', 'messages.attachments.file', 'messages.staffAuthor'])->find($ticketId) ?? abort(404);
        $staff = StaffUser::query()->where('status', 'active')->orderBy('name')->get()->filter(fn (StaffUser $s) => $s->hasPermission(StaffPermission::SupportCases))->values();

        return view('admin.support.show', ['ticket' => $ticket, 'me' => $this->me(), 'staff' => $staff]);
    }

    public function take(string $ticketId, SupportService $support): RedirectResponse
    {
        return $this->attempt(fn () => $support->take($this->me(), $ticketId), __('admin.support.taken'));
    }

    public function assign(Request $request, string $ticketId, SupportService $support): RedirectResponse
    {
        $to = StaffUser::query()->find((string) $request->validate(['staff_id' => ['required', 'uuid']])['staff_id']) ?? abort(422);

        return $this->attempt(fn () => $support->assign($this->me(), $ticketId, $to), __('admin.support.assigned'));
    }

    public function reply(Request $request, string $ticketId, SupportService $support): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:5000'],
            'action' => ['required', Rule::in(['reply', 'resolve', 'note'])],
        ]);

        return $this->attempt(fn () => $support->staffReply($this->me(), $ticketId, $data['body'], $data['action'] === 'note', $data['action'] === 'resolve'), __('admin.support.sent_'.$data['action']));
    }

    public function priority(Request $request, string $ticketId, SupportService $support): RedirectResponse
    {
        $p = (string) $request->validate(['priority' => ['required', Rule::in(SupportTicket::PRIORITIES)]])['priority'];

        return $this->attempt(fn () => $support->setPriority($this->me(), $ticketId, $p), __('admin.support.priority_changed'));
    }

    public function escalate(Request $request, string $ticketId, SupportService $support): RedirectResponse
    {
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']])['reason'];

        return $this->attempt(fn () => $support->escalate($this->me(), $ticketId, $reason), __('admin.support.escalated'));
    }

    public function attachment(string $ticketId, string $attachmentId, SupportService $support): Response
    {
        try {
            $file = $support->attachmentForStaff($this->me(), $ticketId, $attachmentId);
        } catch (DomainException $e) {
            abort($e->status === 404 ? 404 : ($e->status === 409 ? 409 : 403));
        }
        $disk = Storage::disk((string) config('ironworks.files.disk'));

        return response()->stream(function () use ($disk, $file) {
            echo $disk->get((string) $file->storage_key);
        }, 200, [
            'Content-Type' => $file->mime,
            'Content-Disposition' => 'inline; filename="attachment"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    private function me(): StaffUser
    {
        /** @var StaffUser $me */
        $me = Auth::guard('staff')->user();

        return $me;
    }
}
