<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;

class SavePayrollAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check() && auth()->user()->hasPermission('process_payroll');
    }

    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'integer', 'exists:tenant.employees,id'],
            'kind' => ['required', 'in:earning,deduction'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999.99', 'decimal:0,2'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }
}
