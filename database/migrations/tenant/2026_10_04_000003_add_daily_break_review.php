<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        $schema = Schema::connection('tenant');
        // MySQL DDL is not transactional. A retry must safely resume a partial migration.
        foreach (['scheduled_break_minutes', 'scheduled_shift_minutes', 'break_review_required'] as $column) {
            if (! $schema->hasColumn('attendances', $column)) {
                $schema->table('attendances', function (Blueprint $table) use ($column): void {
                    if ($column === 'break_review_required') {
                        $table->boolean($column)->nullable();
                    } else {
                        $table->unsignedSmallInteger($column)->nullable();
                    }
                });
            }
        }
        if (! $schema->hasTable('attendance_break_requests')) {
            $schema->create('attendance_break_requests', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('attendance_id')->constrained('attendances');
                $table->foreignId('employee_id')->constrained('employees');
                $table->foreignId('requested_by')->nullable()->constrained('users');
                $table->unsignedSmallInteger('original_break_minutes')->nullable();
                $table->unsignedSmallInteger('requested_break_minutes');
                $table->text('reason');
                $table->string('status', 20)->default('pending')->comment('Values: pending, approved, rejected');
                $table->json('attendance_snapshot')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users');
                $table->timestamp('reviewed_at')->nullable();
                $table->text('review_notes')->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->index(['attendance_id', 'status']);
                $table->index(['employee_id', 'status']);
            });
        }

        // Preserve historical deductions and totals. Only flag open short entries for review.
        $db = DB::connection('tenant');
        $lockedPeriods = $schema->hasTable('payrolls') ? $db->table('payrolls')->whereIn('status', ['approved', 'paid'])
            ->get(['year', 'month'])->map(fn ($row) => sprintf('%04d-%02d', $row->year, $row->month))->all() : [];
        $hasSchedules = $schema->hasTable('work_schedules');
        $db->table('attendances')->orderBy('id')->chunkById(200, function ($rows) use ($db, $lockedPeriods, $hasSchedules): void {
            $schedules = $hasSchedules ? $db->table('work_schedules')->whereIn('id', $rows->pluck('work_schedule_id')->filter())->get()->keyBy('id') : collect();
            foreach ($rows as $row) {
                if ($row->scheduled_break_minutes !== null) {
                    continue;
                }
                $date = Carbon::parse($row->date)->toDateString();
                $schedule = $schedules->get($row->work_schedule_id ?? null);
                $plannedBreak = (int) ($schedule?->unpaid_break_minutes ?? $row->break_minutes ?? 0);
                $shiftMinutes = $schedule ? $schedule->standard_day_minutes + $plannedBreak : null;
                $elapsed = $row->clock_in && $row->clock_out
                    ? (int) Carbon::parse($date.' '.$row->clock_in)->diffInMinutes(Carbon::parse($date.' '.$row->clock_out)) : null;
                $needsReview = $elapsed !== null && $plannedBreak > 0 && ($shiftMinutes === null || $elapsed < $shiftMinutes)
                    && ! ($row->is_finalized ?? false) && ! in_array(substr($date, 0, 7), $lockedPeriods, true);
                $db->table('attendances')->where('id', $row->id)->update([
                    'scheduled_break_minutes' => $plannedBreak, 'scheduled_shift_minutes' => $shiftMinutes,
                    'break_review_required' => $needsReview,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('attendance_break_requests');
        Schema::connection('tenant')->table('attendances', function (Blueprint $table): void {
            $table->dropColumn(['scheduled_break_minutes', 'scheduled_shift_minutes', 'break_review_required']);
        });
    }
};
