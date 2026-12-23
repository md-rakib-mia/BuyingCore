<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The buyer's Master L/C (or a sales contract) that export shipments are shipped against.
        Schema::create('export_lcs', function (Blueprint $table) {
            $table->id();
            $table->string('lc_number', 40)->unique();                 // given by the issuing bank
            $table->string('kind', 15)->default('master_lc');         // master_lc, sales_contract
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->string('issuing_bank', 150);
            $table->string('advising_bank', 150)->nullable();
            $table->char('currency', 3);
            $table->decimal('amount', 12, 2);
            $table->decimal('tolerance_percent', 4, 2)->default(0);   // amount may be exceeded by this much
            $table->date('issue_date');
            $table->date('latest_shipment_date');
            $table->date('expiry_date');
            $table->string('payment_terms', 10)->default('at_sight'); // at_sight, usance
            $table->unsignedSmallInteger('usance_days')->nullable();
            $table->string('status', 10)->default('open');            // open, closed, cancelled
            $table->string('status_reason', 255)->nullable();
            $table->text('notes')->nullable();                         // encrypted cast
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'latest_shipment_date']);
            $table->index('customer_id');
        });

        // Back-to-Back L/C opened against a Master L/C to buy fabric, trims or yarn.
        Schema::create('back_to_back_lcs', function (Blueprint $table) {
            $table->id();
            $table->string('lc_number', 40)->unique();
            $table->foreignId('export_lc_id')->constrained('export_lcs')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->string('purpose', 10)->default('fabric');         // fabric, yarn, trims, other
            $table->string('issuing_bank', 150);
            $table->char('currency', 3);                               // always the Master L/C currency
            $table->decimal('amount', 12, 2);
            $table->date('issue_date');
            $table->date('expiry_date');
            $table->date('maturity_date')->nullable();                 // when payment to the supplier falls due
            $table->string('status', 10)->default('open');            // open, settled, cancelled
            $table->date('settled_on')->nullable();
            $table->string('status_reason', 255)->nullable();
            $table->text('notes')->nullable();                         // encrypted cast
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['export_lc_id', 'status']);
            $table->index('supplier_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('back_to_back_lcs');
        Schema::dropIfExists('export_lcs');
    }
};
