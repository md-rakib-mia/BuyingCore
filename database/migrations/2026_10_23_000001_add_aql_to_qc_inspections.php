<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An AQL inspection keeps the plan it was judged against, so a later change to the tables never rewrites history.
        Schema::table('qc_inspections', function (Blueprint $table) {
            $table->decimal('aql_major', 3, 1)->nullable()->after('result');
            $table->decimal('aql_minor', 3, 1)->nullable()->after('aql_major');
            $table->unsignedInteger('accept_major')->nullable()->after('aql_minor');   // reject number is accept + 1
            $table->unsignedInteger('accept_minor')->nullable()->after('accept_major');
            $table->char('code_letter', 1)->nullable()->after('accept_minor');
        });

        Schema::create('qc_defects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('qc_inspection_id')->constrained('qc_inspections')->cascadeOnDelete();
            $table->string('severity', 10);          // critical, major, minor
            $table->string('description', 120);
            $table->unsignedInteger('quantity');
            $table->timestamps();

            $table->index('qc_inspection_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qc_defects');

        Schema::table('qc_inspections', function (Blueprint $table) {
            $table->dropColumn(['aql_major', 'aql_minor', 'accept_major', 'accept_minor', 'code_letter']);
        });
    }
};
