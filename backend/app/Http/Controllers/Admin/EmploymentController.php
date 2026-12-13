<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Employment\Models\JobVacancy;
use App\Domain\Employment\Services\EmploymentService;
use App\Http\Controllers\Admin\Concerns\HandlesDomainErrors;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Vacancy oversight (IW-094, WORK5-04): list by status, pause with a note (misleading jobs, fees, discrimination) or release. No applications or CV data are shown. */
class EmploymentController extends Controller
{
    use HandlesDomainErrors;

    public const STATUSES = ['published', 'paused', 'draft', 'closed', 'expired'];

    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : 'published';

        return view('admin.employment.index', [
            'status' => $status, 'me' => Auth::guard('staff')->user(),
            'page' => JobVacancy::query()->where('status', $status)->latest('updated_at')->paginate(30)->withQueryString(),
            'counts' => JobVacancy::query()->selectRaw('status, count(*) AS n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function moderate(Request $request, string $vacancyId, EmploymentService $jobs): RedirectResponse
    {
        $d = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        return $this->attempt(fn () => $jobs->moderate(Auth::guard('staff')->user(), $vacancyId, $d['note'] ?? null), __('admin.property.done'));
    }
}
