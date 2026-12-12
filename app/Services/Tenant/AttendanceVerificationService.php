<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\Attendance;
use App\Models\Tenant\AttendanceArrangement;
use App\Models\Tenant\AttendanceChallenge;
use App\Models\Tenant\AttendanceVerificationAttempt;
use App\Models\Tenant\Branch;
use App\Models\Tenant\CompanySetting;
use App\Models\Tenant\Employee;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\IpUtils;

class AttendanceVerificationService
{
    /** Policy snapshots contain only authorised branches, and remain fixed for an open session. */
    public function policy(Employee $employee, string $action): array
    {
        $this->assertEmployee($employee, $action);
        if ($action === 'clock_out') {
            $open = Attendance::where('employee_id', $employee->id)->whereNotNull('clock_in')->whereNull('clock_out')->first();
            $saved = $open?->punches()->where('event_type', 'clock_in')->latest('id')->first()?->verification;
            if (isset($saved['policy'])) {
                return $saved['policy'];
            }
        }
        $settings = CompanySetting::findOrFail(1);
        $policy = $settings->attendance_policy ?? [];
        $date = now($employee->branch?->timezone ?: $settings->timezone ?: config('app.timezone'))->toDateString();
        $arrangement = AttendanceArrangement::where('employee_id', $employee->id)->whereDate('starts_on', '<=', $date)
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $date))->latest('starts_on')->latest('id')->first();
        $ids = array_unique(array_filter([$employee->branch_id, ...($arrangement?->branch_ids ?? [])]));
        $branches = Branch::whereIn('id', $ids)->where('is_active', true)->orderBy('id')->get();

        return [
            'enabled' => (bool) ($policy['enabled'] ?? false),
            'method' => $policy['method'] ?? 'location',
            'arrangement' => $arrangement?->mode ?? 'office',
            'arrangement_id' => $arrangement?->id,
            'arrangement_reason' => $arrangement?->reason,
            'max_accuracy' => (int) ($policy['max_accuracy'] ?? 50),
            'branches' => $branches->map(fn (Branch $branch) => ['id' => $branch->id, 'name' => $branch->name, 'config' => $branch->attendance_verification ?? []])->all(),
        ];
    }

    public function challenge(Employee $employee, string $action): array
    {
        $policy = $this->policy($employee, $action);
        $token = Str::random(64);
        // Bound retention of expired protocol records; successful punch history is not removed.
        AttendanceChallenge::where('expires_at', '<', now()->subMinutes(5))->delete();
        AttendanceChallenge::create([
            'employee_id' => $employee->id, 'user_id' => auth()->id(), 'action' => $action,
            'token_hash' => hash('sha256', $token), 'policy_hash' => $this->hash($policy), 'expires_at' => now()->addSeconds(60),
        ]);

        return ['challenge' => $token, 'requires_location' => $this->requiresLocation($policy), 'expires_in' => 60];
    }

    /** Consume before the attendance transaction so a failed punch cannot replay its challenge. */
    public function verify(Employee $employee, string $action, array $input): array
    {
        $policy = $this->policy($employee, $action);
        $result = DB::connection('tenant')->transaction(function () use ($employee, $action, $input, $policy): array {
            $challenge = AttendanceChallenge::where('token_hash', hash('sha256', (string) ($input['challenge'] ?? '')))->lockForUpdate()->first();
            $error = null;
            if ($policy['enabled'] || ! empty($input['challenge'])) {
                if (! $challenge || $challenge->employee_id !== $employee->id || $challenge->user_id !== auth()->id()
                    || $challenge->action !== $action || $challenge->used_at || $challenge->expires_at->lessThanOrEqualTo(now())) {
                    $error = ['challenge', 'Verification expired or was already used. Please retry.'];
                } else {
                    $challenge->update(['used_at' => now()]);
                    if (! hash_equals($challenge->policy_hash, $this->hash($policy))) {
                        $error = ['policy_changed', 'Attendance settings changed. Please retry verification.'];
                    }
                }
            }
            $evidence = ['policy' => $policy, 'ip' => request()->ip(), 'verified_at' => now()->utc()->toISOString(), 'result' => 'unrestricted'];
            if (! $error && $policy['enabled']) {
                try {
                    $evidence = $this->evaluate($policy, $input, (string) request()->ip());
                } catch (InvalidArgumentException $exception) {
                    $error = ['verification', $exception->getMessage()];
                }
            }
            if ($error) {
                $evidence['result'] = 'rejected';
                if (is_numeric($input['latitude'] ?? null) && is_numeric($input['longitude'] ?? null) && is_numeric($input['accuracy'] ?? null)
                    && is_finite((float) $input['latitude']) && is_finite((float) $input['longitude']) && is_finite((float) $input['accuracy'])
                    && abs((float) $input['latitude']) <= 90 && abs((float) $input['longitude']) <= 180 && (float) $input['accuracy'] >= 0) {
                    $evidence['location'] = [(float) $input['latitude'], (float) $input['longitude'], (float) $input['accuracy']];
                }
                $attempt = AttendanceVerificationAttempt::create([
                    'employee_id' => $employee->id, 'user_id' => auth()->id(), 'action' => $action,
                    'failure_code' => $error[0], 'message' => $error[1], 'evidence' => $evidence,
                ]);

                return ['error' => $error[1], 'attempt_id' => $attempt->id];
            }

            return ['evidence' => $evidence];
        });
        if (isset($result['error'])) {
            throw new AttendanceVerificationException($result['error'], $result['attempt_id']);
        }

        return $result['evidence'];
    }

    public function requiresLocation(array $policy): bool
    {
        return $policy['enabled'] && ($policy['arrangement'] === 'field'
            || ($policy['arrangement'] === 'office' && in_array($policy['method'], ['location', 'both'], true)));
    }

    /** Also used by the administrator's test action; never creates attendance or punch records. */
    public function evaluate(array $policy, array $input, string $ip): array
    {
        if (! in_array($policy['method'], ['location', 'network', 'both'], true) || ! in_array($policy['arrangement'], ['office', 'remote', 'field'], true)) {
            throw new InvalidArgumentException('Attendance verification settings are invalid. Contact HR.');
        }
        $proof = ['policy' => $policy, 'ip' => $ip, 'verified_at' => now()->utc()->toISOString(), 'result' => 'unrestricted'];
        if (! $policy['enabled']) {
            return $proof;
        }
        if ($policy['arrangement'] === 'remote') {
            return [...$proof, 'result' => 'approved_remote'];
        }
        if ($this->requiresLocation($policy)) {
            if (! isset($input['latitude'], $input['longitude'])) {
                throw new InvalidArgumentException(match ($input['location_error'] ?? '') {
                    'denied' => 'Location access was denied. Allow precise location and retry, or request a correction.',
                    'timeout' => 'Location capture timed out. Please retry or request a correction.',
                    default => 'Location is unavailable. Allow location access and retry, or request a correction.',
                });
            }
            foreach (['latitude' => [-90, 90], 'longitude' => [-180, 180], 'accuracy' => [0, $policy['max_accuracy']]] as $key => [$min, $max]) {
                $value = $input[$key] ?? null;
                if (! is_numeric($value) || ! is_finite((float) $value) || (float) $value < $min || (float) $value > $max) {
                    throw new InvalidArgumentException($key === 'accuracy'
                        ? 'Location accuracy is insufficient. Please retry with precise location enabled.'
                        : 'Location is unavailable. Allow location access and retry.');
                }
            }
            $captured = $input['captured_at'] ?? null;
            if (! is_numeric($captured) || ! is_finite((float) $captured) || abs(now()->getTimestampMs() - (float) $captured) > 60000) {
                throw new InvalidArgumentException('Location is out of date. Please retry.');
            }
            $proof['location'] = array_map(fn ($key) => (float) $input[$key], ['latitude', 'longitude', 'accuracy']);
            $proof['captured_at'] = (float) $captured;
        }
        if ($policy['arrangement'] === 'field') {
            return [...$proof, 'result' => 'field_location_captured'];
        }
        $configured = false;
        foreach ($policy['branches'] as $branch) {
            $config = $branch['config'];
            $locationNeeded = in_array($policy['method'], ['location', 'both'], true);
            $networkNeeded = in_array($policy['method'], ['network', 'both'], true);
            if (! resolve(AttendancePolicyService::class)->tested($config, $policy)
                || ($locationNeeded && ! isset($config['latitude'], $config['longitude'], $config['radius']))
                || ($networkNeeded && empty($config['networks']))) {
                continue;
            }
            $configured = true;
            $distance = $locationNeeded ? $this->distance((float) $input['latitude'], (float) $input['longitude'], (float) $config['latitude'], (float) $config['longitude']) : null;
            if ($locationNeeded && $distance > $config['radius']) {
                continue;
            }
            if ($networkNeeded && ! $this->networkMatches($ip, $config['networks'])) {
                continue;
            }

            return [...$proof, 'result' => 'office_verified', 'branch_id' => $branch['id'], 'branch_name' => $branch['name'], 'distance_metres' => $distance];
        }
        throw new InvalidArgumentException(! $configured
            ? 'Your approved office has not been configured and tested. Contact HR or request a correction.'
            : match ($policy['method']) {
                'network' => 'You are not connected through an approved office network.',
                'both' => 'Your location and network must both match the same approved office.',
                default => 'You are outside the permitted office area.',
            });
    }

    public function networkMatches(string $ip, array $networks): bool
    {
        foreach ($networks as $network) {
            if (str_contains($network, '-')) {
                [$start, $end] = array_map('trim', explode('-', $network, 2));
                $packed = @inet_pton($ip);
                $first = @inet_pton($start);
                $last = @inet_pton($end);
                if ($packed !== false && $first !== false && $last !== false && strlen($packed) === strlen($first)
                    && strlen($first) === strlen($last) && strcmp($packed, $first) >= 0 && strcmp($packed, $last) <= 0) {
                    return true;
                }
            } elseif (IpUtils::checkIp($ip, $network)) {
                return true;
            }
        }

        return false;
    }

    public function validNetwork(string $network): bool
    {
        if (str_contains($network, '-')) {
            [$start, $end] = array_map('trim', explode('-', $network, 2));
            $first = @inet_pton($start);
            $last = @inet_pton($end);

            return $first !== false && $last !== false && strlen($first) === strlen($last) && strcmp($first, $last) <= 0;
        }
        [$address, $prefix] = array_pad(explode('/', $network, 2), 2, null);
        $packed = @inet_pton($address);

        return $packed !== false && ($prefix === null || (ctype_digit($prefix) && (int) $prefix >= 1 && (int) $prefix <= strlen($packed) * 8));
    }

    private function assertEmployee(Employee $employee, string $action): void
    {
        $employee->refresh();
        $zone = $employee->branch?->timezone ?: config('app.timezone');
        $today = now($zone)->toDateString();
        abort_unless(auth()->user()?->employee_id === $employee->id && auth()->user()->hasPermission('clock_own_attendance'), 403);
        $employmentDay = $action === 'clock_out'
            ? Attendance::where('employee_id', $employee->id)->whereNotNull('clock_in')->whereNull('clock_out')->first()?->date->toDateString() ?? $today
            : $today;
        if (! auth()->user()->is_active || $employee->trashed() || $employee->joining_date?->toDateString() > $employmentDay
            || ($employee->leaving_date && $employee->leaving_date->toDateString() < $employmentDay)
            || ! in_array($employee->employment_status, ['active', 'probation', 'notice_period'], true)) {
            throw new InvalidArgumentException('Your employee record is not eligible for self-service attendance. Contact HR.');
        }
    }

    private function hash(array $policy): string
    {
        return hash('sha256', json_encode($policy, JSON_THROW_ON_ERROR));
    }

    private function distance(float $lat, float $lon, float $officeLat, float $officeLon): float
    {
        $angle = sin(deg2rad($officeLat - $lat) / 2) ** 2
            + cos(deg2rad($lat)) * cos(deg2rad($officeLat)) * sin(deg2rad($officeLon - $lon) / 2) ** 2;

        return 6371000 * 2 * asin(sqrt(min(1, $angle)));
    }
}
