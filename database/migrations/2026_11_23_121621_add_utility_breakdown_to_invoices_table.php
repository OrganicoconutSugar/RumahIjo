<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->unsignedInteger('rent_amount')->nullable()->after('amount');
            $table->unsignedInteger('water_amount')->default(0)->after('rent_amount');
            $table->decimal('water_usage_m3', 8, 2)->nullable()->after('water_amount');
            $table->unsignedInteger('electricity_amount')->default(0)->after('water_usage_m3');
            $table->decimal('electricity_usage_kwh', 8, 2)->nullable()->after('electricity_amount');
        });

        DB::table('invoices')
            ->where('type', 'rent')
            ->whereNull('rent_amount')
            ->update(['rent_amount' => DB::raw('amount')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn([
                'rent_amount',
                'water_amount',
                'water_usage_m3',
                'electricity_amount',
                'electricity_usage_kwh',
            ]);
        });
    }
};
