<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financing_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('financing_id')->constrained()->restrictOnDelete();
            $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reversed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('payment_number', 40)->unique();
            $table->uuid('idempotency_key')->unique();
            $table->dateTime('paid_at');
            $table->decimal('amount', 14, 2);
            $table->string('payment_method', 30);
            $table->string('reference', 255)->nullable();
            $table->string('status', 20)->default('posted');
            $table->dateTime('reversed_at')->nullable();
            $table->text('reversal_reason')->nullable();
            $table->text('observations')->nullable();
            $table->timestamps();
            $table->index(['financing_id', 'paid_at']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financing_payments');
    }
};
