
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('otp_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 30)->default('email_verification');

            // Hash of the six-digit code. The plain code is never stored.
            $table->string('code_hash');

            $table->unsignedTinyInteger('attempts')->default(0);

            // DATETIME avoids implicit TIMESTAMP defaults on older MariaDB.
            $table->dateTime('last_sent_at');
            $table->dateTime('expires_at');

            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'purpose']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('otp_codes');
    }
};
