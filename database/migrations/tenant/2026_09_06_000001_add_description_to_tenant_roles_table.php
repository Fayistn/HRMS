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
        if (Schema::connection('tenant')->hasTable('roles') && !Schema::connection('tenant')->hasColumn('roles', 'description')) {
            Schema::connection('tenant')->table('roles', function (Blueprint $table) {
                $table->string('description', 255)->nullable()->after('name')->comment('Human-readable description of role duties and scope');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::connection('tenant')->hasTable('roles') && Schema::connection('tenant')->hasColumn('roles', 'description')) {
            Schema::connection('tenant')->table('roles', function (Blueprint $table) {
                $table->dropColumn('description');
            });
        }
    }
};
