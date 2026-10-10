<?php

declare(strict_types=1);

namespace App\Models\Landlord;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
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
    protected $table = 'plans';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'description',
        'max_employees',
        'features',
        'is_active',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'max_employees' => 'integer',
            'features' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Plan subscriptions.
     *
     * @return HasMany<Subscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'plan_id');
    }

    public function prices(): HasMany
    {
        return $this->hasMany(PlanPrice::class)->orderBy('country_id');
    }

    public function priceForCountry(Country|int $country): ?PlanPrice
    {
        $countryId = $country instanceof Country ? $country->id : $country;

        if ($this->relationLoaded('prices')) {
            return $this->prices
                ->where('is_active', true)
                ->firstWhere('country_id', $countryId);
        }

        return $this->prices()
            ->where('country_id', $countryId)
            ->where('is_active', true)
            ->first();
    }
}
