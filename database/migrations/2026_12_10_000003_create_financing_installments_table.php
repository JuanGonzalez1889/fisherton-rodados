<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financing_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('financing_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('number');
            $table->date('due_date');
            $table->decimal('amount', 14, 2);
            $table->decimal('capital_amount', 14, 2)->nullable();
            $table->decimal('interest_amount', 14, 2)->nullable();
            $table->text('observations')->nullable();
            $table->timestamps();
            $table->unique(['financing_id', 'number']);
            $table->index(['due_date', 'financing_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financing_installments');
    }
};
