<?php

declare(strict_types=1);

namespace App\Models\Landlord;

use App\Casts\BillingUtcDateTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionPayment extends Model
{
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    protected $connection = 'landlord';

    protected $table = 'subscription_payments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['verified_at' => BillingUtcDateTime::class, 'amount' => 'decimal:'.(($this->attributes['currency'] ?? '') === 'BHD' ? 3 : 2)];
    }

    public function getCasts(): array
    {
        return array_replace(parent::getCasts(), array_fill_keys(['amount'], 'decimal:'.(($this->attributes['currency'] ?? '') === 'BHD' ? 3 : 2)));
    }
}
