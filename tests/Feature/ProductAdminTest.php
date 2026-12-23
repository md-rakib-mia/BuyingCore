<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Services\InventoryService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Product and category administration, image upload hardening and the stock ledger.
 * Image tests need the PHP GD extension (UploadedFile::fake()->image()).
 */
class ProductAdminTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function payload(array $overrides = []): array
    {
        return array_replace([
            'category_id' => Category::factory()->create()->id,
            'sku' => 'SKU-'.fake()->unique()->numerify('####'),
            'name' => 'Test Hoodie',
            'unit_price' => '3000.00',
            'is_active' => '1',
        ], $overrides);
    }

    // ----- Create / validate -----

    public function test_an_admin_can_create_a_product_and_the_action_is_audited(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.products.store'), $this->payload(['sku' => 'HOOD-1']))
            ->assertRedirect(route('admin.products.index'));

        $product = Product::query()->where('sku', 'HOOD-1')->firstOrFail();
        $this->assertSame('3000.00', (string) $product->unit_price);
        $this->assertNotEmpty($product->slug);
        $this->assertDatabaseHas('activity_logs', ['action' => 'product.created']);
    }

    public function test_prices_must_be_plain_decimals_with_at_most_two_places(): void
    {
        $this->actingAs($this->admin());

        foreach (['3,500', '35.001', '-5', 'abc', '1e3', ''] as $bad) {
            $this->post(route('admin.products.store'), $this->payload(['unit_price' => $bad]))
                ->assertSessionHasErrors('unit_price');
        }

        $this->assertDatabaseCount('products', 0);
    }

    public function test_the_sku_must_be_unique_and_safe(): void
    {
        $this->product(['sku' => 'TAKEN-1']);
        $this->actingAs($this->admin());

        $this->post(route('admin.products.store'), $this->payload(['sku' => 'TAKEN-1']))->assertSessionHasErrors('sku');
        $this->post(route('admin.products.store'), $this->payload(['sku' => 'bad sku!']))->assertSessionHasErrors('sku');
    }

    public function test_staff_need_the_products_permission(): void
    {
        $this->actingAs($this->staff(['orders']))
            ->post(route('admin.products.store'), $this->payload())
            ->assertForbidden();

        $this->actingAs($this->staff(['products']))
            ->post(route('admin.products.store'), $this->payload())
            ->assertRedirect();
    }

    // ----- Image upload -----

    public function test_a_valid_image_is_stored_under_a_random_name(): void
    {
        $file = UploadedFile::fake()->image('my holiday photo.jpg', 800, 600);

        $this->actingAs($this->admin())
            ->post(route('admin.products.store'), $this->payload(['sku' => 'IMG-1', 'image' => $file]))
            ->assertSessionHasNoErrors();

        $path = Product::query()->where('sku', 'IMG-1')->firstOrFail()->image_path;

        $this->assertStringStartsWith('products/', $path);
        $this->assertStringNotContainsString('holiday', $path);
        Storage::disk('public')->assertExists($path);
    }

    public function test_svg_html_php_and_disguised_files_are_rejected(): void
    {
        $this->actingAs($this->admin());

        $bad = [
            'svg' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            'php disguised as jpg' => UploadedFile::fake()->createWithContent('shell.jpg', '<?php echo "owned"; ?>'),
            'html disguised as png' => UploadedFile::fake()->createWithContent('page.png', '<html><script>alert(1)</script></html>'),
            'plain php' => UploadedFile::fake()->createWithContent('shell.php', '<?php echo 1;'),
            'gif' => UploadedFile::fake()->image('anim.gif', 50, 50),
        ];

        foreach ($bad as $file) {
            $response = $this->post(route('admin.products.store'), $this->payload(['image' => $file]));
            $response->assertSessionHasErrors('image');
        }

        $this->assertDatabaseCount('products', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_oversized_files_and_huge_dimensions_are_rejected(): void
    {
        $this->actingAs($this->admin());

        $this->post(route('admin.products.store'), $this->payload(['image' => UploadedFile::fake()->image('big.jpg', 600, 600)->size(3000)]))
            ->assertSessionHasErrors('image');

        $this->post(route('admin.products.store'), $this->payload(['image' => UploadedFile::fake()->image('wide.png', 7000, 10)]))
            ->assertSessionHasErrors('image');
    }

    public function test_replacing_an_image_removes_the_old_file(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.products.store'), $this->payload(['sku' => 'IMG-2', 'image' => UploadedFile::fake()->image('a.jpg', 100, 100)]));
        $product = Product::query()->where('sku', 'IMG-2')->firstOrFail();
        $old = $product->image_path;

        $this->put(route('admin.products.update', $product), $this->payload([
            'category_id' => $product->category_id,
            'sku' => 'IMG-2',
            'image' => UploadedFile::fake()->image('b.png', 100, 100),
        ]))->assertSessionHasNoErrors();

        Storage::disk('public')->assertMissing($old);
        Storage::disk('public')->assertExists($product->fresh()->image_path);
    }

    // ----- Delete rules -----

    public function test_a_product_on_an_order_is_deactivated_not_deleted(): void
    {
        $order = $this->placeOrder();
        $product = $order->items()->firstOrFail()->product;

        $this->actingAs($this->admin())->delete(route('admin.products.destroy', $product));

        $this->assertDatabaseHas('products', ['id' => $product->id, 'is_active' => false, 'deleted_at' => null]);
    }

    public function test_an_unused_product_can_be_deleted(): void
    {
        $product = $this->product();

        $this->actingAs($this->admin())->delete(route('admin.products.destroy', $product));

        $this->assertSoftDeleted('products', ['id' => $product->id]);
    }

    public function test_a_category_with_products_is_deactivated_not_deleted(): void
    {
        $product = $this->product();

        $this->actingAs($this->admin())->delete(route('admin.categories.destroy', $product->category_id));

        $this->assertDatabaseHas('categories', ['id' => $product->category_id, 'is_active' => false]);
    }

    // ----- Stock ledger -----

    public function test_a_stock_adjustment_is_a_signed_ledger_row_with_a_reason(): void
    {
        $product = $this->product();
        $this->actingAs($this->admin());

        $this->post(route('admin.products.stock', $product), ['quantity' => 50, 'note' => 'Opening count'])->assertSessionHasNoErrors();
        $this->post(route('admin.products.stock', $product), ['quantity' => -20, 'note' => 'Damaged goods'])->assertSessionHasNoErrors();

        $this->assertSame(30, app(InventoryService::class)->stockOnHand($product->id));
        $this->assertSame(2, InventoryMovement::query()->where('product_id', $product->id)->count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'product.stock_adjusted']);
    }

    public function test_stock_cannot_go_below_zero_and_a_zero_or_unexplained_change_is_rejected(): void
    {
        $product = $this->product();
        $this->actingAs($this->admin());

        $this->post(route('admin.products.stock', $product), ['quantity' => -1, 'note' => 'Too many'])->assertSessionHasErrors('quantity');
        $this->post(route('admin.products.stock', $product), ['quantity' => 0, 'note' => 'Nothing'])->assertSessionHasErrors('quantity');
        $this->post(route('admin.products.stock', $product), ['quantity' => 5, 'note' => ''])->assertSessionHasErrors('note');

        $this->assertSame(0, InventoryMovement::query()->count());
    }

    public function test_the_audit_page_is_read_only(): void
    {
        $this->actingAs($this->owner())->get(route('admin.audit.index'))->assertOk();

        $this->put(route('admin.audit.index'))->assertStatus(405);
        $this->delete(route('admin.audit.index'))->assertStatus(405);
    }
}
