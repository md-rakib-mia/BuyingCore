<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Time & Action milestones of an order: planned date, and the date it was actually done.
        Schema::create('ta_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->date('planned_date');
            $table->date('completed_on')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            // Who is chased about it. Empty = the order's creator, else every Owner Admin.
            $table->foreignId('responsible_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes', 255)->nullable();
            // Last day an alert mentioned this milestone (stops the same alert repeating every day).
            $table->date('last_alerted_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['order_id', 'planned_date']);
            $table->index(['completed_on', 'planned_date']);
            $table->index('responsible_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ta_milestones');
    }
};
