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
        Schema::connection('tenant')->create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->default(null)->constrained('users')->nullOnDelete();
            $table->string('action', 100)->index()->comment('E.g. employee.created, leave.approved, salary.updated');
            $table->string('ip_address', 50)->nullable()->default(null);
            $table->text('user_agent')->nullable()->default(null);
            $table->json('old_values')->nullable()->default(null)->comment('JSON state of record before modification');
            $table->json('new_values')->nullable()->default(null)->comment('JSON state of record after modification');
            $table->timestamp('created_at')->nullable()->default(null)->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('audit_logs');
    }
};
