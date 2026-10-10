<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAttendanceRequest extends FormRequest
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
            'clock_in' => ['nullable', 'date_format:H:i,H:i:s'],
            'clock_out' => ['nullable', 'date_format:H:i,H:i:s', 'after:clock_in'],
            'status' => ['required', Rule::in(['present', 'late', 'half_day', 'absent', 'on_leave', 'holiday'])],
            'notes' => ['nullable', 'string', 'max:500'],
            'break_minutes' => ['nullable', 'integer', 'between:0,1440'],
            'override_confirmed' => ['nullable', 'boolean'],
            'override_reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
