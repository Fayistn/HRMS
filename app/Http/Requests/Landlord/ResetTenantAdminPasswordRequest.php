<?php

declare(strict_types=1);

namespace App\Http\Requests\Landlord;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ResetTenantAdminPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth('landlord')->check();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'admin_password' => [
                'required',
                'confirmed',
                Password::min(12)->mixedCase()->letters()->numbers()->symbols(),
            ],
        ];
    }
}
