<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class AttendanceBreakRequest extends Model
{
    use SoftDeletes;

    protected $connection = 'tenant';

    protected $fillable = [
        'attendance_id', 'employee_id', 'requested_by', 'original_break_minutes',
        'requested_break_minutes', 'reason', 'status', 'attendance_snapshot',
        'reviewed_by', 'reviewed_at', 'review_notes',
    ];

    protected $casts = [
        'original_break_minutes' => 'integer', 'requested_break_minutes' => 'integer',
        'attendance_snapshot' => 'array', 'reviewed_at' => 'datetime',
    ];

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
