<?php

namespace App\Domain\Content\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Content\Models\HelpArticle;
use App\Domain\Content\Models\LegalDocument;
use App\Domain\Content\Support\LegalPlaceholders;
use App\Domain\Staff\Models\StaffUser;
use RuntimeException;

/**
 * Loads the starter drafts shipped in database/data (owner request 2026-12-07, ADD-47): six legal documents in en/si/ta as
 * DRAFTS in the name of a staff member — a different publisher must still review and publish them — and help articles as
 * HIDDEN articles. Never publishes, never overwrites a draft or article that already exists unless asked to.
 */
class ContentDraftImporter
{
    public const REQUIRES_ACCEPTANCE = ['terms', 'privacy'];

    public function __construct(private readonly LegalService $legal, private readonly AuditLog $audit) {}

    /** @return array{title: array<string, string>, body: array<string, string>} */
    public static function readLegal(string $kind, ?string $dir = null): array
    {
        $dir ??= database_path('data/legal');
        $out = ['title' => [], 'body' => []];
        foreach (['en', 'si', 'ta'] as $l) {
            $path = "{$dir}/{$kind}.{$l}.txt";
            if (! is_file($path)) {
                throw new RuntimeException("Missing draft file {$path}");
            }
            $text = str_replace("\r\n", "\n", (string) file_get_contents($path));
            [$title, $body] = array_pad(explode("\n", $text, 2), 2, '');
            $out['title'][$l] = trim($title);
            $out['body'][$l] = trim($body);
        }

        return $out;
    }

    /** @return array{created: list<string>, skipped: list<string>, help_created: int, help_skipped: int} */
    public function import(StaffUser $drafter, bool $replaceDrafts = false): array
    {
        $r = ['created' => [], 'skipped' => [], 'help_created' => 0, 'help_skipped' => 0];
        foreach (LegalDocument::KINDS as $kind) {
            $doc = self::readLegal($kind);
            if (LegalPlaceholders::unknown(LegalPlaceholders::used([...$doc['title'], ...$doc['body']])) !== []) {
                throw new RuntimeException("Unknown placeholder in the {$kind} draft");
            }
            $hasDraft = LegalDocument::query()->where('kind', $kind)->where('status', 'draft')->exists();
            $hasPublished = LegalDocument::query()->where('kind', $kind)->where('status', 'published')->exists();
            // A published text or an existing draft is someone's work: keep it unless explicitly asked to replace the draft.
            if ($hasPublished || ($hasDraft && ! $replaceDrafts)) {
                $r['skipped'][] = $kind;

                continue;
            }
            $this->legal->saveDraft($drafter, $kind, $doc + ['requires_acceptance' => in_array($kind, self::REQUIRES_ACCEPTANCE, true),
                'change_note' => 'Starter draft (ADD-47) — must be reviewed by a lawyer and native speakers before publishing.']);
            $r['created'][] = $kind;
        }

        $articles = json_decode((string) file_get_contents(database_path('data/help/faq_v1.json')), true, 16, JSON_THROW_ON_ERROR);
        foreach ($articles as $a) {
            if (HelpArticle::query()->where('slug', $a['slug'])->exists()) {
                $r['help_skipped']++;

                continue;
            }
            $h = new HelpArticle;
            $h->forceFill(['slug' => $a['slug'], 'audience' => $a['audience'], 'title' => $a['title'], 'body' => $a['body'],
                'sort_order' => (int) $a['sort_order'], 'published' => false])->save();
            $r['help_created']++;
        }
        $this->audit->record('content.drafts_imported', $drafter, null, ['legal' => $r['created'], 'help' => $r['help_created']]);

        return $r;
    }
}
