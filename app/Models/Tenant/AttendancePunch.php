<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendancePunch extends Model
{
    protected $connection = 'tenant';

    protected $fillable = [
        'attendance_id', 'employee_id', 'event_type', 'occurred_at_utc',
        'local_date', 'timezone', 'source', 'actor_user_id', 'ip_address',
        'location', 'notes', 'verification',
    ];

    protected $casts = ['occurred_at_utc' => 'immutable_datetime', 'local_date' => 'date', 'verification' => 'array'];

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }
}
