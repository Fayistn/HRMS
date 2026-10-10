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
        if (Schema::connection('tenant')->hasTable('salary_structures') && !Schema::connection('tenant')->hasColumn('salary_structures', 'deleted_at')) {
            Schema::connection('tenant')->table('salary_structures', function (Blueprint $table) {
                $table->softDeletes()->after('net_salary');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::connection('tenant')->hasTable('salary_structures') && Schema::connection('tenant')->hasColumn('salary_structures', 'deleted_at')) {
            Schema::connection('tenant')->table('salary_structures', function (Blueprint $table) {
                $table->dropSoftDeletes();
            });
        }
    }
};
