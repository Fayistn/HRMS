<?php

declare(strict_types=1);

namespace App\Models\Landlord;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PlanPrice extends Model
{
    use HasFactory, SoftDeletes;

    protected $connection = 'landlord';

    protected $fillable = [
        'plan_id',
        'country_id',
        'currency',
        'price_monthly',
        'price_yearly',
        'per_user_monthly',
        'per_user_yearly',
        'trial_days',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price_monthly' => 'decimal:'.(($this->attributes['currency'] ?? '') === 'BHD' ? 3 : 2),
            'price_yearly' => 'decimal:'.(($this->attributes['currency'] ?? '') === 'BHD' ? 3 : 2),
            'per_user_monthly' => 'decimal:'.(($this->attributes['currency'] ?? '') === 'BHD' ? 3 : 2),
            'per_user_yearly' => 'decimal:'.(($this->attributes['currency'] ?? '') === 'BHD' ? 3 : 2),
            'trial_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function scopeSelectableFor(Builder $query, ?Subscription $subscription = null): Builder
    {
        return $query->whereHas('plan', fn (Builder $plans) => $plans->where(
            fn (Builder $availability) => $availability->where('is_active', true)
                ->when($subscription, fn (Builder $current) => $current->orWhere('id', $subscription->plan_id))
        ));
    }

    public function getCasts(): array
    {
        return array_replace(parent::getCasts(), array_fill_keys(['price_monthly', 'price_yearly', 'per_user_monthly', 'per_user_yearly'], 'decimal:'.(($this->attributes['currency'] ?? '') === 'BHD' ? 3 : 2)));
    }
}
