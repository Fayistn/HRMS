<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'landlord';

    public function up(): void
    {
        Schema::connection('landlord')->table('plan_prices', function (Blueprint $table): void {
            $table->unsignedSmallInteger('trial_days')->nullable()->after('price_yearly');
        });

        DB::connection('landlord')->table('plan_prices')->update(['trial_days' => 14]);

        Schema::connection('landlord')->table('plan_prices', function (Blueprint $table): void {
            $table->unsignedSmallInteger('trial_days')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::connection('landlord')->table('plan_prices', function (Blueprint $table): void {
            $table->dropColumn('trial_days');
        });
    }
};
