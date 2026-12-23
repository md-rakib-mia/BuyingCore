<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bill of materials of a style: material per piece, wastage and unit price. The cost is computed, never stored.
        Schema::create('style_bom_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('style_id')->constrained()->cascadeOnDelete();
            $table->string('category', 15);
            $table->string('description', 150);
            $table->string('unit', 10);
            $table->decimal('consumption', 10, 4);          // units of material per finished piece
            $table->decimal('wastage_percent', 5, 2)->default(0);
            $table->decimal('unit_price', 12, 4);           // BDT per unit; trims can cost fractions of a taka
            $table->timestamps();

            $table->index('style_id');
        });

        // Tech pack and other files of a style. Stored on the private disk; downloads go through the controller.
        Schema::create('style_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('style_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 15);
            $table->string('original_name', 150);
            $table->string('stored_path', 200)->unique();
            $table->string('mime', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('style_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('style_files');
        Schema::dropIfExists('style_bom_lines');
    }
};
