<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductRequest;
use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Services\AuditLogger;
use App\Services\InventoryService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Product::class);

        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'integer'],
            'active' => ['nullable', 'in:0,1'],
        ]);

        $products = Product::query()->withStock()->with('category:id,name')
            ->search($data['q'] ?? null)
            ->when($data['category'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
            ->when(isset($data['active']), fn ($q) => $q->where('is_active', (bool) $data['active']))
            ->orderBy('name')->paginate(15)->withQueryString();

        return view('admin.products.index', ['products' => $products, 'categories' => Category::query()->ordered()->get(), 'filters' => $data]);
    }

    public function create(): View
    {
        $this->authorize('create', Product::class);

        return view('admin.products.form', ['product' => new Product(['is_active' => true, 'is_made_to_order' => true]), 'categories' => Category::query()->ordered()->get(), 'badges' => Product::BADGES]);
    }

    public function store(ProductRequest $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validated();

        $product = new Product($this->attributes($data));
        $product->slug = $this->uniqueSlug($data['name']);

        if ($request->hasFile('image')) {
            $product->image_path = $this->storeImage($request);
        }

        $product->save();

        $audit->log('product.created', $product, ['sku' => $product->sku], $request->user());

        return redirect()->route('admin.products.index')->with('success', "Product {$product->name} created.");
    }

    public function edit(Product $product): View
    {
        $this->authorize('update', $product);

        return view('admin.products.form', ['product' => $product->loadSum('inventoryMovements as stock_on_hand', 'quantity'), 'categories' => Category::query()->ordered()->get(), 'badges' => Product::BADGES]);
    }

    public function update(ProductRequest $request, Product $product, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('update', $product);

        $data = $request->validated();
        $product->fill($this->attributes($data));

        if ($request->hasFile('image')) {
            $old = $product->image_path;
            $product->image_path = $this->storeImage($request);

            if ($old) {
                Storage::disk('public')->delete($old);
            }
        }

        $product->save();

        $audit->log('product.updated', $product, ['fields' => array_keys($product->getChanges())], $request->user());

        return redirect()->route('admin.products.index')->with('success', 'Product updated.');
    }

    /** Products that appear on orders are only deactivated (order snapshots keep their data); unused ones are removed. */
    public function destroy(Request $request, Product $product, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('delete', $product);

        if ($product->orderItems()->exists()) {
            $product->forceFill(['is_active' => false])->save();
            $audit->log('product.deactivated', $product, [], $request->user());

            return back()->with('success', 'This product is on existing orders, so it was deactivated instead of deleted.');
        }

        $product->delete();
        $audit->log('product.deleted', $product, [], $request->user());

        return redirect()->route('admin.products.index')->with('success', 'Product deleted.');
    }

    /** Manual stock correction for stock-only products (signed quantity, with a reason). */
    public function adjustStock(Request $request, Product $product, InventoryService $inventory, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('update', $product);

        $data = $request->validate([
            'quantity' => ['required', 'integer', 'not_in:0', 'between:-1000000,1000000'],
            'note' => ['required', 'string', 'min:3', 'max:200'],
        ]);

        if ($inventory->stockOnHand($product->id) + (int) $data['quantity'] < 0) {
            throw ValidationException::withMessages(['quantity' => 'Stock cannot go below zero.']);
        }

        $inventory->record($product->id, InventoryMovement::TYPE_ADJUSTMENT, (int) $data['quantity'], null, $data['note'], $request->user());
        $audit->log('product.stock_adjusted', $product, ['quantity' => (int) $data['quantity']], $request->user());

        return back()->with('success', 'Stock adjusted.');
    }

    /** @param  array<string, mixed>  $data */
    private function attributes(array $data): array
    {
        return [
            'category_id' => $data['category_id'],
            'sku' => $data['sku'],
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'unit_price' => Money::normalize($data['unit_price']),
            'original_price' => ! empty($data['original_price']) ? Money::normalize($data['original_price']) : null,
            'badge' => $data['badge'] ?? null,
            'colors' => ! empty($data['colors']) ? array_values($data['colors']) : null,
            'sizes' => ! empty($data['sizes']) ? array_values($data['sizes']) : null,
            'is_active' => (bool) ($data['is_active'] ?? false),
            'is_made_to_order' => (bool) ($data['is_made_to_order'] ?? false),
        ];
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'product';
        $slug = $base;
        $i = 2;

        while (Product::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    /** Random server-generated file name; the extension comes from the file's real MIME type, never the client's name. */
    private function storeImage(Request $request): string
    {
        return $request->file('image')->store('products', 'public');
    }
}
