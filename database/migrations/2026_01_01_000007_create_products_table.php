<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            // A category with products cannot be deleted.
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('sku', 50)->unique();
            $table->string('name', 150)->index();
            $table->string('slug', 170)->unique();
            $table->text('description')->nullable();
            $table->string('image_path')->nullable();
            $table->decimal('unit_price', 12, 2);
            $table->decimal('original_price', 12, 2)->nullable();
            // new, sale, hot, trending (validated in the application)
            $table->string('badge', 20)->nullable();
            $table->json('colors')->nullable();
            $table->json('sizes')->nullable();
            $table->boolean('is_active')->default(true);
            // false for buyer-specific styles created from an accepted quotation: orderable, never shown in the public catalogue.
            $table->boolean('is_listed')->default(true);
            // Made-to-order products can be ordered without stock on hand.
            $table->boolean('is_made_to_order')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'category_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
