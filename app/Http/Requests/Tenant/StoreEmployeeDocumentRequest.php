<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;

class StoreEmployeeDocumentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = auth()->user();
        $employee = $this->route('employee');

        return $user !== null && $employee !== null && (
            $user->employee_id === $employee->id
            || $user->hasPermission('edit_employees')
            || $user->hasPermission('manage_employees')
            || $user->hasRole('Company Admin')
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
            'document_type' => ['required', 'string', 'max:50'],
            'title' => ['required', 'string', 'max:255'],
            'document_file' => [
                'required',
                File::types(config('document_uploads.extensions'))
                    ->max((int) config('document_uploads.max_kilobytes')),
            ],
            'expiry_date' => ['nullable', 'date'],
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
            'document_file.required' => 'Please choose a file to upload.',
            'document_file.uploaded' => 'The file could not be uploaded. Check the server upload limit and try again.',
        ];
    }
}
