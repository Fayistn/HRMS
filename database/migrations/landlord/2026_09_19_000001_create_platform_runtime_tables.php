<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'landlord';

    public function up(): void
    {
        Schema::connection('landlord')->create('platform_cache', function (Blueprint $table): void {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->integer('expiration')->index();
        });
        Schema::connection('landlord')->create('platform_cache_locks', function (Blueprint $table): void {
            $table->string('key')->primary();
            $table->string('owner');
            $table->integer('expiration')->index();
        });
        Schema::connection('landlord')->create('platform_sessions', function (Blueprint $table): void {
            $table->string('id')->primary();
            // User IDs are scoped to their auth guard/tenant, so there is no cross-database FK.
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::connection('landlord')->dropIfExists('platform_sessions');
        Schema::connection('landlord')->dropIfExists('platform_cache_locks');
        Schema::connection('landlord')->dropIfExists('platform_cache');
    }
};
