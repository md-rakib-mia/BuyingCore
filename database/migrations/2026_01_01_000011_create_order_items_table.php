<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            // Snapshots: later product edits must not change agreed order terms.
            $table->string('sku', 50);
            $table->string('product_name', 150);
            $table->decimal('unit_price', 12, 2);
            $table->unsignedInteger('quantity');
            $table->string('variant', 100)->nullable();
            $table->string('color', 50)->nullable();
            // e.g. {"M": 40, "L": 60}. Must sum to quantity (validated in the application).
            $table->json('size_breakdown')->nullable();
            $table->text('specifications')->nullable();
            $table->timestamps();

            $table->index('order_id');
            $table->index('product_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
