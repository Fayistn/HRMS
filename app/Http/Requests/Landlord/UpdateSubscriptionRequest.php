<?php

declare(strict_types=1);

namespace App\Http\Requests\Landlord;

use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth('landlord')->check();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'cancellation_reason' => $this->filled('cancellation_reason')
                ? trim((string) $this->input('cancellation_reason'))
                : null,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'plan_price_id' => [
                'nullable',
                'integer',
                Rule::exists('landlord.plan_prices', 'id')
                    ->where('is_active', true)
                    ->whereNull('deleted_at'),
            ],
            'allocated_users' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'status' => ['required', 'in:trialing,active,past_due,expired,cancelled'],
            'cancellation_reason' => ['nullable', 'required_if:status,cancelled', 'string', 'min:5', 'max:1000'],
            'starts_at' => ['nullable', 'date'],
            'trial_ends_at' => ['nullable', 'required_if:status,trialing', 'date'],
            'expires_at' => ['nullable', 'date'],
            'administrative_reason' => ['nullable', 'string', 'min:5', 'max:1000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                foreach (['starts_at', 'trial_ends_at', 'expires_at'] as $field) {
                    if ($validator->errors()->has($field)) {
                        return;
                    }
                }

                $startsAt = $this->filled('starts_at') ? Carbon::parse($this->input('starts_at')) : null;
                $trialEndsAt = $this->filled('trial_ends_at') ? Carbon::parse($this->input('trial_ends_at')) : null;
                $expiresAt = $this->filled('expires_at') ? Carbon::parse($this->input('expires_at')) : null;

                if ($trialEndsAt && $startsAt && $trialEndsAt->lessThanOrEqualTo($startsAt)) {
                    $validator->errors()->add('trial_ends_at', 'Trial end must be after the subscription start.');
                }

                if ($expiresAt && $startsAt && $expiresAt->lessThanOrEqualTo($startsAt)) {
                    $validator->errors()->add('expires_at', 'Expiry must be after the subscription start.');
                }

                if ($this->input('status') === 'trialing' && $trialEndsAt?->isPast()) {
                    $validator->errors()->add('trial_ends_at', 'A trialing subscription must end in the future.');
                }
            },
        ];
    }
}
