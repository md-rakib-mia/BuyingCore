<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Operating expenses. A wrong entry is voided (with a reason), never edited or deleted.
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->date('expense_date');
            // office, transport, production, salary, utility, other
            $table->string('category', 20);
            $table->decimal('amount', 12, 2);
            $table->string('method', 10);
            $table->string('reference_number', 80)->nullable();
            $table->string('description', 255);
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['expense_date', 'category']);
            $table->index('order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
