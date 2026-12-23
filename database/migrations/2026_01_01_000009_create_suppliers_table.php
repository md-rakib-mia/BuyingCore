<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Created before orders because an order can be assigned to a factory.
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('contact_person', 120)->nullable();
            $table->string('email', 150)->nullable();
            $table->text('phone')->nullable();    // encrypted cast
            $table->text('address')->nullable();  // encrypted cast
            $table->string('payment_terms', 120)->nullable();
            $table->text('notes')->nullable();    // encrypted cast
            // material (fabric/trims/packaging vendor) or factory (makes the garments)
            $table->string('type', 10)->default('material');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};
