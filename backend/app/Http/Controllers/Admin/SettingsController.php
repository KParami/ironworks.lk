<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Config\Models\ConfigVersion;
use App\Domain\Config\Services\ConfigService;
use App\Domain\Config\Support\ConfigDefinition;
use App\Domain\Config\Support\ConfigRegistry;
use App\Domain\Staff\Models\StaffUser;
use App\Http\Controllers\Admin\Concerns\HandlesDomainErrors;
use App\Http\Controllers\Controller;
use App\Support\Api\DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Settings editor (ADM-UI04, CFG-07): typed fields, draft, diff, submit for approval, history, rollback. */
class SettingsController extends Controller
{
    use HandlesDomainErrors;

    public function __construct(private readonly ConfigService $config) {}

    public function index(): View
    {
        $active = $this->config->active();

        return view('admin.settings.index', [
            'active' => $active,
            'values' => $this->config->effectiveValues($active),
            'definitions' => ConfigRegistry::all(),
            'drafts' => ConfigVersion::query()->with('author')->whereIn('state', [ConfigVersion::DRAFT, ConfigVersion::PENDING])->latest()->get(),
            'history' => ConfigVersion::query()->with('author')->where('state', ConfigVersion::PUBLISHED)->orderByDesc('version')->limit(20)->get(),
            'me' => $this->me(),
        ]);
    }

    public function createDraft(Request $request): RedirectResponse
    {
        $from = $request->integer('from_version') ?: null;
        try {
            $draft = $this->config->createDraft($this->me(), $from);
        } catch (DomainException $e) {
            return back()->withErrors(['action' => __('errors.'.$e->errorCode)]);
        }

        return redirect()->route('admin.settings.draft', $draft->id);
    }

    public function showDraft(string $draftId): View
    {
        $draft = ConfigVersion::query()->with('author')->findOrFail($draftId);
        abort_if($draft->state === ConfigVersion::PUBLISHED, 404);

        return view('admin.settings.draft', [
            'draft' => $draft,
            'live' => $this->config->effectiveValues(),
            'definitions' => ConfigRegistry::all(),
            'changed' => $this->config->changedKeys($draft),
            'editable' => $draft->state === ConfigVersion::DRAFT && $draft->created_by_staff_id === $this->me()->id,
        ]);
    }

    public function updateDraft(Request $request, string $draftId): RedirectResponse
    {
        $draft = ConfigVersion::query()->findOrFail($draftId);
        $input = [];
        foreach (ConfigRegistry::all() as $key => $def) {
            $field = str_replace('.', '__', $key);
            if (! $request->has($field)) {
                continue;
            }
            $raw = $request->input($field);
            $input[$key] = match ($def->type) {
                ConfigDefinition::BOOL => $raw === '1',
                ConfigDefinition::INT => is_string($raw) && preg_match('/^-?\d{1,9}$/', $raw) === 1 ? (int) $raw : $raw,
                ConfigDefinition::LOCALIZED => is_array($raw) ? array_map(fn ($v) => (string) $v, $raw) : $raw,
                ConfigDefinition::MODULE => is_array($raw) ? [
                    'customer' => ($raw['customer'] ?? '0') === '1',
                    'provider' => ($raw['provider'] ?? '0') === '1',
                    'min_app_version' => (string) ($raw['min_app_version'] ?? ''),
                ] : $raw,
                default => is_string($raw) ? $raw : '',
            };
        }
        try {
            $errors = $this->config->updateDraft($this->me(), $draft, $input);
        } catch (DomainException $e) {
            return back()->withErrors(['action' => __('errors.'.$e->errorCode)]);
        }
        if ($errors !== []) {
            $messages = [];
            foreach ($errors as $key => $code) {
                $messages[str_replace('.', '__', $key)] = __('admin.config.invalid_'.$code);
            }

            return back()->withInput()->withErrors($messages);
        }

        return back()->with('status', __('admin.config.saved'));
    }

    public function submit(Request $request, string $draftId): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'effective_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ]);
        $draft = ConfigVersion::query()->findOrFail($draftId);
        // The form shows Sri Lanka time; stored and compared in UTC.
        $when = ! empty($data['effective_at']) ? Carbon::createFromFormat('Y-m-d\TH:i', $data['effective_at'], (string) config('ironworks.display_timezone'))->utc() : null;

        return $this->attempt(fn () => $this->config->submit($this->me(), $draft, $data['reason'], $when), __('admin.proposal_sent'));
    }

    public function discard(string $draftId): RedirectResponse
    {
        $draft = ConfigVersion::query()->findOrFail($draftId);
        try {
            $this->config->discard($this->me(), $draft);
        } catch (DomainException $e) {
            return back()->withErrors(['action' => __('errors.'.$e->errorCode)]);
        }

        return redirect()->route('admin.settings.index')->with('status', __('admin.cancelled'));
    }

    private function me(): StaffUser
    {
        /** @var StaffUser $me */
        $me = Auth::guard('staff')->user();

        return $me;
    }
}
