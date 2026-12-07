<?php

namespace App\Domain\Content\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $slug
 * @property string $audience
 * @property array<string, string> $title
 * @property array<string, string> $body
 * @property int $sort_order
 * @property bool $published
 */
class HelpArticle extends Model
{
    use HasUuids;

    protected $guarded = ['*'];

    protected $casts = ['title' => 'array', 'body' => 'array', 'published' => 'boolean', 'sort_order' => 'integer'];

    /** @return array<string, mixed> */
    public function toPublic(string $locale): array
    {
        $t = fn (string $f) => ($this->{$f}[$locale] ?? '') !== '' ? $this->{$f}[$locale] : ($this->{$f}['en'] ?? '');

        return ['slug' => $this->slug, 'audience' => $this->audience, 'title' => $t('title'), 'body' => $t('body')];
    }
}
