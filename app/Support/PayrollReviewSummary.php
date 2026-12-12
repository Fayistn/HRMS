<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Tenant\Payroll;

/** Read-only presentation of saved review issues; never changes approval rules. */
final class PayrollReviewSummary
{
    public static function groups(Payroll $payroll): array
    {
        $names = [];
        foreach ($payroll->salarySlips as $slip) {
            $code = $slip->employee_snapshot['code'] ?? $slip->employee?->employee_code;
            if ($code) {
                $names[$code] = $slip->employee_snapshot['name'] ?? $slip->employee?->full_name ?? $code;
            }
        }
        $groups = [];
        foreach ($payroll->review_issues ?? [] as $issue) {
            $parts = explode(': ', $issue, 2);
            [$code, $message] = count($parts) === 2 ? $parts : ['Company checks', $issue];
            $groups[$code] ??= ['code' => $code, 'name' => $names[$code] ?? $code, 'ot' => 0, 'attendance' => 0, 'salary' => 0, 'other' => 0, 'issues' => []];
            $groups[$code]['issues'][] = $message;
            if (str_contains($message, 'confirm payable OT minutes before payroll approval.')) {
                $groups[$code]['ot']++;
            } elseif (preg_match('/^(\d+) working days need attendance or approved leave\.$/', $message, $matches)) {
                $groups[$code]['attendance'] += (int) $matches[1];
            } elseif (str_contains($message, 'salary revision') || str_contains($message, 'salary setup')) {
                $groups[$code]['salary']++;
            } else {
                $groups[$code]['other']++;
            }
        }

        return array_values($groups);
    }
}
