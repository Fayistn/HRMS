<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Connection for landlord migrations.
     */
    protected $connection = 'landlord';

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::connection('landlord')->create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('company_name');
            $table->string('slug', 100)->unique();
            $table->string('domain')->nullable()->default(null)->unique();
            $table->string('database_name', 100);
            $table->string('contact_email');
            $table->string('contact_phone', 50)->nullable()->default(null);
            $table->string('country', 100)->default('United States');
            $table->string('timezone', 100)->default('UTC');
            $table->string('currency', 10)->default('USD');
            $table->string('logo_path')->nullable()->default(null);
            $table->enum('status', ['pending', 'active', 'suspended', 'terminated'])
                ->default('pending')
                ->index()
                ->comment('Tenant lifecycle status: pending (awaiting approval), active (operational), suspended (locked), terminated (archived)');
            $table->foreignId('approved_by')->nullable()->default(null)->constrained('landlord_users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->default(null);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('landlord')->dropIfExists('tenants');
    }
};
