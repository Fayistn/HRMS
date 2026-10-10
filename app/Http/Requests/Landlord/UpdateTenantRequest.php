<?php

declare(strict_types=1);

namespace App\Http\Requests\Landlord;

use App\Enums\LeadSource;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth('landlord')->check();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'company_name' => trim((string) $this->input('company_name')),
            'contact_name' => trim((string) $this->input('contact_name')),
            'contact_designation' => trim((string) $this->input('contact_designation')),
            'contact_email' => strtolower(trim((string) $this->input('contact_email'))),
            'contact_phone' => trim((string) $this->input('contact_phone')),
            'lead_source_details' => $this->filled('lead_source_details')
                ? trim((string) $this->input('lead_source_details'))
                : null,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'company_name' => ['required', 'string', 'max:255'],
            'contact_name' => ['required', 'string', 'min:2', 'max:150'],
            'contact_designation' => ['required', 'string', 'min:2', 'max:100'],
            'contact_email' => ['required', 'email:rfc', 'max:255'],
            'contact_phone' => ['required', 'string', 'min:7', 'max:50', 'regex:/^[0-9+() .-]+$/'],
            'lead_source' => ['required', Rule::enum(LeadSource::class)],
            'lead_source_details' => ['nullable', 'string', 'max:255'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=2000,max_height=2000'],
            'remove_logo' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $leadSource = LeadSource::tryFrom((string) $this->input('lead_source'));
            if ($leadSource?->requiresDetails() && ! $this->filled('lead_source_details')) {
                $validator->errors()->add('lead_source_details', 'Add the referrer, sales executive, partner, or other source details.');
            }

            if ($this->hasFile('logo') && $this->boolean('remove_logo')) {
                $validator->errors()->add('logo', 'Choose either a replacement logo or remove the current logo.');
            }
        });
    }
}
