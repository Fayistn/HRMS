<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use App\Services\Tenant\AttendanceInterval;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Attendance extends Model
{
    use SoftDeletes;

    /**
     * The database connection used by the model.
     *
     * @var string
     */
    protected $connection = 'tenant';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'employee_id',
        'work_schedule_id',
        'date',
        'clock_in',
        'clock_out',
        'clock_out_date',
        'attendance_timezone',
        'clock_in_at_utc',
        'clock_out_at_utc',
        'total_hours',
        'worked_minutes',
        'payable_minutes',
        'overtime_minutes',
        'overtime_context',
        'confirmed_overtime_minutes',
        'overtime_review_context',
        'overtime_reviewed_by',
        'overtime_reviewed_at',
        'overtime_review_reason',
        'break_minutes',
        'scheduled_break_minutes',
        'scheduled_shift_minutes',
        'break_review_required',
        'is_finalized',
        'finalized_at',
        'finalized_by',
        'status',
        'clock_in_ip',
        'clock_in_location',
        'notes',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'date' => 'date',
        'clock_out_date' => 'date',
        'total_hours' => 'decimal:2',
        'worked_minutes' => 'integer',
        'payable_minutes' => 'integer',
        'overtime_minutes' => 'integer',
        'overtime_context' => 'array',
        'confirmed_overtime_minutes' => 'integer',
        'overtime_review_context' => 'array',
        'overtime_reviewed_by' => 'integer',
        'overtime_reviewed_at' => 'datetime',
        'break_minutes' => 'integer',
        'scheduled_break_minutes' => 'integer',
        'scheduled_shift_minutes' => 'integer',
        'break_review_required' => 'boolean',
        'is_finalized' => 'boolean',
        'finalized_at' => 'datetime',
    ];

    /**
     * Get the employee this attendance belongs to.
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function workSchedule(): BelongsTo
    {
        return $this->belongsTo(WorkSchedule::class);
    }

    public function punches(): HasMany
    {
        return $this->hasMany(AttendancePunch::class);
    }

    public function getRecordedMinutesAttribute(): ?int
    {
        if (! $this->clock_in || ! $this->clock_out) {
            return null;
        }

        [$start, $end] = AttendanceInterval::bounds($this);

        return $end->greaterThan($start) ? (int) floor($start->diffInMinutes($end)) : null;
    }

    /**
     * Scope query to a specific date.
     */
    public function scopeForDate(Builder $query, string|Carbon $date): Builder
    {
        $dateStr = $date instanceof Carbon ? $date->toDateString() : $date;

        return $query->whereDate('date', $dateStr);
    }

    /**
     * Scope query to a specific month and year.
     */
    public function scopeForMonth(Builder $query, int $year, int $month): Builder
    {
        return $query->whereYear('date', $year)
            ->whereMonth('date', $month);
    }

    /**
     * Scope query for a specific employee.
     */
    public function scopeForEmployee(Builder $query, int $employeeId): Builder
    {
        return $query->where('employee_id', $employeeId);
    }

    /**
     * Format total hours into human-readable hours and minutes.
     */
    public function getFormattedTotalHoursAttribute(): string
    {
        if (! $this->total_hours) {
            return '0h 00m';
        }

        $totalMinutes = (int) round(((float) $this->total_hours) * 60);
        $hours = floor($totalMinutes / 60);
        $minutes = $totalMinutes % 60;

        return sprintf('%dh %02dm', $hours, $minutes);
    }

    /**
     * Get badge styling class for attendance status.
     */
    public function getStatusBadgeClassAttribute(): string
    {
        return match ($this->status) {
            'present' => 'bg-success bg-opacity-10 text-success border border-success border-opacity-25',
            'late' => 'bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25',
            'half_day' => 'bg-info bg-opacity-10 text-info border border-info border-opacity-25',
            'absent' => 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25',
            'on_leave' => 'bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25',
            'holiday' => 'bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25',
            default => 'bg-light text-dark border',
        };
    }

    /**
     * Human-readable label for status.
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'present' => 'Present',
            'late' => 'Late Arrival',
            'half_day' => 'Half Day',
            'absent' => 'Absent',
            'on_leave' => 'On Leave',
            'holiday' => 'Holiday',
            default => ucfirst((string) $this->status),
        };
    }
}
