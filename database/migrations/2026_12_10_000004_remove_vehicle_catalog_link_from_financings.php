<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('financings') || ! Schema::hasColumn('financings', 'vehicle_id')) {
            return;
        }

        if (Schema::hasTable('vehicles')) {
            DB::table('financings')
                ->whereNotNull('vehicle_id')
                ->orderBy('id')
                ->chunkById(100, function ($financings): void {
                    foreach ($financings as $financing) {
                        $vehicle = DB::table('vehicles')->where('id', $financing->vehicle_id)->first();

                        if (! $vehicle) {
                            continue;
                        }

                        $updates = [];
                        foreach ([
                            'vehicle_brand' => 'brand',
                            'vehicle_model' => 'model',
                            'vehicle_year' => 'year',
                            'vehicle_operation_value' => 'price',
                        ] as $financingColumn => $vehicleColumn) {
                            if (blank($financing->{$financingColumn}) && isset($vehicle->{$vehicleColumn})) {
                                $updates[$financingColumn] = $vehicle->{$vehicleColumn};
                            }
                        }

                        if ($updates !== []) {
                            DB::table('financings')->where('id', $financing->id)->update($updates);
                        }
                    }
                });
        }

        Schema::table('financings', function (Blueprint $table): void {
            $table->dropForeign(['vehicle_id']);
            $table->dropColumn('vehicle_id');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('financings') && ! Schema::hasColumn('financings', 'vehicle_id')) {
            Schema::table('financings', function (Blueprint $table): void {
                $table->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete();
            });
        }
    }
};
