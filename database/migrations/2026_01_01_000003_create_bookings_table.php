<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trial_class_id')->constrained()->cascadeOnDelete();
            $table->enum('status', ['pending_payment', 'confirmed', 'payment_failed', 'cancelled'])
                  ->default('pending_payment');
            $table->dateTime('expires_at')->nullable();
            $table->timestamps();

            // Strict composite unique constraint: prevents duplicate bookings
            $table->unique(['student_id', 'trial_class_id'], 'unique_student_trial_class');
            $table->index(['trial_class_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};