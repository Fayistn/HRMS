<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;

class StoreLeaveRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return auth()->check() && (bool) auth()->user()->employee_id && (
            auth()->user()->hasPermission('apply_leaves') ||
            auth()->user()->hasRole('Company Admin')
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
            'leave_type_id' => ['required', 'exists:tenant.leave_types,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'max:1000'],
            'document_file' => [
                'nullable',
                File::types(config('document_uploads.extensions'))
                    ->max((int) config('document_uploads.max_kilobytes')),
            ],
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
            'leave_type_id.required' => 'Please select a leave category.',
            'start_date.required' => 'Please select a start date.',
            'end_date.after_or_equal' => 'Leave end date must be on or after the start date.',
            'reason.required' => 'Please provide a reason for your leave request.',
            'document_file.max' => 'Uploaded document file must not exceed 25MB.',
        ];
    }
}
