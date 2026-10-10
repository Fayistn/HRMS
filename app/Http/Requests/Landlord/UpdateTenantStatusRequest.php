<?php

declare(strict_types=1);

namespace App\Http\Requests\Landlord;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTenantStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth('landlord')->check();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', 'in:active,suspended'],
            'suspension_reason' => ['nullable', 'required_if:status,suspended', 'string', 'min:5', 'max:1000'],
        ];
    }
}
