<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreManualAttendanceRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return auth()->check();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'exists:tenant.employees,id'],
            'date' => [
                'required',
                'date_format:Y-m-d',
                Rule::unique('tenant.attendances', 'date')
                    ->where('employee_id', $this->input('employee_id'))
                    ->whereNull('deleted_at'),
            ],
            'clock_in' => ['nullable', 'date_format:H:i'],
            'clock_out' => ['nullable', 'date_format:H:i', 'after:clock_in'],
            'status' => ['required', Rule::in(['present', 'late', 'half_day', 'absent', 'on_leave', 'holiday'])],
            'notes' => ['nullable', 'string', 'max:500'],
            'break_minutes' => ['nullable', 'integer', 'between:0,1440'],
            'override_confirmed' => ['nullable', 'boolean'],
            'override_reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Custom validation messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date.unique' => 'An attendance record already exists for this employee on the selected date.',
            'clock_out.after' => 'The clock-out time must be after the clock-in time.',
        ];
    }
}
