<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use App\Models\Tenant\Employee;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEmployeeRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return auth()->check() && (auth()->user()->hasPermission('edit_employees') || auth()->user()->hasPermission('manage_employees'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $employeeId = $this->route('employee') instanceof Employee
            ? $this->route('employee')->id
            : $this->route('employee');

        return [
            // Personal & Contact Info
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('tenant.employees', 'email')->whereNull('deleted_at')->ignore($employeeId),
            ],
            'personal_email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'gender' => ['nullable', Rule::in(['male', 'female', 'other'])],
            'nationality' => ['nullable', 'string', 'max:100'],
            'date_of_birth' => ['nullable', 'date'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:10240'],

            // Emergency Contacts
            'emergency_contact_name' => ['nullable', 'string', 'max:150'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:50'],
            'emergency_contact_relation' => ['nullable', 'string', 'max:50'],

            // Addresses
            'current_address' => ['nullable', 'string'],
            'permanent_address' => ['nullable', 'string'],

            // Job & Organization
            'employee_code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('tenant.employees', 'employee_code')->whereNull('deleted_at')->ignore($employeeId),
            ],
            'branch_id' => ['nullable', 'exists:tenant.branches,id'],
            'department_id' => ['nullable', 'exists:tenant.departments,id'],
            'designation_id' => ['nullable', 'exists:tenant.designations,id'],
            'reporting_manager_id' => [
                'nullable',
                'exists:tenant.employees,id',
                'not_in:'.$employeeId, // Cannot report to oneself
            ],
            'joining_date' => ['required', 'date'],
            'payroll_enabled' => ['nullable', 'boolean'],
            'leaving_date' => ['nullable', 'date', 'after_or_equal:joining_date', 'required_if:employment_status,resigned,terminated'],
            'probation_end_date' => ['nullable', 'date', 'after_or_equal:joining_date'],
            'employment_type' => ['required', Rule::in(['full_time', 'part_time', 'contract', 'intern'])],
            'employment_status' => ['required', Rule::in(['active', 'on_leave', 'resigned', 'terminated'])],

            // Gulf & Identification Details
            'national_id_number' => ['nullable', 'string', 'max:100'],
            'passport_number' => ['nullable', 'string', 'max:100'],
            'passport_expiry_date' => ['nullable', 'date'],
            'visa_number' => ['nullable', 'string', 'max:100'],
            'visa_expiry_date' => ['nullable', 'date'],

            // Financial & Bank Info
            'basic_salary' => ['nullable', 'numeric', 'min:0', 'max:999999999.99', 'decimal:0,2'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'bank_account_number' => ['nullable', 'string', 'max:100'],
            'bank_swift_iban' => ['nullable', 'string', 'max:100'],

            // Insurance Details
            'insurance_provider' => ['nullable', 'string', 'max:150'],
            'insurance_policy_number' => ['nullable', 'string', 'max:100'],
            'insurance_card_number' => ['nullable', 'string', 'max:100'],
            'insurance_coverage_category' => ['nullable', 'string', 'max:50'],
            'insurance_expiry_date' => ['nullable', 'date'],

            // Portal Login & Access Credentials
            'portal_access' => ['nullable', 'boolean'],
            'user_role_id' => ['nullable', 'exists:tenant.roles,id'],
            'user_password' => [
                'nullable',
                'string',
                'min:8',
                Rule::requiredIf(fn (): bool => $this->boolean('portal_access') && ! $this->route('employee')?->user),
            ],
        ];
    }
}
