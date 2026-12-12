<?php

declare(strict_types=1);

namespace App\Http\Requests\Landlord;

use App\Support\PlanFeatures;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePlanFeaturesRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = auth('landlord')->user();

        return $user?->is_active && $user->role === 'super_admin';
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $keys = array_keys(PlanFeatures::catalog());
        $rules = [
            'features' => ['required', 'array:'.implode(',', $keys)],
            'feature_version' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'country' => ['nullable', 'integer', 'exists:landlord.countries,id'],
        ];
        foreach ($keys as $key) {
            $rules['features.'.$key] = ['required', 'boolean'];
        }

        return $rules;
    }
}
