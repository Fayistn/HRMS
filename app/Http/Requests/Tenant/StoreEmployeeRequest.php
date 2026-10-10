<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEmployeeRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return auth()->check() && (auth()->user()->hasPermission('create_employees') || auth()->user()->hasPermission('manage_employees'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Personal & Contact Info
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('tenant.employees', 'email')->whereNull('deleted_at'),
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
                'nullable',
                'string',
                'max:50',
                Rule::unique('tenant.employees', 'employee_code')->whereNull('deleted_at'),
            ],
            'branch_id' => ['nullable', 'exists:tenant.branches,id'],
            'department_id' => ['nullable', 'exists:tenant.departments,id'],
            'designation_id' => ['nullable', 'exists:tenant.designations,id'],
            'reporting_manager_id' => ['nullable', 'exists:tenant.employees,id'],
            'joining_date' => ['required', 'date'],
            'payroll_enabled' => ['nullable', 'boolean'],
            'leaving_date' => ['prohibited'],
            'probation_end_date' => ['nullable', 'date', 'after_or_equal:joining_date'],
            'employment_type' => ['required', Rule::in(['full_time', 'part_time', 'contract', 'intern'])],
            'employment_status' => ['required', Rule::in(['active', 'on_leave'])],

            // Gulf & Identification Details
            'national_id_number' => ['nullable', 'string', 'max:100'],
            'passport_number' => ['nullable', 'string', 'max:100'],
            'passport_expiry_date' => ['nullable', 'date'],
            'visa_number' => ['nullable', 'string', 'max:100'],
            'visa_expiry_date' => ['nullable', 'date'],

            // Compensation is configured through Salary & Benefits after profile creation.
            'basic_salary' => ['prohibited'],

            // Bank Info
            'bank_name' => ['nullable', 'string', 'max:100'],
            'bank_account_number' => ['nullable', 'string', 'max:100'],
            'bank_swift_iban' => ['nullable', 'string', 'max:100'],

            // Insurance Details
            'insurance_provider' => ['nullable', 'string', 'max:150'],
            'insurance_policy_number' => ['nullable', 'string', 'max:100'],
            'insurance_card_number' => ['nullable', 'string', 'max:100'],
            'insurance_coverage_category' => ['nullable', 'string', 'max:50'],
            'insurance_expiry_date' => ['nullable', 'date'],

            // Login accounts are configured through ESS after profile creation.
            'create_user_account' => ['prohibited'],
            'user_role_id' => ['prohibited'],
            'user_password' => ['prohibited'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'leaving_date.prohibited' => 'Save the employee first, then record their leaving date from the employee profile.',
            'basic_salary.prohibited' => 'Save the employee profile first, then set the salary in Employees → Salary & Benefits.',
            'create_user_account.prohibited' => 'Save the employee profile first, then create the login account in Employees → ESS.',
            'user_role_id.prohibited' => 'Choose the login role in Employees → ESS after saving the employee profile.',
            'user_password.prohibited' => 'Set the login password in Employees → ESS after saving the employee profile.',
        ];
    }
}
