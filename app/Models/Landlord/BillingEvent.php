<?php

declare(strict_types=1);

namespace App\Models\Landlord;

use Illuminate\Database\Eloquent\Model;

class BillingEvent extends Model
{
    protected $connection = 'landlord';

    protected $table = 'billing_events';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }
}
