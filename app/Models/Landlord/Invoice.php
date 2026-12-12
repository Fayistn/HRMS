<?php

declare(strict_types=1);

namespace App\Models\Landlord;

use App\Casts\BillingUtcDateTime;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invoice extends Model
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
    protected $table = 'invoices';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'invoice_number',
        'amount',
        'currency',
        'status',
        'payment_method',
        'paid_at',
        'subscription_id', 'is_test', 'billing_state', 'request_key', 'billing_snapshot', 'applied_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:'.(($this->attributes['currency'] ?? '') === 'BHD' ? 3 : 2),
            'is_test' => 'boolean', 'billing_snapshot' => 'array', 'applied_at' => BillingUtcDateTime::class,
            'paid_at' => BillingUtcDateTime::class,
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

    public function getCasts(): array
    {
        return array_replace(parent::getCasts(), array_fill_keys(['amount'], 'decimal:'.(($this->attributes['currency'] ?? '') === 'BHD' ? 3 : 2)));
    }
}
