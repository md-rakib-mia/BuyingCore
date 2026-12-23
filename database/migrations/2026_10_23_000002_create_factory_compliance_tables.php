<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->unsignedInteger('lines_count')->nullable()->after('payment_terms');
            $table->unsignedInteger('workers_count')->nullable()->after('lines_count');
            $table->unsignedInteger('daily_capacity_pcs')->nullable()->after('workers_count');
        });

        Schema::create('factory_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->string('type', 60);
            $table->string('reference', 80);
            $table->date('issued_on')->nullable();
            $table->date('expires_on');
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['supplier_id', 'type', 'reference']);
            $table->index('expires_on');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('factory_certificates');
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn(['lines_count', 'workers_count', 'daily_capacity_pcs']);
        });
    }
};
