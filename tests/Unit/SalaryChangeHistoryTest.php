<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Tenant\SalaryRevision;
use App\Services\Tenant\SalaryChangeHistoryService;
use PHPUnit\Framework\TestCase;

class SalaryChangeHistoryTest extends TestCase
{
    private function revision(int $id, string $date, array $components, ?array $ot = null, int $employee = 1): SalaryRevision
    {
        $revision = new SalaryRevision;
        $revision->setDateFormat('Y-m-d H:i:s');
        $revision->forceFill(['id' => $id, 'employee_id' => $employee, 'effective_from' => $date,
            'components' => $components, 'overtime_policy' => $ot]);

        return $revision;
    }

    public function test_salary_hike_and_ot_change_are_separate_events_without_cancelling_the_hike(): void
    {
        $baseline = $this->revision(1, '2026-10-01', ['basic_salary' => '18000']);
        $hike = $this->revision(2, '2026-10-01', ['basic_salary' => '19800']);
        $ot = $this->revision(3, '2026-10-01', ['basic_salary' => '19800'], ['enabled' => true, 'hourly_rate' => '50']);
        $original = $ot->getAttributes();
        $history = (new SalaryChangeHistoryService)->describe(collect([$ot, $baseline, $hike]));
        $this->assertSame(['Salary'], $history[2]['categories']);
        $this->assertSame('18000.00', $history[2]['changes'][0]['before']);
        $this->assertSame('19800.00', $history[2]['changes'][0]['after']);
        $this->assertSame(['Overtime'], $history[3]['categories']);
        $this->assertSame(['overtime_policy'], array_column($history[3]['changes'], 'field'));
        $this->assertSame(['enabled' => false], $history[3]['changes'][0]['before']);
        $this->assertSame('50.00', $history[3]['changes'][0]['after']['hourly_rate']);
        $this->assertSame($original, $ot->getAttributes());
    }

    public function test_allowances_and_deductions_show_all_changed_fields_and_zero_resets(): void
    {
        $first = $this->revision(1, '2026-09-01', ['basic_salary' => '18000', 'housing_allowance' => '1000', 'tax_deduction' => '500']);
        $next = $this->revision(2, '2026-10-01', ['basic_salary' => '18000', 'housing_allowance' => '0', 'tax_deduction' => '700', 'other_deductions' => '100']);
        $event = (new SalaryChangeHistoryService)->describe(collect([$first, $next]))[2];
        $this->assertSame(['Allowances', 'Deductions'], $event['categories']);
        $this->assertSame(['housing_allowance', 'tax_deduction', 'other_deductions'], array_column($event['changes'], 'field'));
        $this->assertSame('0.00', $event['changes'][0]['after']);
        $this->assertSame('500.00', $event['changes'][1]['before']);
        $this->assertSame('700.00', $event['changes'][1]['after']);
    }

    public function test_backdated_and_future_saves_do_not_rewrite_earlier_comparisons(): void
    {
        $baseline = $this->revision(1, '2026-08-01', ['basic_salary' => '18000']);
        $october = $this->revision(2, '2026-10-01', ['basic_salary' => '19800']);
        $future = $this->revision(3, '2026-12-01', ['basic_salary' => '25000']);
        $backdated = $this->revision(4, '2026-09-01', ['basic_salary' => '19000']);
        $service = new SalaryChangeHistoryService;
        $before = $service->describe(collect([$baseline, $october, $future]));
        $after = $service->describe(collect([$backdated, $future, $october, $baseline]));
        $this->assertSame($before[2], $after[2]);
        $this->assertSame($before[3], $after[3]);
        $this->assertSame(1, $after[4]['compared_with_id']);
        $this->assertSame('18000.00', $after[4]['changes'][0]['before']);
    }

    public function test_percentage_rule_and_salary_change_are_not_confused_with_each_other(): void
    {
        $policy = ['enabled' => true, 'rate_method' => 'percentage', 'rate_basis' => 'calendar_schedule', 'percentage' => '150'];
        $first = $this->revision(1, '2026-09-01', ['basic_salary' => '18000'], $policy);
        $hike = $this->revision(2, '2026-10-01', ['basic_salary' => '19800'], $policy);
        $newPolicy = array_replace($policy, ['percentage' => '200.00']);
        $ot = $this->revision(3, '2026-10-01', ['basic_salary' => '19800'], $newPolicy);
        $history = (new SalaryChangeHistoryService)->describe(collect([$first, $hike, $ot]));
        $this->assertSame(['Salary'], $history[2]['categories']);
        $this->assertSame(['Overtime'], $history[3]['categories']);
        $this->assertSame('150.00', $history[3]['changes'][0]['before']['percentage']);
        $this->assertSame('200.00', $history[3]['changes'][0]['after']['percentage']);
        $this->assertArrayNotHasKey('hourly_rate', $history[3]['changes'][0]['after']);
    }

    public function test_ot_disable_and_legacy_basis_changes_are_visible(): void
    {
        $legacy = ['enabled' => true, 'rate_method' => 'percentage', 'percentage' => '150', 'base_monthly_hours' => '240', 'hourly_rate' => '112.50'];
        $first = $this->revision(1, '2026-09-01', ['basic_salary' => '18000'], $legacy);
        $next = $this->revision(2, '2026-10-01', ['basic_salary' => '18000'], array_replace($legacy, ['base_monthly_hours' => '220']));
        $disabled = $this->revision(3, '2026-10-01', ['basic_salary' => '18000'], ['enabled' => false, 'hourly_rate' => '0']);
        $history = (new SalaryChangeHistoryService)->describe(collect([$first, $next, $disabled]));
        $this->assertSame('240.00', $history[2]['changes'][0]['before']['base_monthly_hours']);
        $this->assertSame('220.00', $history[2]['changes'][0]['after']['base_monthly_hours']);
        $this->assertSame(['Overtime'], $history[3]['categories']);
        $this->assertSame(['enabled' => false], $history[3]['changes'][0]['after']);
    }

    public function test_identical_values_and_disabled_ot_representations_are_not_false_changes(): void
    {
        $first = $this->revision(1, '2026-09-01', ['basic_salary' => 18000]);
        $next = $this->revision(2, '2026-10-01', ['basic_salary' => '18000.00'], ['enabled' => false, 'hourly_rate' => '0.00']);
        $event = (new SalaryChangeHistoryService)->describe(collect([$first, $next]))[2];
        $this->assertSame(['No value changes'], $event['categories']);
        $this->assertSame([], $event['changes']);
    }

    public function test_first_packages_do_not_borrow_other_employee_values_or_invent_before_amounts(): void
    {
        $employeeOne = $this->revision(1, '2026-09-01', ['basic_salary' => '18000']);
        $employeeTwo = $this->revision(2, '2026-10-01', ['basic_salary' => '50000'], employee: 2);
        $history = (new SalaryChangeHistoryService)->describe(collect([$employeeOne, $employeeTwo]));
        $this->assertSame(['Package recorded'], $history[2]['categories']);
        $this->assertNull($history[2]['compared_with_id']);
        $this->assertNull($history[2]['changes'][0]['before']);
        $this->assertSame('50000.00', $history[2]['changes'][0]['after']);
        $this->assertCount(1, $history[2]['changes']);
    }
}
