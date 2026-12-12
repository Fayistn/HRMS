<?php

declare(strict_types=1);

namespace App\Http\Requests\Landlord;

use App\Services\Landlord\BillingMoney;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCountryPlanPriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth('landlord')->check();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'currency' => strtoupper(trim((string) $this->input('currency'))),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $places = BillingMoney::decimals((string) $this->input('currency'));

        return [
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'per_user_monthly' => ['required', 'numeric', 'decimal:0,'.$places, 'min:0', 'max:99999999.99'],
            'per_user_yearly' => ['required', 'numeric', 'decimal:0,'.$places, 'min:0', 'max:99999999.99'],
            'trial_days' => ['required', 'integer', 'min:1', 'max:365'],
        ];
    }
}
