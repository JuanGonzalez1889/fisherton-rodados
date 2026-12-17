<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financing_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('financing_payment_id')->constrained()->restrictOnDelete();
            $table->foreignId('financing_installment_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->timestamps();
            $table->unique(['financing_payment_id', 'financing_installment_id'], 'payment_installment_allocation_unique');
            $table->index('financing_installment_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financing_payment_allocations');
    }
};
