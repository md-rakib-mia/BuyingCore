<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            // A reversal is a new, negative payment row that points at the payment it cancels.
            // Unique: a payment can be reversed only once. The original row is never changed.
            $table->foreignId('reverses_payment_id')->nullable()->unique()->after('invoice_id')
                ->constrained('payments')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reverses_payment_id');
        });
    }
};
