<?php

namespace Modules\Catalog\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Models\Category;

// Parity port of App\Services\General\CategoryService
// (legacy app/Services/General/CategoryService.php lines 11-108).
//
// Deviation S5 (docs/specs/catalog/tickets/K2-categories.md): the
// `withCount('products')`, the products eager-load, the `HasChannelFilter` usage
// and the pricing enrichment are stripped until K6. `pest_category` therefore
// orders by id like the default branch does.
class CategoryService
{
    private const ALLOWED_ORDER_DIRECTIONS = ['asc', 'desc'];

    public function paginate(Request $request)
    {
        $limit = $this->getLimit($request);
        $term = trim((string) $request->get('search', ''));
        $parent = $request->query('parent', false);
        $categoriesId = $request->query('categoriesId');
        $order = $this->resolveOrder($request);
        $query = Category::query()->active()->with('media');

        if (! empty($categoriesId)) {
            $ids = is_array($categoriesId) ? $categoriesId : explode(',', (string) $categoriesId);
            $ids = array_filter($ids, 'is_numeric');
            if (! empty($ids)) {
                $query->whereIn('id', $ids);
            }
        }

        if ($term !== '') {
            $query->where(function (Builder $builder) use ($term) {
                $this->applyTranslatableLike($builder, 'name', $term, app()->getLocale());
                $builder->orWhere(function (Builder $sub) use ($term) {
                    $this->applyTranslatableLike($sub, 'details', $term, app()->getLocale());
                });
            });
        }
        if ($parent) {
            $query->whereNull('parent_id');
        }

        $query->orderBy('id', $order);

        return $query->paginate($limit);
    }

    public function getBySlug($slug): ?Category
    {
        return Category::query()
            ->active()
            ->with([
                'children' => function ($query) {
                    // The legacy `active()` scope body, applied on the relation query.
                    $query->where('status', 1);
                },
            ])
            ->where('slug', $slug)
            ->first();
    }

    private function applyTranslatableLike(Builder $query, string $field, string $term, string $locale): void
    {
        $query->where(function ($q) use ($field, $term, $locale) {
            $q->where($field.'->'.$locale, 'like', "%$term%")
                ->orWhere($field, 'like', "%$term%");
        });
    }

    private function resolveOrder(Request $request): string
    {
        $order = strtolower(trim((string) $request->query('order', 'desc')));

        if ($order === '') {
            return 'desc';
        }

        if (! in_array($order, self::ALLOWED_ORDER_DIRECTIONS, true)) {
            throw ValidationException::withMessages([
                'order' => __('validation.in', ['attribute' => 'order']),
            ]);
        }

        return $order;
    }

    private function getLimit(Request $request): int
    {
        $limit = (int) $request->get('limit', 15);
        if ($limit <= 0) {
            return 15;
        }

        return min($limit, 100);
    }
}
