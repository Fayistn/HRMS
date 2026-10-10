<?php

declare(strict_types=1);

namespace App\Models\Landlord;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subscription extends Model
{
    use HasFactory;

    /**
     * The database connection for the model.
     *
     * @var string
     */
    protected $connection = 'landlord';

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'subscriptions';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'plan_id',
        'plan_price_id',
        'billing_currency',
        'price_monthly',
        'price_yearly',
        'allocated_users',
        'per_user_monthly',
        'per_user_yearly',
        'status',
        'trial_ends_at',
        'additional_trial_days',
        'starts_at',
        'expires_at',
        'cancelled_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'trial_ends_at' => 'datetime',
            'additional_trial_days' => 'integer',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'price_monthly' => 'decimal:2',
            'price_yearly' => 'decimal:2',
            'allocated_users' => 'integer',
            'per_user_monthly' => 'decimal:2',
            'per_user_yearly' => 'decimal:2',
        ];
    }

    /**
     * Associated tenant.
     *
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    /**
     * Associated pricing plan.
     *
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }

    public function planPrice(): BelongsTo
    {
        return $this->belongsTo(PlanPrice::class)->withTrashed();
    }

    /**
     * Determine if subscription is valid for system access.
     */
    public function isValid(): bool
    {
        if ($this->starts_at?->isFuture()) {
            return false;
        }

        return match ($this->status) {
            'trialing' => $this->trial_ends_at !== null && $this->trial_ends_at->isFuture(),
            'active' => $this->expires_at === null || $this->expires_at->isFuture(),
            'past_due' => $this->expires_at !== null && $this->expires_at->isFuture(),
            default => false,
        };
    }

    /** @param Builder<Subscription> $query */
    public function scopeCurrentlyValid(Builder $query): Builder
    {
        return $query
            ->where(function (Builder $query): void {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', now());
            })
            ->where(function (Builder $query): void {
                $query->where(function (Builder $query): void {
                    $query->where('status', 'trialing')
                        ->whereNotNull('trial_ends_at')
                        ->where('trial_ends_at', '>', now());
                })->orWhere(function (Builder $query): void {
                    $query->whereIn('status', ['active', 'past_due'])
                        ->where(function (Builder $query): void {
                            $query->where(function (Builder $query): void {
                                $query->where('status', 'active')->whereNull('expires_at');
                            })->orWhere('expires_at', '>', now());
                        });
                });
            });
    }
}
