<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use Illuminate\Support\Carbon;

class PermissionCatalog
{
    /**
     * Get the master definition of all modules and their granular action permissions.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function getModules(): array
    {
        return [
            'employees' => [
                'name' => 'Employees',
                'icon' => 'bi-people-fill',
                'description' => 'Employee directory, personal profiles, documents, and credentials.',
                'permissions' => [
                    'view_employees' => [
                        'label' => 'View All Employee Profiles',
                        'action' => 'view',
                        'description' => 'View every employee profile, including salary, bank and personal details. Grant only to authorised HR or finance staff. Employees use My Profile for their own details.',
                    ],
                    'create_employees' => [
                        'label' => 'Save / Register Employee',
                        'action' => 'create',
                        'description' => 'Register new employee profiles and upload initial onboarding documents.',
                    ],
                    'edit_employees' => [
                        'label' => 'Edit Employee Details',
                        'action' => 'edit',
                        'description' => 'Modify personal information, job designation, salary details, and contracts.',
                    ],
                    'delete_employees' => [
                        'label' => 'Delete Employee',
                        'action' => 'delete',
                        'description' => 'Soft delete or terminate employee records from the active registry.',
                    ],
                    'manage_employee_credentials' => [
                        'label' => 'Manage Credentials & Passwords',
                        'action' => 'special',
                        'description' => 'Create portal user accounts, reset passwords, and toggle portal login access.',
                    ],
                ],
            ],

            'attendance' => [
                'name' => 'Attendance',
                'icon' => 'bi-clock-history',
                'description' => 'Daily clock-in/out tracking, shift timesheets, and attendance corrections.',
                'permissions' => [
                    'view_own_attendance' => [
                        'label' => 'View Own Attendance',
                        'action' => 'view',
                        'description' => 'View only the signed-in employee’s attendance and monthly timesheet.',
                    ],
                    'clock_own_attendance' => [
                        'label' => 'Clock Own Attendance',
                        'action' => 'create',
                        'description' => 'Clock in and clock out only for the signed-in employee.',
                    ],
                    'view_team_attendance' => [
                        'label' => 'View Team Attendance',
                        'action' => 'view',
                        'description' => 'View attendance for the signed-in manager and direct reports.',
                    ],
                    'view_attendance' => [
                        'label' => 'View Company Attendance',
                        'action' => 'view',
                        'description' => 'View company-wide daily logs, monthly timesheets, and summaries.',
                    ],
                    'manage_attendance' => [
                        'label' => 'Manage Attendance',
                        'action' => 'special',
                        'description' => 'Create manual records and correct attendance on behalf of employees.',
                    ],
                    'log_attendance' => [
                        'label' => 'Legacy Log Attendance',
                        'action' => 'create',
                        'description' => 'Deprecated compatibility permission. Use clock-own or manage attendance.',
                    ],
                    'edit_attendance' => [
                        'label' => 'Edit Attendance Logs',
                        'action' => 'edit',
                        'description' => 'Adjust clock timestamps, approve time edits, and manage break minutes.',
                    ],
                    'delete_attendance' => [
                        'label' => 'Delete Attendance Records',
                        'action' => 'delete',
                        'description' => 'Remove invalid or duplicate attendance entries.',
                    ],
                ],
            ],

            'leaves' => [
                'name' => 'Leave Requests',
                'icon' => 'bi-calendar2-check-fill',
                'description' => 'Employee time-off applications, annual leave quotas, and approval workflows.',
                'permissions' => [
                    'view_leaves' => [
                        'label' => 'View Leave Requests',
                        'action' => 'view',
                        'description' => 'View submitted leave applications, approvals, and remaining balance quotas.',
                    ],
                    'apply_leaves' => [
                        'label' => 'Save / Submit Leave',
                        'action' => 'create',
                        'description' => 'Submit leave requests for self or on behalf of department members.',
                    ],
                    'approve_leaves' => [
                        'label' => 'Approve / Reject Requests',
                        'action' => 'special',
                        'description' => 'Review, approve, or reject employee leave requests with manager remarks.',
                    ],
                    'delete_leaves' => [
                        'label' => 'Delete / Cancel Leave',
                        'action' => 'delete',
                        'description' => 'Cancel or delete leave requests before final processing.',
                    ],
                ],
            ],

            'payroll' => [
                'name' => 'Payroll & Compensation',
                'icon' => 'bi-credit-card-fill',
                'description' => 'Monthly payroll processing, salary structures, deductions, and payslip disbursement.',
                'permissions' => [
                    'view_own_payslips' => [
                        'label' => 'View Own Payslips',
                        'action' => 'view',
                        'description' => 'View and print only the signed-in employee’s own salary slips.',
                    ],
                    'view_payroll' => [
                        'label' => 'View Payroll & Payslips',
                        'action' => 'view',
                        'description' => 'View company payroll batches, all employee payslips, and compensation history.',
                    ],
                    'process_payroll' => [
                        'label' => 'Save / Generate Payroll',
                        'action' => 'create',
                        'description' => 'Run automated monthly salary calculations and generate draft batches.',
                    ],
                    'approve_payroll' => [
                        'label' => 'Approve Payroll',
                        'action' => 'special',
                        'description' => 'Formally approve monthly payroll batches for disbursement.',
                    ],
                    'mark_paid_payroll' => [
                        'label' => 'Mark Slips as Paid',
                        'action' => 'special',
                        'description' => 'Record salary bank transfers and mark payslips as disbursed.',
                    ],
                    'delete_payroll' => [
                        'label' => 'Delete / Rollback Batch',
                        'action' => 'delete',
                        'description' => 'Discard or recalculate pending payroll batch runs.',
                    ],
                    'manage_salary_structures' => [
                        'label' => 'Manage Salary Structures',
                        'action' => 'edit',
                        'description' => 'Configure base salary, housing, transport allowances, and deduction rates.',
                    ],
                ],
            ],

            'assets' => [
                'name' => 'Company Assets',
                'icon' => 'bi-laptop-fill',
                'description' => 'Physical hardware, equipment tracking, serials, and employee custodianship.',
                'permissions' => [
                    'view_assets' => [
                        'label' => 'View Company Asset Inventory',
                        'action' => 'view',
                        'description' => 'View all company assets, inventory totals, purchase costs, internal notes and assignment history. Grant only to authorised staff.',
                    ],
                    'view_own_assets' => [
                        'label' => 'View My Assigned Assets',
                        'action' => 'view',
                        'description' => 'View equipment currently assigned to the signed-in employee, without company inventory totals, costs or other employees’ records.',
                    ],
                    'create_assets' => [
                        'label' => 'Save / Register Asset',
                        'action' => 'create',
                        'description' => 'Add new equipment, laptops, and hardware items into company inventory.',
                    ],
                    'edit_assets' => [
                        'label' => 'Edit Asset Details',
                        'action' => 'edit',
                        'description' => 'Update equipment conditions, purchase costs, warranties, and specs.',
                    ],
                    'delete_assets' => [
                        'label' => 'Delete Asset',
                        'action' => 'delete',
                        'description' => 'Decommission or remove retired assets from active inventory.',
                    ],
                    'manage_assets' => [
                        'label' => 'Assign / Return Custodianship',
                        'action' => 'special',
                        'description' => 'Assign assets to employees or process returns into stock.',
                    ],
                ],
            ],

            'organization' => [
                'name' => 'Organization Structure',
                'icon' => 'bi-diagram-3-fill',
                'description' => 'Company branches, internal departments, and organizational job designations.',
                'permissions' => [
                    'view_organization' => [
                        'label' => 'View Organization Units',
                        'action' => 'view',
                        'description' => 'View corporate branches, departments, and designation hierarchies.',
                    ],
                    'create_organization' => [
                        'label' => 'Save / Create Units',
                        'action' => 'create',
                        'description' => 'Add new branches, departments, and job titles.',
                    ],
                    'edit_organization' => [
                        'label' => 'Edit Structure Units',
                        'action' => 'edit',
                        'description' => 'Modify unit names, department heads, and branch locations.',
                    ],
                    'delete_organization' => [
                        'label' => 'Delete Units',
                        'action' => 'delete',
                        'description' => 'Remove branches, departments, or designations with zero active dependencies.',
                    ],
                ],
            ],

            'reports' => [
                'name' => 'Analytics & Reports',
                'icon' => 'bi-pie-chart-fill',
                'description' => 'Workforce metrics, attendance heatmaps, payroll costs, and CSV/Excel exports.',
                'permissions' => [
                    'view_reports' => [
                        'label' => 'View Reports & Charts',
                        'action' => 'view',
                        'description' => 'View high-level executive KPIs, headcount trends, and department metrics.',
                    ],
                    'export_reports' => [
                        'label' => 'Export & Download Reports',
                        'action' => 'special',
                        'description' => 'Download detailed attendance, payroll, and employee reports to CSV or Excel.',
                    ],
                ],
            ],

            'audit_logs' => [
                'name' => 'Security Audit Trail',
                'icon' => 'bi-shield-lock-fill',
                'description' => 'Immutable audit history of all logins, credential updates, and record alterations.',
                'permissions' => [
                    'view_audit_logs' => [
                        'label' => 'View Audit Trail',
                        'action' => 'view',
                        'description' => 'Search and review security audit logs, IP addresses, and user activity.',
                    ],
                    'export_audit_logs' => [
                        'label' => 'Export Audit Logs',
                        'action' => 'special',
                        'description' => 'Export compliance audit trails for internal or external review.',
                    ],
                ],
            ],

            'settings' => [
                'name' => 'System Settings',
                'icon' => 'bi-gear-fill',
                'description' => 'Company profile, currency, timezone, and general system configuration.',
                'permissions' => [
                    'manage_settings' => [
                        'label' => 'Manage Organization Settings',
                        'action' => 'edit',
                        'description' => 'Configure company details, operating currency, and localization preferences.',
                    ],
                    'manage_billing' => ['label' => 'Manage Subscription & Billing', 'action' => 'special', 'description' => 'Review subscription prices, request licences and submit payments.'],
                    'manage_administration_accounts' => ['label' => 'Manage Administration Accounts', 'action' => 'special', 'description' => 'Manage named non-employee accounts and their assigned roles.'],
                ],
            ],

            'permissions' => [
                'name' => 'Roles & Permissions',
                'icon' => 'bi-key-fill',
                'description' => 'Access control policies, system roles, and granular module permissions matrix.',
                'permissions' => [
                    'manage_permissions' => [
                        'label' => 'Manage Roles & RBAC Matrix',
                        'action' => 'special',
                        'description' => 'Create custom roles, edit permissions, and assign access levels.',
                    ],
                ],
            ],
        ];
    }

    /**
     * Return a flattened list of all permission records ready for database seeding or syncing.
     *
     * @return array<int, array{name: string, group: string, created_at: Carbon, updated_at: Carbon}>
     */
    public static function getFlatPermissions(): array
    {
        $records = [];
        $now = now();

        foreach (self::getModules() as $groupKey => $module) {
            foreach ($module['permissions'] as $permKey => $permMeta) {
                $records[] = [
                    'name' => $permKey,
                    'group' => $groupKey,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        return $records;
    }

    /**
     * Map action badges with Bootstrap styling and friendly icons.
     *
     * @return array{badge: string, icon: string, label: string}
     */
    public static function getActionBadge(string $action): array
    {
        return match ($action) {
            'view' => ['badge' => 'bg-info bg-opacity-10 text-info border border-info border-opacity-25', 'icon' => 'bi-eye-fill', 'label' => 'View'],
            'create' => ['badge' => 'bg-success bg-opacity-10 text-success border border-success border-opacity-25', 'icon' => 'bi-plus-circle-fill', 'label' => 'Save / Create'],
            'edit' => ['badge' => 'bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25', 'icon' => 'bi-pencil-fill', 'label' => 'Edit'],
            'delete' => ['badge' => 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25', 'icon' => 'bi-trash-fill', 'label' => 'Delete'],
            default => ['badge' => 'bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25', 'icon' => 'bi-gear-fill', 'label' => 'Workflow Action'],
        };
    }
}
