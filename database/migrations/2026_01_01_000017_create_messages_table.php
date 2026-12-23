<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One thread per customer: every message carries the customer's id.
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('from_customer');
            $table->text('body');               // encrypted cast
            // Set when the recipient (admin team or customer) has read it.
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'id']);
            $table->index(['customer_id', 'from_customer', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
