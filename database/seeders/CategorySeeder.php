<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    /** Six sample categories. Existing categories are left untouched. */
    public function run(): void
    {
        $categories = [
            ['slug' => 'shirts', 'name' => 'Shirts', 'description' => 'Formal and casual shirts for bulk orders.'],
            ['slug' => 'footwear', 'name' => 'Footwear', 'description' => 'Sports and everyday shoes.'],
            ['slug' => 'jackets', 'name' => 'Jackets', 'description' => 'Winter and lightweight outerwear.'],
            ['slug' => 'hoodies-sweatshirts', 'name' => 'Hoodies & Sweatshirts', 'description' => 'Knitwear and casual tops.'],
            ['slug' => 'trousers-denim', 'name' => 'Trousers & Denim', 'description' => 'Chinos, jeans, and trousers.'],
            ['slug' => 'accessories', 'name' => 'Accessories', 'description' => 'Caps, bags, and add-ons.'],
        ];

        foreach ($categories as $index => $category) {
            Category::firstOrCreate(
                ['slug' => $category['slug']],
                [
                    'name' => $category['name'],
                    'description' => $category['description'],
                    'is_active' => true,
                    'sort_order' => $index + 1,
                ]
            );
        }
    }
}
