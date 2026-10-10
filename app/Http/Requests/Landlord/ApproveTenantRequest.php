<?php

declare(strict_types=1);

namespace App\Http\Requests\Landlord;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ApproveTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth('landlord')->check();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'initial_admin_password' => [
                'required',
                'confirmed',
                Password::min(12)->mixedCase()->letters()->numbers()->symbols(),
            ],
        ];
    }
}
