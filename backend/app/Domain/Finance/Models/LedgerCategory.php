<?php

namespace App\Domain\Finance\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $code
 * @property string $kind
 * @property array{en: string, si: string, ta: string} $name
 * @property bool $active
 */
class LedgerCategory extends Model
{
    use HasUuids;

    protected $fillable = ['code', 'kind', 'name', 'active'];

    protected function casts(): array
    {
        return ['name' => 'array', 'active' => 'boolean'];
    }

    public function label(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return $this->name[$locale] ?? $this->name['en'] ?? $this->code;
    }
}
