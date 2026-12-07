<?php

namespace App\Domain\Catalog\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $code
 * @property string|null $parent_id
 * @property string $level
 * @property int $sort_order
 * @property array<string, string> $title
 * @property array<string, list<string>> $synonyms
 * @property string $module
 * @property string $role
 * @property string $verification_level
 * @property list<string> $alert_tags
 * @property bool $enabled
 * @property bool $titles_edited
 * @property bool $titles_reviewed
 */
class Category extends Model
{
    use HasUuids;

    public const MODULES = ['service_request', 'materials', 'labour', 'rental', 'property'];

    protected $guarded = ['*'];

    protected $casts = ['title' => 'array', 'synonyms' => 'array', 'alert_tags' => 'array', 'enabled' => 'boolean',
        'titles_edited' => 'boolean', 'titles_reviewed' => 'boolean', 'sort_order' => 'integer'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order');
    }

    /** Title in the reader's language; English when that language is still empty. */
    public function label(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $t = $this->title[$locale] ?? '';

        return $t !== '' ? $t : ($this->title['en'] ?? $this->code);
    }

    /** @return array<string, mixed> */
    public function toPublic(string $locale): array
    {
        return ['code' => $this->code, 'title' => $this->label($locale), 'module' => $this->module];
    }
}
