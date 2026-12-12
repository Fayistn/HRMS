<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;

final class PlanFeatures
{
    /** @return array<string, array{label: string, description: string, icon: string}> */
    public static function catalog(): array
    {
        return [
            'employee_management' => ['label' => 'Employee records & ESS management', 'description' => 'Employee directory, employee records, imports and ESS account management.', 'icon' => 'bi-people'],
            'attendance_tracking' => ['label' => 'Attendance', 'description' => 'Clock in/out, attendance records, schedules, verification and time corrections.', 'icon' => 'bi-clock-history'],
            'leave_management' => ['label' => 'Leave management', 'description' => 'Leave applications, balances and HR approvals.', 'icon' => 'bi-calendar2-check'],
            'document_vault' => ['label' => 'Employee documents', 'description' => 'Employee document uploads and protected downloads.', 'icon' => 'bi-folder2-open'],
            'payroll_processing' => ['label' => 'Salary, payroll & payslips', 'description' => 'Salary & Benefits, payroll calculations, overtime review and ESS payslips.', 'icon' => 'bi-credit-card'],
            'asset_management' => ['label' => 'Company assets', 'description' => 'Asset inventory, assignments, returns and employees’ own assets.', 'icon' => 'bi-laptop'],
            'monthly_reports' => ['label' => 'Reports', 'description' => 'Attendance reports, payroll reports and analytics. Source modules must also be included.', 'icon' => 'bi-bar-chart'],
            'custom_roles' => ['label' => 'Roles & permissions', 'description' => 'Create and manage custom roles and their permissions. Existing user roles still apply.', 'icon' => 'bi-key'],
            'audit_logs' => ['label' => 'Security audit trail', 'description' => 'View and filter the company’s security audit history. Audit recording continues for all plans.', 'icon' => 'bi-shield-check'],
        ];
    }

    /** Missing newly configurable modules retain their previously unrestricted access. */
    public static function included(?array $features, string $key): bool
    {
        if ($features === null || ($features['legacy_access'] ?? false)) {
            return true;
        }

        return (bool) ($features[$key] ?? in_array($key, ['asset_management', 'monthly_reports'], true));
    }

    /** Freeze the catalogue for a new agreement; preserve other existing plan options. */
    public static function snapshot(?array $features): array
    {
        $saved = $features ?? [];
        unset($saved['legacy_access']);
        foreach (array_keys(self::catalog()) as $key) {
            $saved[$key] = self::included($features ?? [], $key);
        }

        return $saved;
    }

    public static function allows(string $key): bool
    {
        return self::included(request()->attributes->get('tenant')?->subscription?->feature_snapshot, $key);
    }

    /** @return list<string> */
    public static function forRequest(Request $request): array
    {
        $features = $request->attributes->get('tenant')?->subscription?->feature_snapshot ?? [];
        if ($request->routeIs('tenant.reports.*') && ! array_key_exists('monthly_reports', $features)) {
            return ['monthly_reports'];
        }

        return match (true) {
            $request->routeIs('tenant.employees.documents.*') => ['document_vault'],
            $request->routeIs('tenant.salary_structures.*', 'tenant.payroll.*') => ['payroll_processing'],
            $request->routeIs('tenant.employees.*', 'tenant.employee_ess.*') => ['employee_management'],
            $request->routeIs('tenant.attendance.*') => ['attendance_tracking'],
            $request->routeIs('tenant.leaves.*') => ['leave_management'],
            $request->routeIs('tenant.assets.*') => ['asset_management'],
            $request->routeIs('tenant.reports.payroll') => ['monthly_reports', 'payroll_processing'],
            $request->routeIs('tenant.reports.analytics') => ['monthly_reports', 'attendance_tracking', 'payroll_processing', 'asset_management'],
            $request->routeIs('tenant.reports.*') => ['monthly_reports', 'attendance_tracking'],
            $request->routeIs('tenant.roles.*') => ['custom_roles'],
            $request->routeIs('tenant.audit_logs.*') => ['audit_logs'],
            $request->routeIs('tenant.imports.*') => [$request->route('kind') === 'employees' ? 'employee_management' : 'attendance_tracking'],
            default => [],
        };
    }
}
