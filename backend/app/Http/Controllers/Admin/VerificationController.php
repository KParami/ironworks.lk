<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Staff\Models\StaffUser;
use App\Domain\Verification\Models\VerificationCase;
use App\Domain\Verification\Services\VerificationService;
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

/**
 * Verification queue and case page (FR-ID-05/06, TRUST5-04). verification.review only.
 * Documents open only for the reviewer holding the case while it is under review; every view is audited.
 */
class VerificationController extends Controller
{
    use HandlesDomainErrors;

    public function index(Request $request): View
    {
        $view = in_array($request->query('view'), ['waiting', 'mine', 'decided'], true) ? $request->query('view') : 'waiting';
        $q = VerificationCase::query()->with(['actor.organization', 'actor.user.profile', 'assignee'])->withCount('documents');
        match ($view) {
            'mine' => $q->whereIn('status', ['under_review', 'more_info'])->where('assigned_staff_id', $this->me()->id)->orderBy('submitted_at'),
            'decided' => $q->whereIn('status', ['approved', 'rejected', 'suspended'])->latest('updated_at'),
            default => $q->where('status', 'submitted')->orderBy('submitted_at'),
        };

        return view('admin.verification.index', ['cases' => $q->paginate(30)->withQueryString(), 'view' => $view]);
    }

    public function show(string $caseId): View
    {
        $case = VerificationCase::query()->with(['actor.organization', 'actor.user.profile', 'assignee', 'documents.file'])->find($caseId) ?? abort(404);

        return view('admin.verification.show', ['case' => $case, 'me' => $this->me()]);
    }

    public function take(string $caseId, VerificationService $v): RedirectResponse
    {
        return $this->attempt(fn () => $v->take($this->me(), $caseId), __('admin.verification.taken'));
    }

    public function decide(Request $request, string $caseId, VerificationService $v): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'more_info', 'reject'])],
            'scope' => ['array'],
            'scope.*' => ['string', Rule::in(VerificationCase::SCOPES)],
            'message' => [Rule::requiredIf(fn () => $request->input('decision') !== 'approve'), 'nullable', 'string', 'min:10', 'max:1000'],
            'staff_note' => ['nullable', 'string', 'max:1000'],
        ]);
        $me = $this->me();

        return $this->attempt(fn () => match ($data['decision']) {
            'approve' => $v->approve($me, $caseId, $data['scope'] ?? [], $data['message'] ?? null, $data['staff_note'] ?? null),
            'more_info' => $v->requestMoreInfo($me, $caseId, (string) $data['message']),
            'reject' => $v->reject($me, $caseId, (string) $data['message'], $data['staff_note'] ?? null),
        }, __('admin.verification.decided_'.$data['decision']));
    }

    public function suspend(Request $request, string $caseId, VerificationService $v): RedirectResponse
    {
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']])['reason'];

        return $this->attempt(fn () => $v->suspend($this->me(), $caseId, $reason), __('admin.verification.suspended'));
    }

    /** Case-bound viewer: streamed inline, never cached, never a public link. */
    public function document(string $caseId, string $documentId, VerificationService $v): Response
    {
        try {
            $file = $v->documentForReviewer($this->me(), $caseId, $documentId);
        } catch (DomainException $e) {
            abort($e->status === 404 ? 404 : ($e->status === 409 ? 409 : 403));
        }
        $disk = Storage::disk((string) config('ironworks.files.disk'));

        return response()->stream(function () use ($disk, $file) {
            echo $disk->get((string) $file->storage_key);
        }, 200, [
            'Content-Type' => $file->mime,
            'Content-Disposition' => 'inline; filename="document"',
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
