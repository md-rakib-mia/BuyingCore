<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            // Pathao, Steadfast, RedX, Own Delivery (stored only; no courier API integration).
            $table->string('courier', 30);
            // Unique when present (multiple NULLs are allowed).
            $table->string('tracking_code', 60)->nullable()->unique();
            $table->string('challan_number', 20)->unique();
            // Total of the delivery_items quantities (kept consistent by the application).
            $table->unsignedInteger('delivery_quantity');
            $table->date('dispatch_date')->nullable();
            $table->date('expected_delivery_date')->nullable();
            $table->date('actual_delivery_date')->nullable();
            $table->text('delivery_address');   // encrypted cast
            $table->text('contact_number');     // encrypted cast
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            // pending_dispatch, in_transit, out_for_delivery, delivered, delayed
            $table->string('status', 20)->default('pending_dispatch');
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['order_id', 'status']);
            $table->index('status');
        });

        // Item-level allocation of each (possibly partial) delivery.
        Schema::create('delivery_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->timestamps();

            $table->unique(['delivery_id', 'order_item_id']);
            $table->index('order_item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_items');
        Schema::dropIfExists('deliveries');
    }
};
