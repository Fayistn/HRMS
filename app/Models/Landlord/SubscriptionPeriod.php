<?php

declare(strict_types=1);

namespace App\Models\Landlord;

use App\Casts\BillingUtcDateTime;
use Illuminate\Database\Eloquent\Model;

class SubscriptionPeriod extends Model
{
    protected $connection = 'landlord';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_at' => BillingUtcDateTime::class, 'ends_at' => BillingUtcDateTime::class, 'quantity' => 'integer', 'agreement' => 'array'];
    }
}
