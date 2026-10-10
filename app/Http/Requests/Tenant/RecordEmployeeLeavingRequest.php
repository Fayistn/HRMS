<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordEmployeeLeavingRequest extends FormRequest
{
    protected $errorBag = 'employeeLeaving';

    public function authorize(): bool
    {
        return auth()->check() && auth()->user()->hasAnyPermission(['edit_employees', 'manage_employees']);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'employment_status' => ['required', Rule::in(['resigned', 'terminated'])],
            'leaving_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->route('employee')->joining_date->toDateString(), 'before_or_equal:today'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['leaving_date' => 'last working date', 'employment_status' => 'leaving status'];
    }
}
