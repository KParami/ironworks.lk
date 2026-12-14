<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Config\Models\ConfigVersion;
use App\Domain\Config\Services\ConfigService;
use App\Domain\Config\Support\ConfigDefinition;
use App\Domain\Config\Support\ConfigRegistry;
use App\Domain\Config\Support\HomeSections;
use App\Domain\Staff\Models\StaffUser;
use App\Http\Controllers\Admin\Concerns\HandlesDomainErrors;
use App\Http\Controllers\Controller;
use App\Support\Api\DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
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
                ConfigDefinition::THEME => is_array($raw) ? array_map(fn ($set) => is_array($set) ? array_map(fn ($c) => strtoupper((string) $c), $set) : $set, $raw) : $raw,
                ConfigDefinition::HOME => $this->homeFromForm($raw),
                ConfigDefinition::DISTRICTS, ConfigDefinition::KINDS => is_array($raw) ? array_values(array_filter($raw, fn ($c) => is_string($c) && $c !== '')) : $raw,
                ConfigDefinition::MODULE => is_array($raw) ? [
                    'customer' => ($raw['customer'] ?? '0') === '1',
                    'provider' => ($raw['provider'] ?? '0') === '1',
                    'min_app_version' => (string) ($raw['min_app_version'] ?? ''),
                ] : $raw,
                default => is_string($raw) ? $raw : '',
            };
        }
        $input = $this->applyHomeOperation((string) $request->input('op', ''), $input);
        try {
            $errors = $this->config->updateDraft($this->me(), $draft, $input);
        } catch (DomainException $e) {
            return back()->withErrors(['action' => __('errors.'.$e->errorCode)]);
        }
        if ($errors !== []) {
            $messages = [];
            foreach ($errors as $key => $code) {
                [$code, $detail] = array_pad(explode('|', $code, 2), 2, '');
                $messages[str_replace('.', '__', $key)] = __('admin.config.invalid_'.$code, ['detail' => $detail]);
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

    /**
     * Turns the posted section rows of one home layout into typed values (form strings → bool/int/ISO date).
     *
     * @return list<array<string, mixed>>|mixed
     */
    private function homeFromForm(mixed $raw): mixed
    {
        if (! is_array($raw)) {
            return $raw;
        }
        $tz = (string) config('ironworks.display_timezone');
        $date = fn ($v) => is_string($v) && $v !== '' && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $v) === 1
            ? Carbon::createFromFormat('Y-m-d\TH:i', $v, $tz)->utc()->toIso8601ZuluString() : (($v === '' || $v === null) ? null : $v);
        $out = [];
        foreach (array_values($raw) as $row) {
            if (! is_array($row)) {
                return $raw;
            }
            $section = [
                'id' => (string) ($row['id'] ?? ''), 'type' => (string) ($row['type'] ?? ''),
                'enabled' => ($row['enabled'] ?? '0') === '1',
                'title' => is_array($row['title'] ?? null) ? array_map(fn ($v) => (string) $v, $row['title']) : null,
                'start_at' => $date($row['start_at'] ?? null), 'end_at' => $date($row['end_at'] ?? null),
            ];
            foreach (['body'] as $k) {
                if (is_array($row[$k] ?? null)) {
                    $section[$k] = array_map(fn ($v) => (string) $v, $row[$k]);
                }
            }
            foreach (['style', 'kind'] as $k) {
                if (isset($row[$k])) {
                    $section[$k] = (string) $row[$k];
                }
            }
            if (array_key_exists('action', $row)) {
                $section['action'] = $row['action'] === '' ? null : (string) $row['action'];
            }
            if (isset($row['actions'])) {
                $section['actions'] = array_values(array_filter((array) $row['actions'], fn ($a) => is_string($a) && $a !== ''));
            }
            foreach (['max', 'limit'] as $k) {
                if (isset($row[$k])) {
                    $section[$k] = is_string($row[$k]) && preg_match('/^\d{1,3}$/', $row[$k]) === 1 ? (int) $row[$k] : $row[$k];
                }
            }
            $out[] = $section;
        }

        return $out;
    }

    /**
     * Add / move / delete a section (buttons on the draft page; no JavaScript under the admin CSP).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function applyHomeOperation(string $op, array $input): array
    {
        if (preg_match('/^(add|up|down|delete):(home\.(?:customer|provider)):([a-z_]+|\d+)$/', $op, $m) !== 1) {
            return $input;
        }
        [, $action, $key, $arg] = $m;
        $list = is_array($input[$key] ?? null) ? array_values($input[$key]) : [];
        $empty = ['en' => '', 'si' => '', 'ta' => ''];
        if ($action === 'add' && in_array($arg, HomeSections::TYPES, true)) {
            $new = ['id' => $arg.'-'.strtolower(Str::random(5)), 'type' => $arg, 'enabled' => false, 'title' => $empty, 'start_at' => null, 'end_at' => null];
            $new += match ($arg) {
                'announcement' => ['body' => $empty, 'style' => 'info'],
                'text' => ['body' => $empty],
                'banner' => ['body' => $empty, 'action' => null],
                'quick_actions' => ['actions' => ['support']],
                'category_grid' => ['max' => 8],
                default => ['kind' => 'providers', 'limit' => 6],
            };
            $list[] = $new;
        } elseif (ctype_digit($arg) && isset($list[(int) $arg])) {
            $i = (int) $arg;
            $j = $action === 'up' ? $i - 1 : ($action === 'down' ? $i + 1 : null);
            if ($action === 'delete') {
                array_splice($list, $i, 1);
            } elseif ($j !== null && isset($list[$j])) {
                [$list[$i], $list[$j]] = [$list[$j], $list[$i]];
            }
        }
        $input[$key] = $list;

        return $input;
    }

    private function me(): StaffUser
    {
        /** @var StaffUser $me */
        $me = Auth::guard('staff')->user();

        return $me;
    }
}
