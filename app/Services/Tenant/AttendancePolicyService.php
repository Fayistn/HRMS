<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\AttendanceArrangement;
use App\Models\Tenant\Branch;
use App\Models\Tenant\Employee;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AttendancePolicyService
{
    public function save(array $data): void
    {
        DB::connection('tenant')->transaction(function () use ($data): void {
            $settings = resolve(PayrollPeriodGuard::class)->lock();
            $old = $settings->attendance_policy;
            $policy = ['enabled' => (bool) ($data['enabled'] ?? false), 'method' => $data['method'], 'max_accuracy' => (int) $data['max_accuracy']];
            if ($policy['enabled'] && ! Branch::where('is_active', true)->get()->contains(fn (Branch $branch) => $this->tested($branch->attendance_verification ?? [], $policy))) {
                throw ValidationException::withMessages(['enabled' => 'Save the policy with protection off, configure an office and pass Test verification before enabling protection.']);
            }
            $settings->update(['attendance_policy' => $policy]);
            resolve(AuditService::class)->log('attendance.policy_updated', $old, $policy);
        });
    }

    public function saveBranch(Branch $branch, array $data): void
    {
        $networks = preg_split('/[\r\n,]+/', $data['networks'] ?? '', -1, PREG_SPLIT_NO_EMPTY);
        $networks = array_values(array_unique(array_map('trim', $networks)));
        foreach ($networks as $network) {
            if (! resolve(AttendanceVerificationService::class)->validNetwork($network)) {
                throw ValidationException::withMessages(['networks' => 'Use valid IP addresses, CIDR blocks or start-end IP ranges.']);
            }
        }
        DB::connection('tenant')->transaction(function () use ($branch, $data, $networks): void {
            resolve(PayrollPeriodGuard::class)->lock();
            $branch = Branch::whereKey($branch->id)->lockForUpdate()->firstOrFail();
            $branch->update(['attendance_verification' => [
                'latitude' => isset($data['latitude']) ? (float) $data['latitude'] : null,
                'longitude' => isset($data['longitude']) ? (float) $data['longitude'] : null,
                'radius' => (int) $data['radius'], 'networks' => $networks, 'tested' => false,
            ]]);
            resolve(AuditService::class)->log('attendance.office_configured', null, ['branch_id' => $branch->id, 'verification_test_required' => true]);
        });
    }

    public function test(Branch $branch, array $input): array
    {
        return DB::connection('tenant')->transaction(function () use ($branch, $input): array {
            $settings = resolve(PayrollPeriodGuard::class)->lock();
            $branch = Branch::whereKey($branch->id)->lockForUpdate()->firstOrFail();
            $policy = $settings->attendance_policy ?? ['method' => 'location', 'max_accuracy' => 50];
            $config = $branch->attendance_verification ?? [];
            $proof = resolve(AttendanceVerificationService::class)->evaluate([
                ...$policy, 'enabled' => true, 'arrangement' => 'office',
                'branches' => [['id' => $branch->id, 'name' => $branch->name, 'config' => [...$config, 'tested' => true, 'test_signature' => $this->signature($config, $policy)]]],
            ], $input, (string) request()->ip());
            $branch->update(['attendance_verification' => [...$config, 'tested' => true, 'test_signature' => $this->signature($config, $policy), 'tested_at' => now()->utc()->toISOString(), 'tested_by' => auth()->id()]]);
            resolve(AuditService::class)->log('attendance.office_tested', null, ['branch_id' => $branch->id, 'method' => $policy['method']]);

            return ['message' => 'Verification passed. No attendance was created.', 'distance_metres' => isset($proof['distance_metres']) ? round($proof['distance_metres']) : null];
        });
    }

    public function arrangement(Employee $employee, array $data): void
    {
        DB::connection('tenant')->transaction(function () use ($employee, $data): void {
            resolve(PayrollPeriodGuard::class)->lock();
            Employee::whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $overlap = AttendanceArrangement::where('employee_id', $employee->id)
                ->whereDate('starts_on', '<=', $data['ends_on'] ?? '9999-12-31')
                ->where(fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $data['starts_on']))->exists();
            if ($overlap) {
                throw ValidationException::withMessages(['starts_on' => 'An arrangement already covers these dates. End or remove it first.']);
            }
            $arrangement = AttendanceArrangement::create([...$data, 'employee_id' => $employee->id, 'created_by' => auth()->id()]);
            resolve(AuditService::class)->log('attendance.arrangement_created', null, $arrangement->only(['id', 'employee_id', 'mode', 'starts_on', 'ends_on', 'reason']));
        });
    }

    public function removeArrangement(AttendanceArrangement $arrangement): void
    {
        DB::connection('tenant')->transaction(function () use ($arrangement): void {
            resolve(PayrollPeriodGuard::class)->lock();
            $arrangement->delete();
            resolve(AuditService::class)->log('attendance.arrangement_removed', null, ['arrangement_id' => $arrangement->id, 'employee_id' => $arrangement->employee_id]);
        });
    }

    public function tested(array $config, array $policy): bool
    {
        return ($config['tested'] ?? false) && isset($config['test_signature'])
            && hash_equals($config['test_signature'], $this->signature($config, $policy));
    }

    public function signature(array $config, array $policy): string
    {
        return hash('sha256', json_encode([$policy['method'], (int) $policy['max_accuracy'],
            $config['latitude'] ?? null, $config['longitude'] ?? null, $config['radius'] ?? null, $config['networks'] ?? []], JSON_THROW_ON_ERROR));
    }
}
