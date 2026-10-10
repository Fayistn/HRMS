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
        if (Schema::connection('tenant')->hasTable('leave_types') && !Schema::connection('tenant')->hasColumn('leave_types', 'deleted_at')) {
            Schema::connection('tenant')->table('leave_types', function (Blueprint $table) {
                $table->softDeletes()->after('requires_proof');
            });
        }

        if (Schema::connection('tenant')->hasTable('leave_balances') && !Schema::connection('tenant')->hasColumn('leave_balances', 'deleted_at')) {
            Schema::connection('tenant')->table('leave_balances', function (Blueprint $table) {
                $table->softDeletes()->after('pending_days');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::connection('tenant')->hasTable('leave_types') && Schema::connection('tenant')->hasColumn('leave_types', 'deleted_at')) {
            Schema::connection('tenant')->table('leave_types', function (Blueprint $table) {
                $table->dropSoftDeletes();
            });
        }

        if (Schema::connection('tenant')->hasTable('leave_balances') && Schema::connection('tenant')->hasColumn('leave_balances', 'deleted_at')) {
            Schema::connection('tenant')->table('leave_balances', function (Blueprint $table) {
                $table->dropSoftDeletes();
            });
        }
    }
};
