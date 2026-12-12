<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class LeaveRequest extends Model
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
        'leave_type_id',
        'start_date',
        'end_date',
        'total_days',
        'reason',
        'document_path',
        'status',
        'approved_by',
        'reviewed_by_user_id',
        'actioned_at',
        'admin_remarks',
        'chargeable_dates',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'total_days' => 'integer',
        'actioned_at' => 'datetime',
        'chargeable_dates' => 'array',
    ];

    /**
     * Get the applicant employee.
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Get the leave type.
     */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    /**
     * Get the approving manager / HR employee.
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'approved_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    /**
     * Status badge styling class.
     */
    public function getStatusBadgeClassAttribute(): string
    {
        return match ($this->status) {
            'approved' => 'bg-success bg-opacity-10 text-success border border-success border-opacity-25',
            'pending' => 'bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25',
            'rejected' => 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25',
            'cancelled' => 'bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25',
            default => 'bg-light text-dark border',
        };
    }

    /**
     * Human-readable label for status.
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'approved' => 'Approved',
            'pending' => 'Pending Review',
            'rejected' => 'Rejected',
            'cancelled' => 'Cancelled',
            default => ucfirst((string) $this->status),
        };
    }
}
