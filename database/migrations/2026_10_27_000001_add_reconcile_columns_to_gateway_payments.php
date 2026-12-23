<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gateway_payments', function (Blueprint $table) {
            $table->unsignedTinyInteger('reconcile_checks')->default(0)->after('note');
            $table->timestamp('last_checked_at')->nullable()->after('reconcile_checks');
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('gateway_payments', function (Blueprint $table) {
            $table->dropIndex(['status', 'created_at']);
            $table->dropColumn(['reconcile_checks', 'last_checked_at']);
        });
    }
};
