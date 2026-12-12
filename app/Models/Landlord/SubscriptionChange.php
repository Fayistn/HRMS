<?php

declare(strict_types=1);

namespace App\Models\Landlord;

use App\Casts\BillingUtcDateTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SubscriptionChange extends Model
{
    use SoftDeletes;

    protected $connection = 'landlord';

    protected $table = 'subscription_changes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['effective_at' => BillingUtcDateTime::class, 'quantity' => 'integer'];
    }
}
