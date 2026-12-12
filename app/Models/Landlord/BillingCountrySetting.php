<?php

declare(strict_types=1);

namespace App\Models\Landlord;

use App\Casts\BillingUtcDateTime;
use Illuminate\Database\Eloquent\Model;

class BillingCountrySetting extends Model
{
    protected $connection = 'landlord';

    protected $table = 'billing_country_settings';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['live_enabled' => 'boolean', 'prices_confirmed' => 'boolean', 'tax_profile' => 'array', 'bank_details' => 'array', 'pilot_verified_at' => BillingUtcDateTime::class];
    }
}
