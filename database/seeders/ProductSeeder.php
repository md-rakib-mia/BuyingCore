<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

class ProductSeeder extends Seeder
{
    /**
     * Twelve sample products. Prices are sample catalog values, not market prices.
     * A product whose SKU already exists (even soft-deleted) is skipped, so
     * re-seeding never reverts price or description edits.
     * No product images are bundled; the storefront shows a placeholder until
     * an image is uploaded from the admin panel.
     */
    public function run(): void
    {
        $categoryIds = Category::query()->pluck('id', 'slug');

        foreach ($this->products() as $row) {
            if (Product::withTrashed()->where('sku', $row['sku'])->exists()) {
                continue;
            }

            $categoryId = $categoryIds[$row['category']] ?? null;

            if ($categoryId === null) {
                throw new RuntimeException("Category '{$row['category']}' is missing. Run CategorySeeder first.");
            }

            Product::create([
                'category_id' => $categoryId,
                'sku' => $row['sku'],
                'name' => $row['name'],
                'slug' => Str::slug($row['name']),
                'description' => $row['description'],
                'unit_price' => $row['unit_price'],
                'original_price' => $row['original_price'],
                'badge' => $row['badge'],
                'colors' => $row['colors'],
                'sizes' => $row['sizes'],
                'is_active' => true,
                'is_made_to_order' => true,
            ]);
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function products(): array
    {
        $apparel = ['S', 'M', 'L', 'XL', 'XXL'];
        $shoes = ['39', '40', '41', '42', '43', '44'];
        $waist = ['28', '30', '32', '34', '36'];
        $oneSize = ['One Size'];

        return [
            [
                'sku' => 'SHT-001', 'category' => 'shirts', 'name' => 'Premium Shirt',
                'description' => 'Tailored cotton-blend shirt with a crisp collar, suited to office and formal wear.',
                'unit_price' => '3500.00', 'original_price' => null, 'badge' => 'new',
                'colors' => ['White', 'Sky Blue', 'Black'], 'sizes' => $apparel,
            ],
            [
                'sku' => 'SHT-002', 'category' => 'shirts', 'name' => 'Classic Oxford Shirt',
                'description' => 'Button-down oxford weave shirt for smart-casual use.',
                'unit_price' => '2800.00', 'original_price' => null, 'badge' => null,
                'colors' => ['White', 'Blue Stripe'], 'sizes' => $apparel,
            ],
            [
                'sku' => 'SHO-001', 'category' => 'footwear', 'name' => 'Running Shoes',
                'description' => 'Lightweight mesh running shoes with a cushioned sole.',
                'unit_price' => '2200.00', 'original_price' => null, 'badge' => 'hot',
                'colors' => ['Black', 'Grey', 'Red'], 'sizes' => $shoes,
            ],
            [
                'sku' => 'SHO-002', 'category' => 'footwear', 'name' => 'Canvas Sneakers',
                'description' => 'Everyday low-top canvas sneakers with a rubber sole.',
                'unit_price' => '1800.00', 'original_price' => null, 'badge' => null,
                'colors' => ['White', 'Navy'], 'sizes' => $shoes,
            ],
            [
                'sku' => 'JKT-001', 'category' => 'jackets', 'name' => 'Winter Jacket',
                'description' => 'Insulated winter jacket with a fleece-lined collar and zip pockets.',
                'unit_price' => '4000.00', 'original_price' => '4800.00', 'badge' => 'sale',
                'colors' => ['Black', 'Olive', 'Navy'], 'sizes' => $apparel,
            ],
            [
                'sku' => 'JKT-002', 'category' => 'jackets', 'name' => 'Lightweight Windbreaker',
                'description' => 'Packable water-resistant windbreaker for mild weather.',
                'unit_price' => '3200.00', 'original_price' => null, 'badge' => 'trending',
                'colors' => ['Navy', 'Grey'], 'sizes' => $apparel,
            ],
            [
                'sku' => 'HOD-001', 'category' => 'hoodies-sweatshirts', 'name' => 'Stylish Hoodie',
                'description' => 'Brushed-fleece pullover hoodie with a drawstring hood.',
                'unit_price' => '3000.00', 'original_price' => null, 'badge' => 'trending',
                'colors' => ['Black', 'Charcoal', 'Maroon'], 'sizes' => $apparel,
            ],
            [
                'sku' => 'HOD-002', 'category' => 'hoodies-sweatshirts', 'name' => 'Zip-Up Sweatshirt',
                'description' => 'Full-zip cotton sweatshirt with ribbed cuffs.',
                'unit_price' => '2600.00', 'original_price' => null, 'badge' => null,
                'colors' => ['Grey', 'Navy'], 'sizes' => $apparel,
            ],
            [
                'sku' => 'TRS-001', 'category' => 'trousers-denim', 'name' => 'Slim Fit Chinos',
                'description' => 'Stretch-cotton chinos with a slim cut.',
                'unit_price' => '2400.00', 'original_price' => null, 'badge' => null,
                'colors' => ['Khaki', 'Navy', 'Black'], 'sizes' => $waist,
            ],
            [
                'sku' => 'TRS-002', 'category' => 'trousers-denim', 'name' => 'Stretch Denim Jeans',
                'description' => 'Mid-rise stretch denim jeans with a straight leg.',
                'unit_price' => '2900.00', 'original_price' => null, 'badge' => 'new',
                'colors' => ['Indigo', 'Black'], 'sizes' => $waist,
            ],
            [
                'sku' => 'ACC-001', 'category' => 'accessories', 'name' => 'Knit Winter Cap',
                'description' => 'Soft acrylic knit cap with a folded cuff.',
                'unit_price' => '650.00', 'original_price' => null, 'badge' => null,
                'colors' => ['Black', 'Grey', 'Maroon'], 'sizes' => $oneSize,
            ],
            [
                'sku' => 'ACC-002', 'category' => 'accessories', 'name' => 'Canvas Tote Bag',
                'description' => 'Reusable heavy canvas tote with reinforced handles.',
                'unit_price' => '450.00', 'original_price' => '550.00', 'badge' => 'sale',
                'colors' => ['Natural', 'Black'], 'sizes' => $oneSize,
            ],
        ];
    }
}
