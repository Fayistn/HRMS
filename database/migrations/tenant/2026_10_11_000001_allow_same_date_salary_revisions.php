<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::connection('tenant')->table('salary_revisions', function (Blueprint $table): void {
            // Keep an employee-leading index for the foreign key before removing uniqueness.
            $table->index(['employee_id', 'effective_from', 'id'], 'salary_revisions_effective_lookup');
            $table->dropUnique('salary_revisions_employee_id_effective_from_unique');
        });
    }

    public function down(): void
    {
        $duplicates = DB::connection('tenant')->table('salary_revisions')
            ->groupBy('employee_id', 'effective_from')->havingRaw('COUNT(*) > 1')->exists();
        if ($duplicates) {
            throw new RuntimeException('Cannot restore unique salary dates while multiple saved entries exist. Preserve salary history and resolve the rollback explicitly.');
        }
        Schema::connection('tenant')->table('salary_revisions', function (Blueprint $table): void {
            $table->unique(['employee_id', 'effective_from'], 'salary_revisions_employee_id_effective_from_unique');
            $table->dropIndex('salary_revisions_effective_lookup');
        });
    }
};
