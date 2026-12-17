<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('financing_installments')
            ->join('financings', 'financings.id', '=', 'financing_installments.financing_id')
            ->whereNull('financing_installments.interest_rate')
            ->whereNotNull('financings.interest_rate')
            ->update([
                'financing_installments.interest_rate' => DB::raw('financings.interest_rate'),
            ]);
    }

    public function down(): void
    {
        DB::table('financing_installments')
            ->join('financings', 'financings.id', '=', 'financing_installments.financing_id')
            ->whereColumn('financing_installments.interest_rate', 'financings.interest_rate')
            ->update([
                'financing_installments.interest_rate' => null,
            ]);
    }
};
