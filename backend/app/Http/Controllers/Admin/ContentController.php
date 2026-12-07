<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Config\Services\ConfigService;
use App\Domain\Content\Models\HelpArticle;
use App\Domain\Content\Models\LegalDocument;
use App\Domain\Content\Models\PolicyAcceptance;
use App\Domain\Content\Services\LegalService;
use App\Domain\Content\Support\LegalPlaceholders;
use App\Http\Controllers\Admin\Concerns\HandlesDomainErrors;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Legal documents (maker-checker, frozen once published) and help articles (FAQ) in en/si/ta (IW-028/047). */
class ContentController extends Controller
{
    use HandlesDomainErrors;

    public function legal(): View
    {
        $docs = LegalDocument::query()->orderBy('kind')->orderByDesc('version')->get()->groupBy('kind');

        return view('admin.content.legal', ['docs' => $docs, 'kinds' => LegalDocument::KINDS, 'me' => Auth::guard('staff')->user(),
            'accepted' => PolicyAcceptance::query()->selectRaw('document_id, count(*) AS n')->groupBy('document_id')->pluck('n', 'document_id')]);
    }

    public function editLegal(string $kind, ConfigService $config): View
    {
        abort_unless(in_array($kind, LegalDocument::KINDS, true), 404);
        $draft = LegalDocument::query()->where('kind', $kind)->where('status', 'draft')->first();
        $current = LegalDocument::query()->where('kind', $kind)->where('status', 'published')->first();
        $used = $draft === null ? [] : LegalPlaceholders::used([...array_values($draft->title), ...array_values($draft->body)]);

        return view('admin.content.legal-edit', ['kind' => $kind, 'draft' => $draft, 'current' => $current, 'me' => Auth::guard('staff')->user(),
            'placeholderList' => implode(' ', array_map(fn (string $k) => '{'.'{'.$k.'}'.'}', LegalPlaceholders::KEYS)), 'unknown' => LegalPlaceholders::unknown($used),
            'missing' => LegalPlaceholders::missing($used, $config->effectiveValues())]);
    }

    public function saveLegal(Request $request, string $kind, LegalService $legal): RedirectResponse
    {
        $data = $request->validate([
            'title.en' => ['required', 'string', 'max:120'], 'title.si' => ['nullable', 'string', 'max:120'], 'title.ta' => ['nullable', 'string', 'max:120'],
            'body.en' => ['required', 'string', 'max:60000'], 'body.si' => ['nullable', 'string', 'max:60000'], 'body.ta' => ['nullable', 'string', 'max:60000'],
            'requires_acceptance' => ['required', 'boolean'], 'change_note' => ['nullable', 'string', 'max:500'],
        ]);
        $l = fn (string $f) => ['en' => trim((string) ($data[$f]['en'] ?? '')), 'si' => trim((string) ($data[$f]['si'] ?? '')), 'ta' => trim((string) ($data[$f]['ta'] ?? ''))];

        return $this->attempt(fn () => $legal->saveDraft(Auth::guard('staff')->user(), $kind, ['title' => $l('title'), 'body' => $l('body'),
            'requires_acceptance' => (bool) $data['requires_acceptance'], 'change_note' => $data['change_note'] ?? null]), __('admin.content.draft_saved'));
    }

    public function publishLegal(string $documentId, LegalService $legal): RedirectResponse
    {
        return $this->attempt(fn () => $legal->publish(Auth::guard('staff')->user(), $documentId), __('admin.content.published'));
    }

    public function help(): View
    {
        return view('admin.content.help', ['articles' => HelpArticle::query()->orderBy('sort_order')->get(), 'me' => Auth::guard('staff')->user()]);
    }

    public function saveHelp(Request $request, AuditLog $audit, ?string $articleId = null): RedirectResponse
    {
        $a = $articleId === null ? new HelpArticle : (HelpArticle::query()->find($articleId) ?? abort(404));
        $data = $request->validate([
            'slug' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9][a-z0-9-]*$/', 'unique:help_articles,slug'.($a->exists ? ','.$a->id : '')],
            'audience' => ['required', 'in:all,customer,provider'],
            'title.en' => ['required', 'string', 'max:160', 'not_regex:/[<>]/'], 'title.si' => ['nullable', 'string', 'max:160', 'not_regex:/[<>]/'], 'title.ta' => ['nullable', 'string', 'max:160', 'not_regex:/[<>]/'],
            'body.en' => ['required', 'string', 'max:8000'], 'body.si' => ['nullable', 'string', 'max:8000'], 'body.ta' => ['nullable', 'string', 'max:8000'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:999'], 'published' => ['required', 'boolean'],
        ]);
        $l = fn (string $f) => ['en' => trim((string) ($data[$f]['en'] ?? '')), 'si' => trim((string) ($data[$f]['si'] ?? '')), 'ta' => trim((string) ($data[$f]['ta'] ?? ''))];
        $a->forceFill(['slug' => $data['slug'], 'audience' => $data['audience'], 'title' => $l('title'), 'body' => $l('body'),
            'sort_order' => (int) $data['sort_order'], 'published' => (bool) $data['published']])->save();
        $audit->record('help.saved', Auth::guard('staff')->user(), $a, ['slug' => $a->slug, 'published' => $a->published]);

        return back()->with('status', __('admin.content.help_saved'));
    }
}
