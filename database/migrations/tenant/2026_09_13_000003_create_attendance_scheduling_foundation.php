<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::connection('tenant')->create('work_schedules', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->string('timezone', 64)->nullable()->comment('IANA timezone; NULL inherits tenant timezone');
            $table->time('shift_start');
            $table->time('shift_end');
            $table->json('working_days')->comment('ISO-8601 weekdays where Monday=1 and Sunday=7');
            $table->unsignedSmallInteger('grace_minutes')->default(15);
            $table->unsignedSmallInteger('standard_day_minutes')->default(480);
            $table->unsignedSmallInteger('half_day_minutes')->default(240);
            $table->unsignedSmallInteger('unpaid_break_minutes')->default(60);
            $table->unsignedSmallInteger('overtime_after_minutes')->default(480);
            $table->boolean('is_default')->default(false)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        DB::connection('tenant')->table('work_schedules')->insert([
            'name' => 'Standard Weekday Schedule',
            'timezone' => null,
            'shift_start' => '09:00:00',
            'shift_end' => '18:00:00',
            'working_days' => json_encode([1, 2, 3, 4, 5], JSON_THROW_ON_ERROR),
            'grace_minutes' => 15,
            'standard_day_minutes' => 480,
            'half_day_minutes' => 240,
            'unpaid_break_minutes' => 60,
            'overtime_after_minutes' => 480,
            'is_default' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::connection('tenant')->create('employee_work_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('work_schedule_id')->constrained('work_schedules')->restrictOnDelete();
            $table->date('effective_from')->index();
            $table->date('effective_to')->nullable()->index();
            $table->timestamps();
            $table->unique(['employee_id', 'work_schedule_id', 'effective_from'], 'employee_schedule_effective_unique');
        });

        Schema::connection('tenant')->table('attendances', function (Blueprint $table): void {
            $table->foreignId('work_schedule_id')->nullable()->after('employee_id')->constrained('work_schedules')->nullOnDelete();
            $table->unsignedInteger('worked_minutes')->nullable()->after('total_hours');
            $table->unsignedInteger('payable_minutes')->nullable()->after('worked_minutes');
            $table->unsignedInteger('overtime_minutes')->nullable()->after('payable_minutes');
            $table->unsignedInteger('break_minutes')->nullable()->after('overtime_minutes');
            $table->boolean('is_finalized')->default(false)->after('break_minutes')->index();
            $table->timestamp('finalized_at')->nullable()->after('is_finalized');
            $table->foreignId('finalized_by')->nullable()->after('finalized_at')->constrained('users')->nullOnDelete();
        });

        Schema::connection('tenant')->create('attendance_punches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attendance_id')->constrained('attendances')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->enum('event_type', ['clock_in', 'clock_out', 'break_start', 'break_end'])
                ->comment('Values: clock_in, clock_out, break_start, break_end');
            $table->timestamp('occurred_at_utc')->index();
            $table->date('local_date')->index();
            $table->string('timezone', 64);
            $table->enum('source', ['self_service', 'manual', 'system', 'import'])
                ->default('self_service')
                ->comment('Values: self_service, manual, system, import');
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('ip_address', 50)->nullable();
            $table->string('location')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'local_date']);
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('attendance_punches');
        Schema::connection('tenant')->table('attendances', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('finalized_by');
            $table->dropConstrainedForeignId('work_schedule_id');
            $table->dropColumn(['worked_minutes', 'payable_minutes', 'overtime_minutes', 'break_minutes', 'is_finalized', 'finalized_at']);
        });
        Schema::connection('tenant')->dropIfExists('employee_work_schedules');
        Schema::connection('tenant')->dropIfExists('work_schedules');
    }
};
