<?php

declare(strict_types=1);

namespace App\Services\Landlord;

use App\Models\Landlord\Country;
use App\Models\Landlord\LandlordUser;
use App\Models\Landlord\PlanPrice;
use App\Models\Landlord\Subscription;
use App\Models\Landlord\Tenant;
use App\Services\Tenant\LicensedUserUsage;
use App\Services\TenantService;
use App\Support\PlanFeatures;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class TenantLifecycleService
{
    public function __construct(
        private readonly TenantService $tenantService,
        private readonly CompanyActivityLogger $activityLogger,
        private readonly PerUserPricing $perUserPricing,
        private readonly LicensedUserUsage $licensedUserUsage,
    ) {}

    /** @param array<string, mixed> $data */
    public function register(array $data, LandlordUser $administrator): Tenant
    {
        $autoApprove = (bool) ($data['auto_approve'] ?? false);
        $databaseName = 'hrms_tenant_'.str_replace('-', '_', (string) $data['slug']);
        $country = Country::on('landlord')
            ->whereKey((int) $data['country_id'])
            ->where('is_active', true)
            ->firstOrFail();
        $planPrice = PlanPrice::on('landlord')
            ->with('plan')
            ->whereKey((int) $data['plan_price_id'])
            ->where('country_id', $country->id)
            ->where('is_active', true)
            ->first();
        $plan = $planPrice?->plan;

        if (! $planPrice || ! $plan?->is_active) {
            throw new InvalidArgumentException('Select an active plan configured for the selected country.');
        }

        $allocatedUsers = (int) $data['allocated_users'];
        $pricing = $this->perUserPricing->snapshot($planPrice, $allocatedUsers);

        $logoPath = $this->storeLogo($data['logo'] ?? null);

        try {
            $tenant = DB::connection('landlord')->transaction(function () use ($data, $databaseName, $country, $plan, $planPrice, $logoPath, $administrator, $allocatedUsers, $pricing): Tenant {
                $currentPlan = resolve(PlanAvailabilityService::class)->assertSelectable($plan->id);
                $tenant = Tenant::on('landlord')->create([
                    'company_name' => $data['company_name'],
                    'slug' => $data['slug'],
                    'domain' => $data['domain'] ?? null,
                    'database_name' => $databaseName,
                    'contact_name' => $data['contact_name'],
                    'contact_designation' => $data['contact_designation'],
                    'contact_email' => $data['contact_email'],
                    'contact_phone' => $data['contact_phone'],
                    'lead_source' => $data['lead_source'],
                    'lead_source_details' => $data['lead_source_details'] ?? null,
                    'country' => $country->name,
                    'timezone' => $country->timezone,
                    'currency' => $country->currency_code,
                    'logo_path' => $logoPath,
                    'status' => 'pending',
                ]);

                $subscription = Subscription::on('landlord')->create([
                    'tenant_id' => $tenant->id,
                    'plan_id' => $plan->id,
                    'plan_price_id' => $planPrice->id,
                    'feature_snapshot' => PlanFeatures::snapshot($currentPlan->features),
                    'billing_currency' => $planPrice->currency,
                    'allocated_users' => $allocatedUsers,
                    'per_user_monthly' => $pricing['per_user_monthly'],
                    'per_user_yearly' => $pricing['per_user_yearly'],
                    'price_monthly' => $pricing['price_monthly'],
                    'price_yearly' => $pricing['price_yearly'],

                    'status' => 'trialing',
                    'trial_ends_at' => null,
                    'additional_trial_days' => (int) ($data['additional_trial_days'] ?? 0),
                    'starts_at' => null,
                    'expires_at' => null,
                ]);

                $this->activityLogger->record(
                    $tenant,
                    'company_created',
                    'Company created',
                    'The company record was created and is awaiting workspace activation.',
                    [
                        'subscription_id' => $subscription->id,
                        'plan_id' => $plan->id,
                        'plan_price_id' => $planPrice->id,
                        'allocated_users' => $allocatedUsers,
                        'price_monthly' => $pricing['price_monthly'],
                        'price_yearly' => $pricing['price_yearly'],
                        'country' => $country->name,
                        'standard_trial_days' => $planPrice->trial_days,
                        'additional_trial_days' => (int) ($data['additional_trial_days'] ?? 0),
                    ],
                    $administrator,
                );

                return $tenant;
            });
        } catch (Throwable $exception) {
            if ($logoPath) {
                Storage::disk('public')->delete($logoPath);
            }

            throw $exception;
        }

        if ($autoApprove) {
            $this->approve($tenant, $administrator, (string) $data['initial_admin_password']);
        }

        return $tenant->fresh(['subscription.plan', 'subscription.planPrice']);
    }

    private function storeLogo(mixed $logo): ?string
    {
        if (! $logo instanceof UploadedFile) {
            return null;
        }

        $path = $logo->store('company-logos', 'public');

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('The company logo could not be stored.');
        }

        return $path;
    }

    /** @param array<string, mixed> $data */
    public function updateDetails(Tenant $tenant, array $data, LandlordUser $administrator): Tenant
    {
        $newLogoPath = $this->storeLogo($data['logo'] ?? null);
        $removeLogo = (bool) ($data['remove_logo'] ?? false);
        $oldLogoPath = null;
        $emailSyncSnapshot = null;

        try {
            $contactEmailChanged = strcasecmp((string) $tenant->contact_email, (string) $data['contact_email']) !== 0;
            if ($tenant->status !== 'pending' && $tenant->database_name && $contactEmailChanged) {
                $emailSyncSnapshot = $this->tenantService->synchronizePrimaryCompanyAdminEmail($tenant, (string) $data['contact_email']);
            }

            $updatedTenant = DB::connection('landlord')->transaction(function () use ($tenant, $data, $newLogoPath, $removeLogo, $administrator, $emailSyncSnapshot, &$oldLogoPath): Tenant {
                $lockedTenant = Tenant::on('landlord')->lockForUpdate()->findOrFail($tenant->id);
                $oldLogoPath = $lockedTenant->logo_path;
                $trackedFields = ['company_name', 'contact_name', 'contact_designation', 'contact_email', 'contact_phone', 'lead_source', 'lead_source_details'];
                $changedFields = [];

                foreach ($trackedFields as $field) {
                    if ((string) $lockedTenant->getRawOriginal($field) !== (string) ($data[$field] ?? '')) {
                        $changedFields[] = $field;
                    }
                }

                if ($newLogoPath || ($removeLogo && $oldLogoPath)) {
                    $changedFields[] = 'logo';
                }

                $lockedTenant->update([
                    'company_name' => $data['company_name'],
                    'contact_name' => $data['contact_name'],
                    'contact_designation' => $data['contact_designation'],
                    'contact_email' => $data['contact_email'],
                    'contact_phone' => $data['contact_phone'],
                    'lead_source' => $data['lead_source'],
                    'lead_source_details' => $data['lead_source_details'] ?? null,
                    'logo_path' => $newLogoPath ?? ($removeLogo ? null : $lockedTenant->logo_path),
                ]);

                $this->activityLogger->record(
                    $lockedTenant,
                    'company_details_updated',
                    'Company details updated',
                    'Safe company profile fields were updated.',
                    ['changed_fields' => $changedFields],
                    $administrator,
                );

                if ($emailSyncSnapshot && $emailSyncSnapshot['changed']) {
                    $this->activityLogger->record(
                        $lockedTenant,
                        'company_admin_login_email_updated',
                        'Company Admin login email updated',
                        "The primary Company Admin login changed from {$emailSyncSnapshot['previous_login_email']} to {$emailSyncSnapshot['new_email']}.",
                        [
                            'company_admin_user_id' => $emailSyncSnapshot['id'],
                            'previous_email' => $emailSyncSnapshot['previous_login_email'],
                            'new_email' => $emailSyncSnapshot['new_email'],
                        ],
                        $administrator,
                    );
                }

                return $lockedTenant->fresh(['subscription.plan', 'subscription.planPrice']);
            });
        } catch (Throwable $exception) {
            if ($emailSyncSnapshot && $emailSyncSnapshot['changed']) {
                try {
                    $this->tenantService->restorePrimaryCompanyAdminEmail($tenant, $emailSyncSnapshot);
                } catch (Throwable $rollbackException) {
                    report($rollbackException);
                }
            }

            if ($newLogoPath) {
                Storage::disk('public')->delete($newLogoPath);
            }

            throw $exception;
        }

        if ($oldLogoPath && $oldLogoPath !== $updatedTenant->logo_path) {
            Storage::disk('public')->delete($oldLogoPath);
        }

        return $updatedTenant;
    }

    public function approve(Tenant $tenant, LandlordUser $administrator, string $initialPassword, bool $employeeAdministrator = true): Tenant
    {
        if ($tenant->status !== 'pending') {
            throw new InvalidArgumentException('Only pending tenants can be approved and provisioned.');
        }

        $subscriptionForTrial = $tenant->subscription()->with('planPrice')->first();
        $baseTrialDays = (int) ($subscriptionForTrial?->planPrice?->trial_days ?? 0);

        if ($baseTrialDays < 1) {
            throw new InvalidArgumentException('Configure the trial period for this company country and plan before activation.');
        }

        try {
            $this->tenantService->provisionTenant($tenant, $initialPassword, $employeeAdministrator);
        } finally {
            $this->tenantService->switchToLandlord();
        }

        return DB::connection('landlord')->transaction(function () use ($tenant, $administrator, $employeeAdministrator): Tenant {
            $lockedTenant = Tenant::on('landlord')->lockForUpdate()->findOrFail($tenant->id);

            if ($lockedTenant->status !== 'pending') {
                throw new InvalidArgumentException('This tenant changed state while provisioning. Refresh and review it before continuing.');
            }

            $lockedTenant->update([
                'status' => 'active',
                'approved_by' => $administrator->id,
                'approved_at' => now(),
            ]);

            $subscription = $lockedTenant->subscription()->lockForUpdate()->first();
            if (! $subscription) {
                throw new InvalidArgumentException('The tenant has no subscription plan to activate.');
            }

            $baseTrialDays = (int) PlanPrice::on('landlord')
                ->whereKey($subscription->plan_price_id)
                ->lockForUpdate()
                ->value('trial_days');

            if ($baseTrialDays < 1) {
                throw new InvalidArgumentException('Configure the trial period for this company country and plan before activation.');
            }

            $additionalTrialDays = max(0, (int) $subscription->additional_trial_days);
            $totalTrialDays = $baseTrialDays + $additionalTrialDays;
            $trialStartsAt = now();
            $trialEndsAt = $trialStartsAt->copy()->addDays($totalTrialDays);

            $subscription->update([
                'status' => 'trialing',
                'starts_at' => $trialStartsAt,
                'trial_ends_at' => $trialEndsAt,
                'expires_at' => $trialEndsAt,
                'cancelled_at' => null,
            ]);

            $this->activityLogger->record(
                $lockedTenant,
                'workspace_activated',
                'Workspace activated',
                'The isolated workspace was provisioned and company access was activated.',
                ['subscription_id' => $subscription->id, 'admin_account_type' => $employeeAdministrator ? 'employee' : 'administration'],
                $administrator,
            );
            $this->activityLogger->record(
                $lockedTenant,
                'trial_started',
                'Trial started',
                "The {$totalTrialDays}-day trial started and is scheduled to end on {$trialEndsAt->toDateString()}.",
                [
                    'subscription_id' => $subscription->id,
                    'standard_trial_days' => $baseTrialDays,
                    'additional_trial_days' => $additionalTrialDays,
                    'trial_started_at' => $trialStartsAt->toISOString(),
                    'trial_ends_at' => $trialEndsAt->toISOString(),
                ],
                $administrator,
            );

            return $lockedTenant->fresh(['subscription.plan']);
        });
    }

    public function changeStatus(Tenant $tenant, string $newStatus, LandlordUser $administrator, ?string $suspensionReason = null): Tenant
    {
        $allowedTransitions = [
            'active' => ['suspended'],
            'suspended' => ['active'],
        ];

        if (! in_array($newStatus, $allowedTransitions[$tenant->status] ?? [], true)) {
            throw new InvalidArgumentException("Tenant status cannot change from {$tenant->status} to {$newStatus}.");
        }

        if ($newStatus === 'active' && ! $tenant->subscription?->isValid()) {
            throw new InvalidArgumentException('Renew or correct the subscription before reactivating this workspace.');
        }

        return DB::connection('landlord')->transaction(function () use ($tenant, $newStatus, $administrator, $suspensionReason): Tenant {
            $lockedTenant = Tenant::on('landlord')->lockForUpdate()->findOrFail($tenant->id);
            $oldStatus = $lockedTenant->status;
            $lockedTenant->update(['status' => $newStatus]);

            $description = $newStatus === 'suspended'
                ? 'Reason: '.trim((string) $suspensionReason)
                : "Company lifecycle status changed from {$oldStatus} to {$newStatus}.";
            $metadata = ['previous_status' => $oldStatus, 'new_status' => $newStatus];

            if ($newStatus === 'suspended') {
                $metadata['suspension_reason'] = trim((string) $suspensionReason);
            }

            $this->activityLogger->record(
                $lockedTenant,
                $newStatus === 'suspended' ? 'company_suspended' : 'company_reactivated',
                $newStatus === 'suspended' ? 'Company access suspended' : 'Company access reactivated',
                $description,
                $metadata,
                $administrator,
            );

            return $lockedTenant->fresh(['subscription.plan']);
        });
    }

    public function resetCompanyAdminPassword(Tenant $tenant, string $newPassword, LandlordUser $administrator): void
    {
        if ($tenant->status === 'pending' || ! $tenant->database_name) {
            throw new InvalidArgumentException('Activate the company workspace before resetting its Company Admin password.');
        }

        $account = $this->tenantService->resetPrimaryCompanyAdminPassword($tenant, $newPassword);

        $this->activityLogger->record(
            $tenant,
            'company_admin_password_reset',
            'Company Admin password reset',
            'The primary Company Admin password was reset by a Super Admin.',
            [
                'company_admin_user_id' => $account['id'],
                'company_admin_email' => $account['email'],
            ],
            $administrator,
        );
    }

    /** @param array<string, mixed> $data */
    public function updateSubscription(Tenant $tenant, array $data, LandlordUser $administrator): Subscription
    {
        $this->activityLogger->recordDueEvents($tenant);

        $update = fn () => DB::connection('landlord')->transaction(function () use ($tenant, $data, $administrator): Subscription {
            $subscription = $tenant->subscription()->lockForUpdate()->first();
            if (! $subscription) {
                throw new InvalidArgumentException('This tenant does not have a subscription record.');
            }
            if ($subscription->billing_managed_at) {
                throw new InvalidArgumentException('Use Billing payment verification and scheduled changes for this managed subscription. Support extensions are recorded separately.');
            }

            $previousStatus = $subscription->status;
            $previousPlanId = $subscription->plan_id;
            $previousAllocation = $subscription->allocated_users;
            $previousTrialEnd = $subscription->trial_ends_at?->copy();
            $previousExpiry = $subscription->expires_at?->copy();
            $newEnd = $data['status'] === 'trialing' ? ($data['trial_ends_at'] ?? null) : ($data['expires_at'] ?? null);
            $oldEnd = $data['status'] === 'trialing' ? $previousTrialEnd : $previousExpiry;
            if (in_array($data['status'], ['trialing', 'active', 'past_due'], true) && $newEnd
                && (! $oldEnd || Carbon::parse($newEnd)->greaterThan($oldEnd)) && mb_strlen(trim($data['administrative_reason'] ?? '')) < 5) {
                throw new InvalidArgumentException('Enter an administrative reason for extending access. This does not record a payment.');
            }
            $snapshot = [];
            $allocatedUsers = isset($data['allocated_users']) ? (int) $data['allocated_users'] : $previousAllocation;
            $priceChanged = ! empty($data['plan_price_id']) && (int) $data['plan_price_id'] !== (int) $subscription->plan_price_id;
            $allocationChanged = $previousAllocation !== $allocatedUsers;
            if ($priceChanged || $allocationChanged) {
                if ($allocatedUsers === null) {
                    throw new InvalidArgumentException('Set an allocated user count when changing this legacy subscription plan.');
                }
                $usedUsers = $tenant->status === 'pending' ? 0 : $this->licensedUserUsage->current();
                if ($allocatedUsers < $usedUsers) {
                    throw new InvalidArgumentException("This company already has {$usedUsers} active employees. Allocate at least {$usedUsers} users.");
                }
                $planPriceId = (int) ($data['plan_price_id'] ?? $subscription->plan_price_id);
                $planPrice = PlanPrice::on('landlord')->with(['plan', 'country'])->findOrFail($planPriceId);
                $plan = $planPrice->plan;
                resolve(PlanAvailabilityService::class)->assertSelectable($plan->id, $subscription);

                if (! $planPrice->is_active || $planPrice->country?->name !== $tenant->country) {
                    throw new InvalidArgumentException('Select an active plan price configured for this company country.');
                }

                $pricing = ! $priceChanged && $subscription->per_user_monthly !== null && $subscription->per_user_yearly !== null
                    ? [
                        'per_user_monthly' => $subscription->per_user_monthly,
                        'per_user_yearly' => $subscription->per_user_yearly,
                        'price_monthly' => $this->perUserPricing->total($subscription->per_user_monthly, $allocatedUsers, $subscription->billing_currency),
                        'price_yearly' => $this->perUserPricing->total($subscription->per_user_yearly, $allocatedUsers, $subscription->billing_currency),
                    ]
                    : $this->perUserPricing->snapshot($planPrice, $allocatedUsers);
                $snapshot = [
                    'plan_id' => $plan->id,
                    'plan_price_id' => $planPrice->id,
                    'billing_currency' => $priceChanged || $subscription->per_user_monthly === null
                        ? $planPrice->currency
                        : $subscription->billing_currency,
                    'allocated_users' => $allocatedUsers,
                    ...$pricing,
                ];
            }

            $status = (string) $data['status'];
            $subscription->update($snapshot + [

                'status' => $status,
                'starts_at' => $data['starts_at'] ?? null,
                'trial_ends_at' => $status === 'trialing' ? $data['trial_ends_at'] : null,
                'expires_at' => $data['expires_at'] ?? null,
                'cancelled_at' => $status === 'cancelled' ? now() : null,
            ]);

            $updatedSubscription = $subscription->fresh(['plan', 'planPrice']);
            $metadata = [
                'subscription_id' => $subscription->id,
                'previous_status' => $previousStatus,
                'new_status' => $updatedSubscription->status,
                'previous_plan_id' => $previousPlanId,
                'new_plan_id' => $updatedSubscription->plan_id,
                'previous_allocated_users' => $previousAllocation,
                'allocated_users' => $updatedSubscription->allocated_users,
                'price_monthly' => $updatedSubscription->price_monthly,
                'price_yearly' => $updatedSubscription->price_yearly,
                'starts_at' => $updatedSubscription->starts_at?->toISOString(),
                'trial_ends_at' => $updatedSubscription->trial_ends_at?->toISOString(),
                'expires_at' => $updatedSubscription->expires_at?->toISOString(),
                'administrative_reason' => $data['administrative_reason'] ?? null,
            ];
            $specificEventRecorded = false;

            if ($previousPlanId !== $updatedSubscription->plan_id) {
                $this->activityLogger->record($tenant, 'plan_changed', 'Subscription plan changed', 'The company was assigned a different country-specific plan.', $metadata, $administrator);
                $specificEventRecorded = true;
            }

            if ($allocationChanged) {
                $this->activityLogger->record($tenant, 'user_allocation_changed', 'User allocation changed', 'Allocated users changed from '.($previousAllocation ?? 'legacy')." to {$allocatedUsers}.", $metadata, $administrator);
                $specificEventRecorded = true;
            }

            $trialEndChanged = $previousTrialEnd?->toISOString() !== $updatedSubscription->trial_ends_at?->toISOString();
            $expiryChanged = $previousExpiry?->toISOString() !== $updatedSubscription->expires_at?->toISOString();

            if ($status === 'trialing' && $trialEndChanged) {
                $this->activityLogger->record($tenant, 'trial_adjusted', 'Trial end date adjusted', 'The trial end date was changed by the Super Admin.', $metadata, $administrator);
                $specificEventRecorded = true;
            }

            if ($status === 'active' && $previousStatus === 'trialing') {
                $this->activityLogger->record($tenant, 'subscription_period_started', 'Subscription period started', 'The company moved from trial access to an active subscription period.', $metadata, $administrator);
                $specificEventRecorded = true;
            } elseif ($status === 'active' && ($previousStatus !== 'active' || $expiryChanged)) {
                $this->activityLogger->record($tenant, 'subscription_renewed', 'Subscription renewed', 'A subsequent active subscription period was recorded.', $metadata, $administrator);
                $specificEventRecorded = true;
            }

            if ($status === 'cancelled') {
                $cancellationReason = trim((string) ($data['cancellation_reason'] ?? ''));
                $metadata['cancellation_reason'] = $cancellationReason;
                $this->activityLogger->record($tenant, 'subscription_cancelled', 'Subscription cancelled', 'Reason: '.$cancellationReason, $metadata, $administrator);
                $specificEventRecorded = true;
            }

            if (! $specificEventRecorded) {
                $this->activityLogger->record($tenant, 'subscription_updated', 'Subscription updated', 'Subscription status, dates, or commercial snapshot were reviewed and saved.', $metadata, $administrator);
            }

            return $updatedSubscription;
        });

        $existing = $tenant->subscription()->first();
        $capacityChanges = (isset($data['allocated_users']) && (int) $data['allocated_users'] !== $existing?->allocated_users)
            || (isset($data['plan_price_id']) && (int) $data['plan_price_id'] !== $existing?->plan_price_id);

        return $tenant->status !== 'pending' && $capacityChanges ? $this->licensedUserUsage->withLockedTenant($tenant, $update) : $update();
    }
}
