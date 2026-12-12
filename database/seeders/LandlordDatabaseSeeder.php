<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Landlord\LandlordUser;
use App\Models\Landlord\Plan;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class LandlordDatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds for Landlord central database.
     */
    public function run(): void
    {
        $initialAdminPassword = app()->environment('testing')
            ? 'Password@123'
            : (string) config('demo.landlord_password', env('LANDLORD_ADMIN_INITIAL_PASSWORD'));

        if (strlen($initialAdminPassword) < 12) {
            throw new RuntimeException('Set LANDLORD_ADMIN_INITIAL_PASSWORD to a unique password of at least 12 characters before seeding the platform administrator.');
        }

        // 1. Create Default Super Admin
        LandlordUser::query()->updateOrCreate(
            ['email' => 'admin@hrms.test'],
            [
                'name' => 'Platform Super Admin',
                'password' => Hash::make($initialAdminPassword),
                'phone' => '+1 (555) 019-2834',
                'role' => 'super_admin',
                'is_active' => true,
            ]
        );

        // 2. Create Default Subscription Plans
        Plan::query()->updateOrCreate(
            ['slug' => 'starter'],
            [
                'name' => 'Starter Plan',
                'description' => 'Essential employee, attendance, and leave management for small teams.',
                'max_employees' => 15,
                'features' => [
                    'employee_management' => true,
                    'attendance_tracking' => true,
                    'leave_management' => true,
                    'document_vault' => false,
                    'payroll_processing' => false,
                    'custom_roles' => false,
                ],
                'is_active' => true,
            ]
        );

        Plan::query()->updateOrCreate(
            ['slug' => 'professional'],
            [
                'name' => 'Professional Plan',
                'description' => 'Employee management and payroll tools for growing teams.',
                'max_employees' => 50,
                'features' => [
                    'employee_management' => true,
                    'attendance_tracking' => true,
                    'leave_management' => true,
                    'document_vault' => true,
                    'payroll_processing' => true,
                    'custom_roles' => false,
                ],
                'is_active' => true,
            ]
        );

        Plan::query()->updateOrCreate(
            ['slug' => 'enterprise'],
            [
                'name' => 'Enterprise Plan',
                'description' => 'Advanced people management with custom permissions and multiple branches.',
                'max_employees' => -1,
                'features' => [
                    'employee_management' => true,
                    'attendance_tracking' => true,
                    'leave_management' => true,
                    'document_vault' => true,
                    'payroll_processing' => true,
                    'custom_roles' => true,
                    'multi_branch' => true,
                    'audit_logs' => true,
                ],
                'is_active' => true,
            ]
        );

    }
}
