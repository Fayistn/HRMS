<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Asset extends Model
{
    use SoftDeletes;

    /**
     * The database connection used by the model.
     *
     * @var string
     */
    protected $connection = 'tenant';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'asset_code',
        'category',
        'brand',
        'model',
        'serial_number',
        'purchase_date',
        'purchase_cost',
        'warranty_expiry',
        'status',
        'employee_id',
        'assigned_date',
        'notes',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'purchase_date'   => 'date',
        'purchase_cost'   => 'decimal:2',
        'warranty_expiry' => 'date',
        'assigned_date'   => 'date',
    ];

    /**
     * Get the employee currently holding this asset.
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Get all historical assignment records for this asset.
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class)->orderBy('id', 'desc');
    }

    /**
     * Status badge class.
     */
    public function getStatusBadgeClassAttribute(): string
    {
        return match ($this->status) {
            'available'         => 'bg-success bg-opacity-10 text-success border border-success border-opacity-25',
            'assigned'          => 'bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25',
            'under_maintenance' => 'bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25',
            'retired'           => 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25',
            default             => 'bg-light text-dark border',
        };
    }

    /**
     * Human-readable label for status.
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'available'         => 'Available in Stock',
            'assigned'          => 'Assigned to Staff',
            'under_maintenance' => 'In Maintenance',
            'retired'           => 'Retired / Disposed',
            default             => ucfirst(str_replace('_', ' ', (string) $this->status)),
        };
    }

    /**
     * Category bootstrap icon.
     */
    public function getCategoryIconAttribute(): string
    {
        return match ($this->category) {
            'laptop'      => 'bi-laptop',
            'desktop'     => 'bi-display',
            'mobile'      => 'bi-phone',
            'tablet'      => 'bi-tablet',
            'vehicle'     => 'bi-car-front',
            'furniture'   => 'bi-lamp',
            'equipment'   => 'bi-printer',
            'access_card' => 'bi-key',
            default       => 'bi-box-seam',
        };
    }

    /**
     * Category human-readable label.
     */
    public function getCategoryLabelAttribute(): string
    {
        return match ($this->category) {
            'laptop'      => 'Laptop',
            'desktop'     => 'Desktop PC',
            'mobile'      => 'Mobile Phone',
            'tablet'      => 'Tablet',
            'vehicle'     => 'Company Vehicle',
            'furniture'   => 'Office Furniture',
            'equipment'   => 'Office Equipment',
            'access_card' => 'Security / Access Card',
            default       => 'Other Asset',
        };
    }
}
