<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::connection('tenant')->table('employee_work_schedules', function (Blueprint $table): void {
            // Active overlaps are rejected under the company payroll lock in WorkScheduleService.
            // Removed records retain their original identity when an assignment is added again.
            $table->index(['employee_id', 'work_schedule_id', 'effective_from'], 'employee_schedule_effective_lookup');
            $table->dropUnique('employee_schedule_effective_unique');
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('employee_work_schedules', function (Blueprint $table): void {
            $table->unique(['employee_id', 'work_schedule_id', 'effective_from'], 'employee_schedule_effective_unique');
            $table->dropIndex('employee_schedule_effective_lookup');
        });
    }
};
