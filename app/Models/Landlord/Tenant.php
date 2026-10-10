<?php

declare(strict_types=1);

namespace App\Models\Landlord;

use App\Enums\LeadSource;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

class Tenant extends Model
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
    protected $table = 'tenants';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'company_name',
        'slug',
        'domain',
        'database_name',
        'contact_name',
        'contact_designation',
        'contact_email',
        'contact_phone',
        'lead_source',
        'lead_source_details',
        'country',
        'timezone',
        'currency',
        'logo_path',
        'status',
        'approved_by',
        'approved_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'approved_at' => 'datetime',
            'lead_source' => LeadSource::class,
        ];
    }

    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo_path
            ? Storage::disk('public')->url($this->logo_path)
            : null;
    }

    /**
     * Approver Super Admin user.
     *
     * @return BelongsTo<LandlordUser, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(LandlordUser::class, 'approved_by');
    }

    /**
     * Active subscription for the tenant.
     *
     * @return HasOne<Subscription, $this>
     */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class, 'tenant_id')->latestOfMany();
    }

    /**
     * All subscriptions for the tenant.
     *
     * @return HasMany<Subscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'tenant_id');
    }

    /**
     * All invoices for the tenant.
     *
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'tenant_id');
    }

    /**
     * Append-only central lifecycle and subscription history.
     *
     * @return HasMany<TenantActivityLog, $this>
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(TenantActivityLog::class, 'tenant_id');
    }

    /**
     * Check if tenant is active.
     */
    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * Check if tenant is pending approval.
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }
}
