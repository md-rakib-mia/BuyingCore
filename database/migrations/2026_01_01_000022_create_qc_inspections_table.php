<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qc_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained('order_items')->nullOnDelete();
            // inline, final, pre_shipment
            $table->string('inspection_type', 20);
            $table->date('inspected_on');
            $table->unsignedInteger('lot_size');
            $table->unsignedInteger('sample_size');
            $table->unsignedInteger('critical_defects')->default(0);
            $table->unsignedInteger('major_defects')->default(0);
            $table->unsignedInteger('minor_defects')->default(0);
            // passed, failed, hold
            $table->string('result', 10);
            $table->text('remarks')->nullable();  // encrypted cast
            $table->foreignId('inspector_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['order_id', 'inspected_on']);
            $table->index('result');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qc_inspections');
    }
};
