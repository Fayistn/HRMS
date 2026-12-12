<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSalaryStructureRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return auth()->check() && (
            auth()->user()->hasPermission('manage_salary_structures') ||
            auth()->user()->hasPermission('process_payroll') ||
            auth()->user()->hasPermission('manage_settings') ||
            auth()->user()->hasPermission('manage_employees')
        );
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'effective_from' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:500'],
            'overtime_enabled' => ['sometimes', 'boolean'],
            'overtime_rate_method' => [Rule::excludeIf(fn (): bool => ! $this->boolean('overtime_enabled')), 'sometimes', 'required', Rule::in(['fixed', 'percentage'])],
            'overtime_hourly_rate' => [Rule::excludeIf(fn (): bool => ! $this->boolean('overtime_enabled') || $this->input('overtime_rate_method') === 'percentage'), 'required', 'numeric', 'gt:0', 'max:999999999.99', 'decimal:0,2'],
            'overtime_percentage' => [Rule::excludeIf(fn (): bool => ! $this->boolean('overtime_enabled') || $this->input('overtime_rate_method') !== 'percentage'), 'required', 'numeric', 'gt:0', 'max:1000', 'decimal:0,2'],
            'overtime_schedule_token' => [Rule::excludeIf(fn (): bool => ! $this->boolean('overtime_enabled') || $this->input('overtime_rate_method') !== 'percentage'), 'sometimes', 'required', 'string', 'size:64'],
            'basic_salary' => ['required', 'numeric', 'min:0', 'max:999999999.99', 'decimal:0,2'],
            'housing_allowance' => ['nullable', 'numeric', 'min:0', 'max:999999999.99', 'decimal:0,2'],
            'transport_allowance' => ['nullable', 'numeric', 'min:0', 'max:999999999.99', 'decimal:0,2'],
            'medical_allowance' => ['nullable', 'numeric', 'min:0', 'max:999999999.99', 'decimal:0,2'],
            'other_allowances' => ['nullable', 'numeric', 'min:0', 'max:999999999.99', 'decimal:0,2'],
            'tax_deduction' => ['nullable', 'numeric', 'min:0', 'max:999999999.99', 'decimal:0,2'],
            'provident_fund_pension' => ['nullable', 'numeric', 'min:0', 'max:999999999.99', 'decimal:0,2'],
            'other_deductions' => ['nullable', 'numeric', 'min:0', 'max:999999999.99', 'decimal:0,2'],
        ];
    }
}
