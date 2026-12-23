<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Set only for role "supplier": the supplier whose purchase orders this login may see.
            $table->foreignId('supplier_id')->nullable()->after('role')->constrained('suppliers')->restrictOnDelete();
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->date('promised_date')->nullable()->after('expected_date');
            $table->timestamp('supplier_confirmed_at')->nullable()->after('promised_date');
            $table->foreignId('supplier_confirmed_by')->nullable()->after('supplier_confirmed_at')->constrained('users')->nullOnDelete();
        });

        Schema::create('materials', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 120);
            $table->string('category', 20);
            $table->string('unit', 10);
            // Quantities are whole thousandths of the unit (1.250 kg is stored as 1250): no floating point anywhere.
            $table->unsignedBigInteger('reorder_level_milli')->default(0);
            $table->bigInteger('on_hand_milli')->default(0);   // always equals the sum of the movements; changed only under a row lock
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('category');
        });

        Schema::create('material_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_id')->constrained('materials')->restrictOnDelete();
            $table->string('type', 12);                        // receipt, issue, adjustment
            $table->bigInteger('quantity_milli');              // positive adds stock, negative removes it
            $table->foreignId('purchase_order_id')->nullable()->constrained('purchase_orders')->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->date('moved_on');
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['material_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('material_movements');
        Schema::dropIfExists('materials');

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_confirmed_by');
            $table->dropColumn(['promised_date', 'supplier_confirmed_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_id');
        });
    }
};
