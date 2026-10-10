<?php

declare(strict_types=1);

namespace App\Http\Requests\Landlord;

use App\Enums\LeadSource;
use App\Models\Landlord\PlanPrice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class StoreTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth('landlord')->check();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'slug' => strtolower(trim((string) $this->input('slug'))),
            'domain' => $this->filled('domain') ? strtolower(trim((string) $this->input('domain'))) : null,
            'contact_name' => trim((string) $this->input('contact_name')),
            'contact_designation' => trim((string) $this->input('contact_designation')),
            'contact_email' => strtolower(trim((string) $this->input('contact_email'))),
            'contact_phone' => trim((string) $this->input('contact_phone')),
            'lead_source_details' => $this->filled('lead_source_details')
                ? trim((string) $this->input('lead_source_details'))
                : null,
            'additional_trial_days' => $this->filled('additional_trial_days')
                ? $this->input('additional_trial_days')
                : 0,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'company_name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'min:2', 'max:50', 'regex:/^(?!-)(?!.*--)[a-z0-9-]+(?<!-)$/', 'not_in:www,localhost,superadmin,landlord', 'unique:landlord.tenants,slug'],
            'domain' => ['nullable', 'string', 'max:255', 'regex:/^(?=.{1,253}$)(?!-)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', 'unique:landlord.tenants,domain'],
            'contact_name' => ['required', 'string', 'min:2', 'max:150'],
            'contact_designation' => ['required', 'string', 'min:2', 'max:100'],
            'contact_email' => ['required', 'email:rfc', 'max:255'],
            'contact_phone' => ['required', 'string', 'min:7', 'max:50', 'regex:/^[0-9+() .-]+$/'],
            'lead_source' => ['required', Rule::enum(LeadSource::class)],
            'lead_source_details' => ['nullable', 'string', 'max:255'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=2000,max_height=2000'],
            'country_id' => [
                'required',
                'integer',
                Rule::exists('landlord.countries', 'id')
                    ->where('is_active', true)
                    ->whereNull('deleted_at'),
            ],
            'plan_price_id' => [
                'required',
                'integer',
                Rule::exists('landlord.plan_prices', 'id')
                    ->where('is_active', true)
                    ->whereNull('deleted_at'),
            ],
            'allocated_users' => ['required', 'integer', 'min:1', 'max:100000'],
            'additional_trial_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'auto_approve' => ['nullable', 'boolean'],
            'initial_admin_password' => [
                'nullable',
                'required_if:auto_approve,1',
                'confirmed',
                Password::min(12)->mixedCase()->letters()->numbers()->symbols(),
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $leadSource = LeadSource::tryFrom((string) $this->input('lead_source'));
            if ($leadSource?->requiresDetails() && ! $this->filled('lead_source_details')) {
                $validator->errors()->add('lead_source_details', 'Add the referrer, sales executive, partner, or other source details.');
            }

            if ($validator->errors()->hasAny(['country_id', 'plan_price_id'])) {
                return;
            }

            $matchesCountry = PlanPrice::on('landlord')
                ->whereKey((int) $this->input('plan_price_id'))
                ->where('country_id', (int) $this->input('country_id'))
                ->where('is_active', true)
                ->whereHas('plan', fn ($query) => $query->where('is_active', true))
                ->exists();

            if (! $matchesCountry) {
                $validator->errors()->add('plan_price_id', 'Select an active plan configured for the selected country.');
            }
        });
    }
}
