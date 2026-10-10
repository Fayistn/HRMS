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
        Schema::connection('landlord')->create('countries', function (Blueprint $table): void {
            $table->id();
            $table->char('code', 2)->unique()->comment('ISO 3166-1 alpha-2 country code');
            $table->string('name', 100)->unique();
            $table->char('currency_code', 3)->comment('ISO 4217 default company currency code');
            $table->string('timezone', 100);
            $table->unsignedSmallInteger('sort_order')->default(0)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        $now = now();
        DB::connection('landlord')->table('countries')->insert([
            ['code' => 'AE', 'name' => 'United Arab Emirates', 'currency_code' => 'AED', 'timezone' => 'Asia/Dubai', 'sort_order' => 10, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'SA', 'name' => 'Saudi Arabia', 'currency_code' => 'SAR', 'timezone' => 'Asia/Riyadh', 'sort_order' => 20, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'QA', 'name' => 'Qatar', 'currency_code' => 'QAR', 'timezone' => 'Asia/Qatar', 'sort_order' => 30, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'BH', 'name' => 'Bahrain', 'currency_code' => 'BHD', 'timezone' => 'Asia/Bahrain', 'sort_order' => 40, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'KW', 'name' => 'Kuwait', 'currency_code' => 'KWD', 'timezone' => 'Asia/Kuwait', 'sort_order' => 50, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'OM', 'name' => 'Oman', 'currency_code' => 'OMR', 'timezone' => 'Asia/Muscat', 'sort_order' => 60, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'IN', 'name' => 'India', 'currency_code' => 'INR', 'timezone' => 'Asia/Kolkata', 'sort_order' => 70, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'GB', 'name' => 'United Kingdom', 'currency_code' => 'GBP', 'timezone' => 'Europe/London', 'sort_order' => 80, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'US', 'name' => 'United States', 'currency_code' => 'USD', 'timezone' => 'America/New_York', 'sort_order' => 90, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'CA', 'name' => 'Canada', 'currency_code' => 'CAD', 'timezone' => 'America/Toronto', 'sort_order' => 100, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'AU', 'name' => 'Australia', 'currency_code' => 'AUD', 'timezone' => 'Australia/Sydney', 'sort_order' => 110, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'SG', 'name' => 'Singapore', 'currency_code' => 'SGD', 'timezone' => 'Asia/Singapore', 'sort_order' => 120, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'DE', 'name' => 'Germany', 'currency_code' => 'EUR', 'timezone' => 'Europe/Berlin', 'sort_order' => 130, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::connection('landlord')->dropIfExists('countries');
    }
};
