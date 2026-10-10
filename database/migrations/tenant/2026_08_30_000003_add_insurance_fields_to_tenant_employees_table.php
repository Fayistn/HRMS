<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The database connection name.
     */
    protected $connection = 'tenant';

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::connection('tenant')->table('employees', function (Blueprint $table) {
            $table->string('insurance_provider', 150)->nullable()->default(null)->after('bank_swift_iban')->comment('e.g. Daman, AXA, Oman Insurance');
            $table->string('insurance_policy_number', 100)->nullable()->default(null)->after('insurance_provider');
            $table->string('insurance_card_number', 100)->nullable()->default(null)->after('insurance_policy_number');
            $table->string('insurance_coverage_category', 50)->nullable()->default(null)->after('insurance_card_number')->comment('e.g. VIP, Comprehensive, Category A');
            $table->date('insurance_expiry_date')->nullable()->default(null)->after('insurance_coverage_category');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->table('employees', function (Blueprint $table) {
            $table->dropColumn([
                'insurance_provider',
                'insurance_policy_number',
                'insurance_card_number',
                'insurance_coverage_category',
                'insurance_expiry_date',
            ]);
        });
    }
};
