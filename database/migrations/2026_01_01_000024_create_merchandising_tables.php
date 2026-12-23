<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A buyer's request: "can you make these garments?". Starts the merchandising flow.
        Schema::create('enquiries', function (Blueprint $table) {
            $table->id();
            $table->string('enquiry_number', 20)->unique();           // ENQ-YYYY-0001
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->string('title', 150);
            $table->text('description')->nullable();                  // encrypted cast
            $table->date('target_date')->nullable();
            // new, in_review, quoted, accepted, converted, closed
            $table->string('status', 15)->default('new');
            // portal (customer typed it) or staff (entered on the buyer's behalf)
            $table->string('source', 10)->default('portal');
            $table->string('closed_reason', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('customer_id');
        });

        // A garment design inside an enquiry.
        Schema::create('styles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enquiry_id')->constrained()->restrictOnDelete();
            $table->string('name', 150);
            $table->string('garment_type', 20);
            $table->text('description')->nullable();
            $table->string('fabric', 200)->nullable();
            $table->string('colors', 200)->nullable();
            $table->string('size_range', 100)->nullable();
            $table->unsignedInteger('quantity');
            $table->decimal('target_price', 12, 2)->nullable();       // buyer's target per piece
            $table->timestamps();

            $table->index('enquiry_id');
        });

        // Internal cost sheet, one per style. Never shown to the buyer.
        Schema::create('costings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('style_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete(); // factory
            $table->decimal('margin_percent', 5, 2)->default(0);
            $table->decimal('cost_per_piece', 12, 2)->default(0);
            $table->decimal('price_per_piece', 12, 2)->default(0);
            $table->text('notes')->nullable();                        // encrypted cast
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('costing_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('costing_id')->constrained()->cascadeOnDelete();
            // fabric, trims, accessories, packaging, cm, testing, freight, other
            $table->string('category', 15);
            $table->string('description', 150);
            $table->decimal('cost_per_piece', 12, 2);
            $table->timestamps();

            $table->index('costing_id');
        });

        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->string('quotation_number', 20)->unique();         // QT-YYYY-0001
            $table->foreignId('enquiry_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            // draft, sent, accepted, rejected
            $table->string('status', 10)->default('draft');
            $table->date('valid_until');
            $table->decimal('total', 12, 2)->default(0);
            $table->text('notes')->nullable();                        // encrypted cast
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            // customer (clicked in the portal) or staff (recorded a decision made by email or phone)
            $table->string('decision_source', 10)->nullable();
            $table->string('decision_note', 255)->nullable();
            // Set when the quotation was turned into an order. One quotation, at most one order.
            $table->foreignId('order_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'valid_until']);
            $table->index('enquiry_id');
            $table->index('customer_id');
        });

        Schema::create('quotation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('style_id')->constrained()->restrictOnDelete();
            $table->string('description', 200);
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 12, 2);
            $table->decimal('line_total', 12, 2);
            $table->timestamps();

            $table->index('quotation_id');
        });

        Schema::create('samples', function (Blueprint $table) {
            $table->id();
            $table->foreignId('style_id')->constrained()->restrictOnDelete();
            // proto, fit, pre_production, shipment
            $table->string('sample_type', 15);
            // requested, in_development, sent, approved, rejected
            $table->string('status', 15)->default('requested');
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete(); // factory making it
            $table->date('due_date')->nullable();
            $table->date('sent_on')->nullable();
            $table->date('decided_on')->nullable();
            $table->text('comments')->nullable();                     // encrypted cast, internal
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['style_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('samples');
        Schema::dropIfExists('quotation_items');
        Schema::dropIfExists('quotations');
        Schema::dropIfExists('costing_items');
        Schema::dropIfExists('costings');
        Schema::dropIfExists('styles');
        Schema::dropIfExists('enquiries');
    }
};
