<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            // INV-YYYY-0001
            $table->string('invoice_number', 20)->unique();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            // draft, issued, cancelled. Only drafts are editable.
            $table->string('status', 15)->default('draft');
            // unpaid, partial, paid. "Overdue" is derived (balance > 0 and due_date < today).
            $table->string('payment_status', 15)->default('unpaid');
            $table->decimal('subtotal', 12, 2)->default(0);
            // none, fixed, percent
            $table->string('discount_type', 10)->default('none');
            $table->decimal('discount_value', 12, 2)->default(0);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            // Cached SUM(payments.amount); payments remain the source of truth.
            $table->decimal('amount_paid', 12, 2)->default(0);
            $table->text('billing_address');    // encrypted cast
            $table->date('issue_date')->nullable();
            $table->date('due_date')->nullable();
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('authorized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['status', 'payment_status']);
            $table->index('due_date');
            $table->index(['customer_id', 'status']);
            $table->index('order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
