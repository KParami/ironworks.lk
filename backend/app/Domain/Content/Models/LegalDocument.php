<?php

namespace App\Domain\Content\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $kind
 * @property int $version
 * @property array<string, string> $title
 * @property array<string, string> $body
 * @property bool $requires_acceptance
 * @property string $status
 * @property string|null $change_note
 * @property string|null $drafted_by_staff_id
 * @property Carbon|null $published_at
 */
class LegalDocument extends Model
{
    use HasUuids;

    public const KINDS = ['terms', 'privacy', 'community', 'ads', 'refunds', 'cookies', 'lease_terms'];

    /** Kinds accepted inside a specific transaction (e.g. a lease), never shown as a sitewide "please accept" prompt. */
    public const TRANSACTIONAL = ['lease_terms'];

    protected $guarded = ['*'];

    protected $attributes = ['status' => 'draft'];

    protected $casts = ['title' => 'array', 'body' => 'array', 'requires_acceptance' => 'boolean', 'published_at' => 'datetime', 'version' => 'integer'];

    public function text(string $field, string $locale): string
    {
        $v = $this->{$field}[$locale] ?? '';

        return $v !== '' ? $v : ($this->{$field}['en'] ?? '');
    }

    /** @return array<string, mixed> */
    public function toPublic(string $locale, bool $withBody = true): array
    {
        return ['kind' => $this->kind, 'version' => $this->version, 'title' => $this->text('title', $locale),
            'requires_acceptance' => $this->requires_acceptance, 'published_at' => $this->published_at?->utc()->toIso8601ZuluString(),
            'translated' => ($this->body[$locale] ?? '') !== ''] + ($withBody ? ['body' => $this->text('body', $locale)] : []);
    }
}
