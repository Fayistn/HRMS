<?php

declare(strict_types=1);

namespace App\Models\Landlord;

use App\Casts\BillingUtcDateTime;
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
        'billing_cycle', 'billing_managed_at', 'current_period_start', 'current_period_end',
        'grace_ends_at', 'cancel_at_period_end', 'access_extended_until', 'extension_reason', 'feature_snapshot',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'trial_ends_at' => BillingUtcDateTime::class,
            'additional_trial_days' => 'integer',
            'starts_at' => BillingUtcDateTime::class,
            'expires_at' => BillingUtcDateTime::class,
            'cancelled_at' => BillingUtcDateTime::class,
            'billing_managed_at' => BillingUtcDateTime::class, 'current_period_start' => BillingUtcDateTime::class, 'current_period_end' => BillingUtcDateTime::class,
            'grace_ends_at' => BillingUtcDateTime::class, 'cancel_at_period_end' => 'boolean', 'access_extended_until' => BillingUtcDateTime::class, 'feature_snapshot' => 'array',
            'price_monthly' => 'decimal:'.(($this->attributes['billing_currency'] ?? '') === 'BHD' ? 3 : 2),
            'price_yearly' => 'decimal:'.(($this->attributes['billing_currency'] ?? '') === 'BHD' ? 3 : 2),
            'allocated_users' => 'integer',
            'per_user_monthly' => 'decimal:'.(($this->attributes['billing_currency'] ?? '') === 'BHD' ? 3 : 2),
            'per_user_yearly' => 'decimal:'.(($this->attributes['billing_currency'] ?? '') === 'BHD' ? 3 : 2),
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
        if ($this->status === 'cancelled') {
            return (! $this->starts_at || ! $this->starts_at->isFuture()) && ($this->access_extended_until?->isFuture() ?? false);
        }
        if ($this->billing_managed_at && $this->status !== 'trialing') {
            if (! in_array($this->status, ['active', 'past_due', 'expired'], true)) {
                return false;
            }

            return (! $this->starts_at || ! $this->starts_at->isFuture())
                && (($this->expires_at?->isFuture() ?? false)
                    || ($this->grace_ends_at?->isFuture() ?? false)
                    || ($this->access_extended_until?->isFuture() ?? false));
        }
        if ($this->starts_at?->isFuture()) {
            return false;
        }
        if (in_array($this->status, ['active', 'past_due', 'expired'], true) && $this->access_extended_until?->isFuture()) {
            return true;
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
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', now('UTC'));
            })
            ->where(function (Builder $query): void {
                $query->where(function (Builder $query): void {
                    $query->where('status', 'trialing')
                        ->whereNotNull('trial_ends_at')
                        ->where('trial_ends_at', '>', now('UTC'));
                })->orWhere(function (Builder $query): void {
                    $query->whereNull('billing_managed_at')->whereIn('status', ['active', 'past_due'])
                        ->where(function (Builder $query): void {
                            $query->where(function (Builder $query): void {
                                $query->where('status', 'active')->whereNull('expires_at');
                            })->orWhere('expires_at', '>', now('UTC'));
                        });
                })->orWhere(function (Builder $query): void {
                    $query->whereIn('status', ['active', 'past_due', 'expired', 'cancelled'])->where('access_extended_until', '>', now('UTC'));
                })->orWhere(function (Builder $query): void {
                    $query->whereNotNull('billing_managed_at')->whereIn('status', ['active', 'past_due', 'expired'])
                        ->where(function (Builder $query): void {
                            $query->where('expires_at', '>', now('UTC'))->orWhere('grace_ends_at', '>', now('UTC'));
                        });
                });
            });
    }

    public function getCasts(): array
    {
        return array_replace(parent::getCasts(), array_fill_keys(['price_monthly', 'price_yearly', 'per_user_monthly', 'per_user_yearly'], 'decimal:'.(($this->attributes['billing_currency'] ?? '') === 'BHD' ? 3 : 2)));
    }
}
