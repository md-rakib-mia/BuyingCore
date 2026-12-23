<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class CatalogController extends Controller
{
    private const SORTS = [
        'newest' => ['id', 'desc'],
        'price_asc' => ['unit_price', 'asc'],
        'price_desc' => ['unit_price', 'desc'],
        'name' => ['name', 'asc'],
    ];

    public function index(Request $request): View
    {
        $validator = Validator::make($request->query(), [
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:100'],
            'badge' => ['nullable', 'string', 'in:'.implode(',', Product::BADGES)],
            'sort' => ['nullable', 'string', 'in:'.implode(',', array_keys(self::SORTS))],
        ]);

        $data = $validator->fails() ? [] : $validator->validated();
        [$column, $direction] = self::SORTS[$data['sort'] ?? 'newest'];

        $categories = Category::query()->active()->ordered()->get(['id', 'name', 'slug']);
        $activeCategoryIds = $categories->pluck('id');

        $selectedCategory = isset($data['category'])
            ? $categories->firstWhere('slug', $data['category'])
            : null;

        $productsQuery = Product::query()
            ->listed()
            ->withStock()
            ->with('category:id,name,slug')
            ->search($data['q'] ?? null)
            ->when($data['badge'] ?? null, fn ($q, $badge) => $q->where('badge', $badge));

        // Direct category_id filter avoids two correlated EXISTS subqueries and uses the FK index.
        if (isset($data['category'])) {
            if ($selectedCategory === null) {
                $productsQuery->whereRaw('1 = 0');
            } else {
                $productsQuery->where('category_id', $selectedCategory->id);
            }
        } else {
            $productsQuery->whereIn('category_id', $activeCategoryIds);
        }

        $products = $productsQuery
            ->orderBy($column, $direction)
            ->paginate(12)
            ->withQueryString();

        $payload = [
            'products' => $products,
            'categories' => $categories,
            'filters' => $data,
            'badges' => Product::BADGES,
            'selectedCategory' => $selectedCategory,
        ];

        // Return only the product grid section on AJAX sidebar/pagination clicks (no full page reload).
        if ($request->ajax() || $request->header('X-Catalog-Partial') === '1') {
            return view('catalog._results', $payload);
        }

        return view('catalog.index', $payload);
    }

    public function show(string $slug): View
    {
        $product = Product::query()
            ->listed()
            ->withStock()
            ->with('category:id,name,slug')
            ->whereHas('category', fn ($q) => $q->active())
            ->where('slug', $slug)
            ->firstOrFail();

        $related = Product::query()
            ->listed()
            ->withStock()
            ->with('category:id,name,slug')
            ->where('category_id', $product->category_id)
            ->whereKeyNot($product->id)
            ->limit(4)
            ->get();

        return view('catalog.show', [
            'product' => $product,
            'moq' => Setting::moq(),
            'related' => $related,
        ]);
    }
}