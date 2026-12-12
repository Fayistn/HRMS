<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Landlord\Tenant;
use App\Models\Tenant\Employee;
use App\Services\Tenant\EmployeeCapacityService;
use App\Services\Tenant\PayrollPeriodGuard;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use LogicException;
use RuntimeException;

class TenantService
{
    /**
     * The currently active tenant instance.
     */
    protected ?Tenant $currentTenant = null;

    /**
     * Get the currently active tenant.
     */
    public function getTenant(): ?Tenant
    {
        return $this->currentTenant;
    }

    /**
     * Switch application database connection dynamically to a specific tenant.
     *
     * @throws RuntimeException
     */
    public function switchToTenant(Tenant $tenant): void
    {
        $databaseName = $tenant->database_name;

        if (empty($databaseName)) {
            throw new RuntimeException("Tenant [{$tenant->company_name}] does not have a database specified.");
        }

        $databasePath = $this->resolveTenantDatabase($databaseName);

        // 1. Purge any previous tenant connection cached in PDO
        DB::purge('tenant');

        // 2. Set dynamic database configuration
        Config::set('database.connections.tenant.database', $databasePath);

        // 3. Reconnect to the tenant database
        DB::reconnect('tenant');

        // 4. Set tenant connection as default for this request lifecycle
        Schema::connection('tenant')->getConnection()->reconnect();
        DB::setDefaultConnection('tenant');

        $this->currentTenant = $tenant;
    }

    /**
     * Switch connection back to the central Landlord database.
     */
    public function switchToLandlord(): void
    {
        DB::purge('tenant');
        DB::setDefaultConnection('landlord');
        $this->currentTenant = null;
    }

    /**
     * Physically create a new MySQL database for a tenant.
     */
    public function createDatabaseIfNotExists(string $databaseName): bool
    {
        $sanitizedDbName = $this->sanitizeDatabaseName($databaseName);

        if (empty($sanitizedDbName)) {
            throw new RuntimeException("Invalid database name provided: {$databaseName}");
        }

        if ($this->usesSqliteTenantConnection()) {
            $databasePath = $this->resolveTenantDatabase($sanitizedDbName);
            File::ensureDirectoryExists(dirname($databasePath));

            if (! File::exists($databasePath)) {
                File::put($databasePath, '');
            }

            return true;
        }

        $charset = Config::get('database.connections.landlord.charset', 'utf8mb4');
        $collation = Config::get('database.connections.landlord.collation', 'utf8mb4_unicode_ci');

        $statement = "CREATE DATABASE IF NOT EXISTS `{$sanitizedDbName}` CHARACTER SET {$charset} COLLATE {$collation};";

        return DB::connection('landlord')->statement($statement);
    }

    /**
     * Delete an isolated SQLite tenant database created by the automated test suite.
     *
     * This safeguard intentionally refuses to run outside the test environment. Real
     * tenant databases must be archived through an explicit operational procedure.
     */
    public function deleteTestingTenantDatabase(Tenant $tenant): void
    {
        if (! app()->environment('testing') || ! $this->usesSqliteTenantConnection()) {
            throw new LogicException('Only disposable SQLite tenant databases may be deleted by automated tests.');
        }

        DB::purge('tenant');
        File::delete($this->resolveTenantDatabase($tenant->database_name));
    }

    /**
     * Run tenant migrations on the specified tenant database.
     *
     * @return int Exit code of artisan migrate
     */
    public function runTenantMigrations(Tenant $tenant): int
    {
        $this->switchToTenant($tenant);

        return Artisan::call('migrate', [
            '--database' => 'tenant',
            '--path' => 'database/migrations/tenant',
            '--force' => true,
        ]);
    }

    /**
     * Fully provision a tenant database (migrations, seeders, default Company Admin).
     *
     * @throws RuntimeException
     */
    public function provisionTenant(Tenant $tenant, ?string $initialAdminPassword = null, bool $employeeAdministrator = true): void
    {
        $initialAdminPassword = $this->resolveInitialAdminPassword($initialAdminPassword);

        try {
            $this->createDatabaseIfNotExists($tenant->database_name);

            $migrationExitCode = $this->runTenantMigrations($tenant);
            if ($migrationExitCode !== 0) {
                throw new RuntimeException('Tenant database migrations failed: '.Artisan::output());
            }

            $seederExitCode = Artisan::call('db:seed', [
                '--class' => 'Database\\Seeders\\TenantDatabaseSeeder',
                '--database' => 'tenant',
                '--force' => true,
            ]);
            if ($seederExitCode !== 0) {
                throw new RuntimeException('Tenant database seeding failed: '.Artisan::output());
            }

            $this->provisionCompanyAdmin($tenant, $initialAdminPassword, $employeeAdministrator);
        } finally {
            $this->switchToLandlord();
        }
    }

    /**
     * Reset the primary Company Admin password in an existing tenant database.
     *
     * @return array{id: int, name: string, email: string}
     */
    public function resetPrimaryCompanyAdminPassword(Tenant $tenant, string $newPassword): array
    {
        try {
            $this->switchToTenant($tenant);

            $administrator = DB::connection('tenant')->table('users')
                ->join('roles', 'users.role_id', '=', 'roles.id')
                ->leftJoin('employees', 'users.employee_id', '=', 'employees.id')
                ->where('roles.name', 'Company Admin')
                ->orderByRaw('CASE WHEN employees.employee_code = ? THEN 0 ELSE 1 END', ['EMP-0001'])
                ->orderBy('users.id')
                ->select('users.id', 'users.name', 'users.email')
                ->first();

            if (! $administrator) {
                throw new RuntimeException('The provisioned Company Admin account could not be found.');
            }

            DB::connection('tenant')->table('users')
                ->where('id', $administrator->id)
                ->update([
                    'password' => Hash::make($newPassword),
                    'updated_at' => now(),
                ]);

            return [
                'id' => (int) $administrator->id,
                'name' => (string) $administrator->name,
                'email' => (string) $administrator->email,
            ];
        } finally {
            $this->switchToLandlord();
        }
    }

    /**
     * Keep the central contact email, primary Company Admin login, and linked
     * employee profile aligned for a provisioned workspace.
     *
     * @return array{id: int, employee_id: int|null, previous_login_email: string, previous_employee_email: string|null, new_email: string, changed: bool}
     */
    public function synchronizePrimaryCompanyAdminEmail(Tenant $tenant, string $newEmail): array
    {
        $newEmail = strtolower(trim($newEmail));

        try {
            $this->switchToTenant($tenant);

            $administrator = DB::connection('tenant')->table('users')
                ->join('roles', 'users.role_id', '=', 'roles.id')
                ->leftJoin('employees', 'users.employee_id', '=', 'employees.id')
                ->where('roles.name', 'Company Admin')
                ->orderByRaw('CASE WHEN employees.employee_code = ? THEN 0 ELSE 1 END', ['EMP-0001'])
                ->orderBy('users.id')
                ->select('users.id', 'users.employee_id', 'users.email', 'employees.email as employee_email')
                ->first();

            if (! $administrator) {
                throw new InvalidArgumentException('The provisioned primary Company Admin account could not be found.');
            }

            $conflictingUser = DB::connection('tenant')->table('users')
                ->where('email', $newEmail)
                ->where('id', '!=', $administrator->id)
                ->exists();

            if ($conflictingUser) {
                throw new InvalidArgumentException('That email already belongs to another login account in this company.');
            }

            if ($administrator->employee_id) {
                $conflictingEmployee = DB::connection('tenant')->table('employees')
                    ->where('email', $newEmail)
                    ->where('id', '!=', $administrator->employee_id)
                    ->exists();

                if ($conflictingEmployee) {
                    throw new InvalidArgumentException('That email already belongs to another employee in this company.');
                }
            }

            $snapshot = [
                'id' => (int) $administrator->id,
                'employee_id' => $administrator->employee_id ? (int) $administrator->employee_id : null,
                'previous_login_email' => (string) $administrator->email,
                'previous_employee_email' => $administrator->employee_email !== null ? (string) $administrator->employee_email : null,
                'new_email' => $newEmail,
                'changed' => strcasecmp((string) $administrator->email, $newEmail) !== 0
                    || ($administrator->employee_id && strcasecmp((string) $administrator->employee_email, $newEmail) !== 0),
            ];

            if ($snapshot['changed']) {
                DB::connection('tenant')->transaction(function () use ($administrator, $newEmail): void {
                    DB::connection('tenant')->table('users')->where('id', $administrator->id)->update([
                        'email' => $newEmail,
                        'updated_at' => now(),
                    ]);

                    if ($administrator->employee_id) {
                        DB::connection('tenant')->table('employees')->where('id', $administrator->employee_id)->update([
                            'email' => $newEmail,
                            'updated_at' => now(),
                        ]);
                    }
                });
            }

            return $snapshot;
        } finally {
            $this->switchToLandlord();
        }
    }

    /**
     * Compensate a failed central company update after a tenant email change.
     *
     * @param  array{id: int, employee_id: int|null, previous_login_email: string, previous_employee_email: string|null}  $snapshot
     */
    public function restorePrimaryCompanyAdminEmail(Tenant $tenant, array $snapshot): void
    {
        try {
            $this->switchToTenant($tenant);

            DB::connection('tenant')->transaction(function () use ($snapshot): void {
                DB::connection('tenant')->table('users')->where('id', $snapshot['id'])->update([
                    'email' => $snapshot['previous_login_email'],
                    'updated_at' => now(),
                ]);

                if ($snapshot['employee_id']) {
                    DB::connection('tenant')->table('employees')->where('id', $snapshot['employee_id'])->update([
                        'email' => $snapshot['previous_employee_email'],
                        'updated_at' => now(),
                    ]);
                }
            });
        } finally {
            $this->switchToLandlord();
        }
    }

    /**
     * Create the first Company Admin login, with an employee record only when selected.
     */
    protected function provisionCompanyAdmin(Tenant $tenant, string $initialAdminPassword, bool $employeeAdministrator = true): void
    {
        $this->switchToTenant($tenant);

        DB::connection('tenant')->transaction(function () use ($tenant, $initialAdminPassword, $employeeAdministrator) {
            resolve(PayrollPeriodGuard::class)->lock();
            // Check if Company Admin role exists
            $adminRole = DB::connection('tenant')->table('roles')
                ->where('name', 'Company Admin')
                ->first();

            if (! $adminRole) {
                throw new RuntimeException('Company Admin role not found in tenant database.');
            }

            $existingUser = DB::connection('tenant')->table('users')
                ->where('email', $tenant->contact_email)
                ->first();

            if ($existingUser) {
                return;
            }

            $employeeId = null;
            if ($employeeAdministrator) {
                $employee = DB::connection('tenant')->table('employees')
                    ->where('email', $tenant->contact_email)
                    ->first();

                if (! $employee) {
                    resolve(EmployeeCapacityService::class)->assertCanCreate('active');
                    $contactName = trim((string) $tenant->contact_name);
                    $nameParts = preg_split('/\s+/', $contactName, 2) ?: [];
                    $firstName = trim((string) ($nameParts[0] ?? '')) ?: $tenant->company_name;
                    $lastName = trim((string) ($nameParts[1] ?? '')) ?: 'Admin';
                    $employeeCodeInUse = DB::connection('tenant')->table('employees')
                        ->where('employee_code', 'EMP-0001')
                        ->exists();

                    if ($employeeCodeInUse) {
                        throw new RuntimeException('Cannot provision the Company Admin because employee code EMP-0001 is already in use.');
                    }

                    $employeeId = DB::connection('tenant')->table('employees')->insertGetId([
                        'employee_code' => 'EMP-0001',
                        'first_name' => $firstName,
                        'last_name' => $lastName,
                        'email' => $tenant->contact_email,
                        'joining_date' => now()->toDateString(),
                        'employment_type' => 'full_time',
                        'employment_status' => 'active',
                        'payroll_enabled' => false,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } else {
                    $employeeId = $employee->id;
                }
            }
            resolve(EmployeeCapacityService::class)->assertCanActivateUser(null, $employeeId ? Employee::find($employeeId) : null);

            DB::connection('tenant')->table('users')->insert([
                'name' => $tenant->contact_name ?: $tenant->company_name.' Admin',
                'email' => $tenant->contact_email,
                'password' => Hash::make($initialAdminPassword),
                'role_id' => $adminRole->id,
                'employee_id' => $employeeId,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    /**
     * Resolve a connection database value without weakening production isolation.
     */
    private function resolveTenantDatabase(string $databaseName): string
    {
        if (! $this->usesSqliteTenantConnection()) {
            return $databaseName;
        }

        if (! app()->environment('testing')) {
            throw new RuntimeException('SQLite tenant databases are supported only by the isolated automated test environment.');
        }

        return storage_path('framework/testing/tenants/'.$this->sanitizeDatabaseName($databaseName).'.sqlite');
    }

    /**
     * Check whether the active tenant connection uses SQLite.
     */
    private function usesSqliteTenantConnection(): bool
    {
        return Config::get('database.connections.tenant.driver') === 'sqlite';
    }

    /**
     * Limit tenant database identifiers to safe database and file-name characters.
     */
    private function sanitizeDatabaseName(string $databaseName): string
    {
        return (string) preg_replace('/[^a-zA-Z0-9_]/', '', $databaseName);
    }

    /**
     * Require a unique initial password in production while keeping feature tests deterministic.
     */
    private function resolveInitialAdminPassword(?string $initialAdminPassword): string
    {
        if (app()->environment('testing')) {
            return $initialAdminPassword ?? 'Password@123';
        }

        if ($initialAdminPassword === null || strlen($initialAdminPassword) < 12) {
            throw new RuntimeException('A unique Company Admin password of at least 12 characters is required to provision a tenant.');
        }

        return $initialAdminPassword;
    }
}
