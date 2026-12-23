<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One export shipment = one commercial invoice + one packing list, shipped against an L/C.
        Schema::create('export_shipments', function (Blueprint $table) {
            $table->id();
            $table->string('shipment_number', 20)->unique();            // SHP-2026-0001
            $table->foreignId('export_lc_id')->constrained('export_lcs')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->string('status', 10)->default('draft');            // draft, issued, shipped, cancelled
            $table->string('status_reason', 255)->nullable();

            // Commercial invoice. The number is allocated when the invoice is issued.
            $table->string('invoice_number', 20)->nullable()->unique(); // CI-2026-0001
            $table->date('invoice_date')->nullable();
            $table->string('buyer_po_number', 60)->nullable();

            // Parties (copied onto the shipment so a later edit of the profile cannot change an issued document).
            $table->string('exporter_name', 150);
            $table->string('exporter_address', 255);
            $table->string('erc_number', 40)->nullable();
            $table->string('consignee_name', 150);
            $table->string('consignee_address', 255);
            $table->string('notify_party', 255)->nullable();

            // Route and terms.
            $table->string('country_of_destination', 80);
            $table->string('port_of_loading', 100);
            $table->string('port_of_discharge', 100);
            $table->string('incoterm', 3)->default('FOB');            // FOB, FCA, CFR, CIF
            $table->string('freight_term', 10)->default('prepaid');   // prepaid, collect

            // Money, in the L/C currency. Totals are computed by the service, never typed.
            $table->char('currency', 3);
            $table->decimal('exchange_rate', 10, 4)->nullable();       // BDT per 1 unit of currency, snapshot for the BDT equivalent
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('freight_amount', 12, 2)->default(0);
            $table->decimal('insurance_amount', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);

            // Shipping details, filled in after the invoice is issued.
            $table->string('booking_number', 40)->nullable();
            $table->string('vessel', 100)->nullable();
            $table->string('voyage', 40)->nullable();
            $table->string('exp_number', 40)->nullable();              // assigned by the authorised dealer bank
            $table->date('exp_date')->nullable();
            $table->string('ad_bank', 150)->nullable();
            $table->string('bl_number', 40)->nullable();               // issued by the shipping line
            $table->date('bl_date')->nullable();                       // shipped-on-board date
            $table->string('marks_and_numbers', 200)->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['export_lc_id', 'status']);
            $table->index('customer_id');
            $table->index(['status', 'created_at']);
        });

        Schema::create('export_shipment_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('export_shipment_id')->constrained('export_shipments')->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->string('style_no', 40);
            $table->string('description', 200);
            $table->string('color', 40)->default('');
            $table->string('hs_code', 15)->nullable();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 12, 2);
            $table->decimal('amount', 12, 2);
            $table->timestamps();

            $table->unique(['export_shipment_id', 'style_no', 'color']);
        });

        Schema::create('export_packing_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('export_shipment_id')->constrained('export_shipments')->cascadeOnDelete();
            $table->unsignedSmallInteger('row_no');
            $table->unsignedInteger('carton_from');
            $table->unsignedInteger('carton_to');
            $table->string('style_no', 40);
            $table->string('color', 40)->default('');
            $table->json('sizes')->nullable();                         // {"S":5,"M":10,...} per carton
            $table->unsignedInteger('pcs_per_carton');
            $table->unsignedInteger('net_g_per_carton');               // grams, so no floating point
            $table->unsignedInteger('gross_g_per_carton');
            $table->unsignedSmallInteger('length_cm');
            $table->unsignedSmallInteger('width_cm');
            $table->unsignedSmallInteger('height_cm');
            $table->timestamps();

            $table->index('export_shipment_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('export_packing_rows');
        Schema::dropIfExists('export_shipment_lines');
        Schema::dropIfExists('export_shipments');
    }
};
