<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            // BC-YYYY-00001. The unique index is the final guard against duplicates.
            $table->string('order_number', 20)->unique();
            // Orders with a customer cannot outlive a hard delete of that customer.
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            // Snapshot of what the customer entered at submission time.
            $table->string('customer_name', 120);
            $table->text('delivery_address');      // encrypted cast
            $table->text('contact_number');        // encrypted cast
            $table->char('contact_index', 64)->nullable()->index(); // HMAC blind index
            $table->date('requested_date');
            // placed, in_production, ready, dispatched, delivered, cancelled
            $table->string('status', 20)->default('placed');
            $table->text('notes')->nullable();
            $table->timestamp('placed_at');
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            // The factory that makes this order (a supplier of type "factory"). Optional.
            $table->foreignId('factory_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['customer_id', 'status']);
            $table->index(['status', 'placed_at']);
            $table->index('requested_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
