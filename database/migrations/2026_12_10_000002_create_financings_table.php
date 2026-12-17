<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financings', function (Blueprint $table) {
            $table->id();
            $table->string('operation_number', 40)->unique();
            $table->foreignId('finance_client_id')->constrained('finance_clients')->restrictOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('granted_at');
            $table->string('concept')->nullable();
            $table->char('currency', 3)->default('ARS');
            $table->decimal('principal_amount', 14, 2);
            $table->decimal('down_payment_amount', 14, 2)->default(0);
            $table->decimal('financed_amount', 14, 2);
            $table->string('interest_type', 30)->nullable();
            $table->decimal('interest_rate', 8, 4)->nullable();
            $table->string('payment_frequency', 20);
            $table->decimal('installment_amount', 14, 2)->nullable();
            $table->date('first_due_date')->nullable();
            $table->date('estimated_end_date')->nullable();
            $table->decimal('agreed_total', 14, 2)->nullable();
            $table->string('status', 20)->default('draft');
            $table->text('observations')->nullable();

            $table->string('vehicle_brand')->nullable();
            $table->string('vehicle_model')->nullable();
            $table->unsignedSmallInteger('vehicle_year')->nullable();
            $table->string('vehicle_domain', 20)->nullable();
            $table->decimal('vehicle_operation_value', 14, 2)->nullable();

            $table->string('trade_in_brand')->nullable();
            $table->string('trade_in_model')->nullable();
            $table->unsignedSmallInteger('trade_in_year')->nullable();
            $table->string('trade_in_domain', 20)->nullable();
            $table->decimal('trade_in_value', 14, 2)->nullable();
            $table->decimal('trade_in_registration_debt', 14, 2)->nullable();
            $table->decimal('trade_in_fines_debt', 14, 2)->nullable();
            $table->decimal('trade_in_other_debts', 14, 2)->nullable();
            $table->text('trade_in_observations')->nullable();

            $table->timestamps();
            $table->index(['status', 'granted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financings');
    }
};
