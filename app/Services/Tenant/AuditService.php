<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\AuditLog;
use App\Models\Tenant\User;
use Illuminate\Support\Facades\Request;

class AuditService
{
    /**
     * Record a tamper-evident audit log entry for an administrative or system action.
     *
     * @param string $action
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     * @param User|null $user
     * @return AuditLog
     */
    public function log(
        string $action,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?User $user = null
    ): AuditLog {
        $actor = $user ?? auth()->user();

        return AuditLog::create([
            'user_id'    => $actor?->id,
            'action'     => $action,
            'ip_address' => Request::ip() ?? '127.0.0.1',
            'user_agent' => Request::userAgent() ?? 'CLI/System',
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'created_at' => now(),
        ]);
    }
}
