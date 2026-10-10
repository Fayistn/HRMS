<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        $schema = Schema::connection('tenant');
        if (! $schema->hasColumn('attendances', 'break_review_required')) {
            return;
        }

        $db = DB::connection('tenant');
        $hasSchedules = $schema->hasTable('work_schedules');
        $hasAuditLogs = $schema->hasTable('audit_logs');
        $db->transaction(function () use ($db, $schema, $hasSchedules, $hasAuditLogs): void {
            // Use the same tenant lock as payroll approval and attendance writes.
            if ($schema->hasTable('company_settings')) {
                $db->table('company_settings')->where('id', 1)->lockForUpdate()->first();
            }
            // Include archived payrolls: their approved financial history is still protected.
            $lockedPeriods = $schema->hasTable('payrolls')
                ? $db->table('payrolls')->whereIn('status', ['approved', 'paid'])
                    ->get(['year', 'month'])->map(fn ($row) => sprintf('%04d-%02d', $row->year, $row->month))->all()
                : [];

            $db->table('attendances')->where('break_review_required', true)->orderBy('id')->lockForUpdate()
                ->chunkById(200, function ($rows) use ($db, $lockedPeriods, $hasSchedules, $hasAuditLogs): void {
                    $schedules = $hasSchedules
                        ? $db->table('work_schedules')->whereIn('id', $rows->pluck('work_schedule_id')->filter())->get()->keyBy('id')
                        : collect();
                    foreach ($rows as $row) {
                        $changes = ['break_review_required' => false];
                        $date = Carbon::parse($row->date)->toDateString();
                        // Existing deductions and finalized amounts are kept exactly as recorded.
                        if ($row->break_minutes === null && $row->worked_minutes === null
                            && $row->clock_in && $row->clock_out && ! $row->deleted_at
                            && ! $row->is_finalized && ! in_array(substr($date, 0, 7), $lockedPeriods, true)) {
                            $in = Carbon::parse($date.' '.$row->clock_in);
                            $out = Carbon::parse($date.' '.$row->clock_out);
                            if ($out->greaterThan($in)) {
                                $schedule = $schedules->get($row->work_schedule_id ?? null);
                                $elapsed = (int) floor($in->diffInMinutes($out));
                                $planned = (int) ($row->scheduled_break_minutes ?? $schedule?->unpaid_break_minutes ?? 0);
                                $break = min($planned, $elapsed);
                                $worked = $elapsed - $break;
                                $changes += [
                                    'break_minutes' => $break,
                                    'worked_minutes' => $worked,
                                    'payable_minutes' => $worked,
                                    'total_hours' => round($worked / 60, 2),
                                    'overtime_minutes' => max(0, $worked - ($schedule?->overtime_after_minutes ?? 480)),
                                ];
                                if (in_array($row->status, ['present', 'late', 'half_day'], true)
                                    && $worked <= ($schedule?->half_day_minutes ?? 240)) {
                                    $changes['status'] = 'half_day';
                                }
                                if ($hasAuditLogs) {
                                    $db->table('audit_logs')->insert([
                                        'user_id' => null,
                                        'action' => 'attendance.break_default_applied',
                                        'ip_address' => '127.0.0.1',
                                        'user_agent' => 'CLI/System migration',
                                        'old_values' => json_encode((array) $row, JSON_THROW_ON_ERROR),
                                        'new_values' => json_encode(['attendance_id' => $row->id, 'date' => $date, ...$changes], JSON_THROW_ON_ERROR),
                                        'created_at' => now(),
                                    ]);
                                }
                            }
                        }
                        $db->table('attendances')->where('id', $row->id)->update($changes);
                    }
                });
        });
    }

    public function down(): void
    {
        // A rollback must not reinstate review requirements or undo recorded daily deductions.
        // Historical request rows remain intact; the removed workflow has no active routes.
    }
};
