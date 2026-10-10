<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    /**
     * Indicates if the model should be timestamped.
     *
     * @var bool
     */
    public $timestamps = false;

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
        'user_id',
        'action',
        'ip_address',
        'user_agent',
        'old_values',
        'new_values',
        'created_at',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'created_at' => 'datetime',
    ];

    /**
     * Get the user account that triggered this action.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Action badge styling class.
     */
    public function getActionBadgeClassAttribute(): string
    {
        return match (true) {
            str_contains($this->action, 'create') || str_contains($this->action, 'assign') => 'bg-success bg-opacity-10 text-success border border-success border-opacity-25',
            str_contains($this->action, 'update') || str_contains($this->action, 'edit')   => 'bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25',
            str_contains($this->action, 'approve')                                          => 'bg-info bg-opacity-10 text-info border border-info border-opacity-25',
            str_contains($this->action, 'delete') || str_contains($this->action, 'reject')  => 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25',
            default                                                                         => 'bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25',
        };
    }

    /**
     * Action human-readable title.
     */
    public function getActionLabelAttribute(): string
    {
        return ucwords(str_replace(['.', '_'], ' ', $this->action));
    }
}
