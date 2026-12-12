<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SalaryRevision extends Model
{
    use SoftDeletes;

    protected $connection = 'tenant';

    protected $guarded = ['id'];

    protected $casts = ['effective_from' => 'date', 'components' => 'array', 'overtime_policy' => 'array'];

    public function scopeLatestEffective(Builder $query): Builder
    {
        return $query->orderByDesc('effective_from')->orderByDesc('id');
    }

    public function scopeEffectiveTimeline(Builder $query): Builder
    {
        return $query->orderBy('effective_from')->orderBy('id');
    }
}
