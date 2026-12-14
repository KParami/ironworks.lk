<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Staff\Support\StaffPermission;
use App\Http\Controllers\Admin\Concerns\HandlesDomainErrors;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Service categories (IW-024): titles and search words in en/si/ta, on/off, translation review, display order (IW-107). Codes never change. */
class CategoryController extends Controller
{
    use HandlesDomainErrors;

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $families = Category::query()->where('level', 'family')->orderBy('sort_order')
            ->with(['children' => fn ($c) => $c->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('code', 'ilike', "%{$q}%")
                ->orWhereRaw('title::text ILIKE ?', ['%'.addcslashes($q, '%_\\').'%'])))])->get();

        return view('admin.categories.index', ['families' => $families, 'q' => $q,
            'toReview' => Category::query()->where('titles_reviewed', false)->count(),
            'canOrder' => Auth::guard('staff')->user()?->hasPermission(StaffPermission::ContentPublish) ?? false]);
    }

    public function edit(string $categoryId): View
    {
        return view('admin.categories.edit', ['c' => Category::query()->with('parent')->find($categoryId) ?? abort(404), 'me' => Auth::guard('staff')->user()]);
    }

    public function update(Request $request, string $categoryId, CategoryService $categories): RedirectResponse
    {
        $c = Category::query()->find($categoryId) ?? abort(404);
        $data = $request->validate([
            'title.en' => ['required', 'string', 'min:2', 'max:120', 'not_regex:/[<>]/'],
            'title.si' => ['nullable', 'string', 'max:120', 'not_regex:/[<>]/'],
            'title.ta' => ['nullable', 'string', 'max:120', 'not_regex:/[<>]/'],
            'synonyms.*' => ['nullable', 'string', 'max:500', 'not_regex:/[<>]/'],
            'enabled' => ['required', 'boolean'],
            'titles_reviewed' => ['required', 'boolean'],
        ]);
        $title = [];
        $syn = [];
        foreach (['en', 'si', 'ta'] as $l) {
            $title[$l] = trim((string) ($data['title'][$l] ?? ''));
            $syn[$l] = array_values(array_unique(array_filter(array_map(fn ($w) => mb_substr(trim($w), 0, 40), explode(',', (string) ($data['synonyms'][$l] ?? ''))))));
        }

        return $this->attempt(fn () => $categories->update(Auth::guard('staff')->user(), $c, [
            'title' => $title, 'synonyms' => $syn, 'enabled' => (bool) $data['enabled'], 'titles_reviewed' => (bool) $data['titles_reviewed'],
        ]), __('admin.categories.saved'));
    }

    public function move(string $categoryId, string $direction, CategoryService $categories): RedirectResponse
    {
        $c = Category::query()->find($categoryId) ?? abort(404);

        return $this->attempt(fn () => $categories->move(Auth::guard('staff')->user(), $c, $direction), __('admin.categories.moved'));
    }
}
