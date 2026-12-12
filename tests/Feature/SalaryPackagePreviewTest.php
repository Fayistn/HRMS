<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Landlord\Subscription;
use App\Models\Landlord\Tenant;
use App\Models\Tenant\AuditLog;
use App\Models\Tenant\Employee;
use App\Models\Tenant\Role;
use App\Models\Tenant\SalaryRevision;
use App\Models\Tenant\User;
use App\Models\Tenant\WorkSchedule;
use App\Services\Tenant\SalaryChangeHistoryService;
use App\Services\Tenant\SalaryHistoryService;
use App\Services\TenantService;
use Carbon\Carbon;
use Tests\TestCase;

class SalaryPackagePreviewTest extends TestCase
{
    private Tenant $tenant;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-10-11 10:00:00', 'Asia/Kolkata'));
        $this->tenant = Tenant::create(['company_name' => 'Preview Corp', 'slug' => 'packagepreview', 'database_name' => 'hrms_tenant_packagepreview',
            'contact_email' => 'admin@preview.test', 'country' => 'India', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata', 'status' => 'active']);
        Subscription::create(['tenant_id' => $this->tenant->id, 'plan_id' => 1, 'status' => 'active', 'starts_at' => now(), 'expires_at' => now()->addMonth()]);
        resolve(TenantService::class)->provisionTenant($this->tenant);
        $this->post('http://packagepreview.localhost:8000/login', ['email' => 'admin@preview.test', 'password' => 'Password@123'])->assertSessionHasNoErrors();
        resolve(TenantService::class)->switchToTenant($this->tenant);
        $this->employee = Employee::firstOrFail();
        $this->employee->update(['joining_date' => '2026-01-01', 'basic_salary' => '18000.00']);
    }

    protected function tearDown(): void
    {
        resolve(TenantService::class)->deleteTestingTenantDatabase($this->tenant);
        parent::tearDown();
    }

    private function revision(string $date, ?array $policy = null, string $basic = '18000'): SalaryRevision
    {
        return SalaryRevision::create(['employee_id' => $this->employee->id, 'effective_from' => $date,
            'components' => resolve(SalaryHistoryService::class)->components(['basic_salary' => $basic]),
            'overtime_policy' => $policy, 'reason' => 'Test package', 'created_by' => User::firstOrFail()->id]);
    }

    private function url(string $date): string
    {
        return 'http://packagepreview.localhost:8000/salary-structures/'.$this->employee->id.'/package?date='.$date;
    }

    public function test_backdated_ot_is_shown_only_in_its_period_and_reads_do_not_write(): void
    {
        $october = $this->revision('2026-10-01', null, '24000');
        $september = $this->revision('2026-09-01', ['enabled' => true, 'hourly_rate' => '120.00']);
        $savedRows = SalaryRevision::all()->map->getRawOriginal()->all();
        $savedEmployee = $this->employee->fresh()->getRawOriginal();
        $auditCount = AuditLog::count();
        $this->getJson($this->url('2026-09-30'))->assertOk()->assertJsonPath('revision_id', $september->id)
            ->assertJsonPath('period.to', '2026-09-30')->assertJsonPath('overtime_policy.hourly_rate', '120.00');
        $this->getJson($this->url('2026-10-01'))->assertOk()->assertJsonPath('revision_id', $october->id)
            ->assertJsonPath('components.basic_salary', '24000.00')->assertJsonPath('overtime_policy.enabled', false);
        $this->get('http://packagepreview.localhost:8000/employees/salary-benefits')->assertOk()
            ->assertSee('Current OT / hour')->assertSee('From 01 Oct 2026')->assertSee('01 Sep 2026')
            ->assertSee('What changed')->assertDontSee('Replaced by a later save')->assertSee('salary-package-notice');
        $this->assertSame($savedRows, SalaryRevision::all()->map->getRawOriginal()->all());
        $this->assertSame($savedEmployee, $this->employee->fresh()->getRawOriginal());
        $this->assertSame($auditCount, AuditLog::count());
    }

    public function test_same_date_latest_package_wins_and_future_period_is_labelled(): void
    {
        $replaced = $this->revision('2026-09-01', ['enabled' => true, 'hourly_rate' => '100.00']);
        $winner = $this->revision('2026-09-01', ['enabled' => true, 'hourly_rate' => '120.25']);
        $future = $this->revision('2026-11-01', ['enabled' => false, 'hourly_rate' => '0.00']);
        $this->getJson($this->url('2026-10-11'))->assertOk()->assertJsonPath('revision_id', $winner->id)
            ->assertJsonPath('period.to', '2026-10-31')->assertJsonPath('overtime_policy.hourly_rate', '120.25');
        $periods = resolve(SalaryHistoryService::class)->revisionPeriods(SalaryRevision::all());
        $this->assertSame($winner->id, $periods[$replaced->id]['replaced_by']);
        $this->assertSame('Replaced', $periods[$replaced->id]['status']);
        $this->assertSame('Scheduled', $periods[$future->id]['status']);
        $this->get('http://packagepreview.localhost:8000/employees/salary-benefits')->assertOk()
            ->assertSee('01 Nov 2026')->assertSee('What changed')->assertDontSee('Replaced by a later save');
    }

    public function test_saving_salary_then_ot_shows_both_current_values_and_distinct_history_changes(): void
    {
        $this->revision('2026-10-01');
        $endpoint = 'http://packagepreview.localhost:8000/salary-structures/'.$this->employee->id;
        $this->put($endpoint, ['effective_from' => '2026-10-01', 'basic_salary' => '19800', 'reason' => 'Salary hike'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $hike = SalaryRevision::latest('id')->firstOrFail();
        $this->put($endpoint, ['effective_from' => '2026-10-01', 'basic_salary' => '19800', 'reason' => 'OT changed',
            'overtime_enabled' => 1, 'overtime_hourly_rate' => '50'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $ot = SalaryRevision::latest('id')->firstOrFail();
        $saved = SalaryRevision::all()->map->getRawOriginal()->all();
        $history = resolve(SalaryChangeHistoryService::class)->describe(SalaryRevision::all());
        $this->assertSame(['Salary'], $history[$hike->id]['categories']);
        $this->assertSame(['Overtime'], $history[$ot->id]['categories']);
        $this->getJson($this->url('2026-10-11'))->assertOk()->assertJsonPath('components.basic_salary', '19800.00')
            ->assertJsonPath('overtime_policy.hourly_rate', '50.00');
        $this->get('http://packagepreview.localhost:8000/employees/salary-benefits')->assertOk()
            ->assertSee('Current salary &amp; benefits', false)->assertSee('19,800.00')->assertSee('18,000.00')
            ->assertSee('INR 50.00/hour')->assertSee('Salary hike')->assertSee('OT changed')
            ->assertSee('What changed')->assertDontSee('Replaced by a later save');
        $this->assertSame($saved, SalaryRevision::all()->map->getRawOriginal()->all());
    }

    public function test_percentage_prefill_preserves_rule_and_previews_the_selected_month(): void
    {
        $this->revision('2026-09-01', ['enabled' => true, 'rate_method' => 'percentage', 'rate_basis' => 'calendar_schedule', 'percentage' => '150.00']);
        $this->getJson($this->url('2026-09-15'))->assertOk()->assertJsonPath('overtime_policy.percentage', '150.00')
            ->assertJsonPath('overtime_display.hourly_rate', '112.50');
        $this->getJson($this->url('2026-10-15'))->assertOk()->assertJsonPath('overtime_display.hourly_rate', '108.87');
    }

    public function test_missing_schedule_retains_the_saved_percentage_with_a_clear_error(): void
    {
        $this->revision('2026-09-01', ['enabled' => true, 'rate_method' => 'percentage', 'rate_basis' => 'calendar_schedule', 'percentage' => '150.00']);
        WorkSchedule::query()->update(['is_active' => false]);
        $this->getJson($this->url('2026-09-15'))->assertOk()->assertJsonPath('overtime_policy.percentage', '150.00')
            ->assertJsonPath('overtime_display.hourly_rate', null)->assertJsonStructure(['overtime_display' => ['error']]);
    }

    public function test_uncovered_dates_do_not_borrow_a_later_package_and_legacy_starters_are_explicit(): void
    {
        $this->getJson($this->url('2026-09-01'))->assertOk()->assertJsonPath('source', 'starter')
            ->assertJsonPath('components.basic_salary', '18000.00')->assertJsonPath('overtime_policy.enabled', false);
        $this->revision('2026-10-01', ['enabled' => true, 'hourly_rate' => '120.00']);
        $this->getJson($this->url('2026-09-01'))->assertOk()->assertJsonPath('source', 'uncovered')
            ->assertJsonPath('components.basic_salary', '0.00')->assertJsonPath('revision_id', null)
            ->assertJsonPath('overtime_policy.enabled', false);
    }

    public function test_archived_revision_is_not_used_and_dates_are_validated(): void
    {
        $first = $this->revision('2026-09-01', ['enabled' => true, 'hourly_rate' => '100.00']);
        $this->revision('2026-09-01', ['enabled' => true, 'hourly_rate' => '150.00'])->delete();
        $this->getJson($this->url('2026-09-01'))->assertOk()->assertJsonPath('revision_id', $first->id);
        $this->getJson($this->url('2026-02-30'))->assertUnprocessable();
        $this->getJson('http://packagepreview.localhost:8000/salary-structures/999999/package?date=2026-09-01')->assertNotFound();
    }

    public function test_employees_and_wrong_tenant_sessions_cannot_read_salary_packages(): void
    {
        $user = User::firstOrFail()->replicate();
        $user->id = User::firstOrFail()->id;
        $user->role_id = Role::where('name', 'Employee')->firstOrFail()->id;
        $user->unsetRelation('role');
        $this->actingAs($user)->getJson($this->url('2026-09-01'))->assertForbidden();
        $this->actingAs(User::firstOrFail())->withSession(['authenticated_tenant_id' => $this->tenant->id + 999]);
        $this->getJson($this->url('2026-09-01'))->assertForbidden();
    }
}
