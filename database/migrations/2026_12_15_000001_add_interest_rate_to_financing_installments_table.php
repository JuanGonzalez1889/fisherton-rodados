<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financing_installments', function (Blueprint $table) {
            $table->decimal('interest_rate', 8, 4)->nullable()->after('interest_amount');
        });
    }

    public function down(): void
    {
        Schema::table('financing_installments', function (Blueprint $table) {
            $table->dropColumn('interest_rate');
        });
    }
};
