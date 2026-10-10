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
            $table->string('passport_number', 100)->nullable()->default(null)->after('national_id_number');
            $table->date('passport_expiry_date')->nullable()->default(null)->after('passport_number');
            $table->string('visa_number', 100)->nullable()->default(null)->after('passport_expiry_date');
            $table->date('visa_expiry_date')->nullable()->default(null)->after('visa_number');
            $table->string('nationality', 100)->nullable()->default(null)->after('gender');
            $table->string('emergency_contact_name', 150)->nullable()->default(null)->after('phone');
            $table->string('emergency_contact_phone', 50)->nullable()->default(null)->after('emergency_contact_name');
            $table->string('emergency_contact_relation', 50)->nullable()->default(null)->after('emergency_contact_phone');
            $table->text('current_address')->nullable()->default(null)->after('avatar_path');
            $table->text('permanent_address')->nullable()->default(null)->after('current_address');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->table('employees', function (Blueprint $table) {
            $table->dropColumn([
                'passport_number',
                'passport_expiry_date',
                'visa_number',
                'visa_expiry_date',
                'nationality',
                'emergency_contact_name',
                'emergency_contact_phone',
                'emergency_contact_relation',
                'current_address',
                'permanent_address',
            ]);
        });
    }
};
