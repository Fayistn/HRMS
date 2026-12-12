<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Tenant\CompanySetting;
use App\Services\TenantService;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** Presentation only: storage, durations, policy snapshots and payroll remain canonical. */
final class CompanyTime
{
    public static function mode(): string
    {
        $tenant = resolve(TenantService::class)->getTenant();
        if (! $tenant) {
            return '12';
        }
        $key = 'company_time_format_'.$tenant->id;
        $request = request();
        if (! $request->attributes->has($key)) {
            $stored = Schema::connection('tenant')->hasTable('company_settings')
                ? CompanySetting::find(1)?->time_format : null;
            $request->attributes->set($key, $stored === '24' ? '24' : '12');
        }

        return $request->attributes->get($key);
    }

    public static function pattern(bool $seconds = false, ?string $mode = null): string
    {
        return ($mode ?? self::mode()) === '24'
            ? ($seconds ? 'H:i:s' : 'H:i')
            : ($seconds ? 'h:i:s A' : 'h:i A');
    }

    public static function inputLabel(string $label): string
    {
        return $label.(self::mode() === '24' ? ' (24-hour)' : '');
    }

    public static function format(string|DateTimeInterface|null $value, bool $seconds = false, ?string $mode = null): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return ($value instanceof DateTimeInterface ? Carbon::instance($value) : Carbon::parse($value))
            ->format(self::pattern($seconds, $mode));
    }

    public static function dateTime(?DateTimeInterface $value, bool $seconds = false): string
    {
        return $value ? Carbon::instance($value)->format('d M Y, '.self::pattern($seconds)) : '—';
    }

    /** Keep saved next-day suffixes; never infer a date or change calculation snapshots. */
    public static function clockLabel(string $label): string
    {
        $parts = explode(' · ', $label, 2);
        if (! preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/', $parts[0])) {
            return $label;
        }

        return self::format($parts[0]).(isset($parts[1]) ? ' · '.$parts[1] : '');
    }

    public static function canonical(?string $value, string $mode, ?string $period = null): ?string
    {
        if (! in_array($mode, ['12', '24'], true)) {
            throw new InvalidArgumentException('Choose a valid time format.');
        }
        $value = trim($value ?? '');
        if ($value === '') {
            return null;
        }
        $pattern = $mode === '12' ? '/\A(0?[1-9]|1[0-2]):([0-5]\d)\z/' : '/\A([01]?\d|2[0-3]):([0-5]\d)\z/';
        if (! preg_match($pattern, $value, $parts) || ($mode === '12' && ! in_array($period, ['AM', 'PM'], true))) {
            throw new InvalidArgumentException($mode === '12' ? 'Enter a valid time and choose AM or PM.' : 'Enter a valid time from 00:00 to 23:59.');
        }
        $hour = (int) $parts[1];
        if ($mode === '12') {
            $hour = ($hour % 12) + ($period === 'PM' ? 12 : 0);
        }

        return sprintf('%02d:%s', $hour, $parts[2]);
    }

    /** Normalize visible values on the server too; never trust a stale hidden value. */
    public static function normalizeInputs(Request $request, array $fields): void
    {
        $normalized = [];
        foreach ($fields as $field) {
            if (! $request->exists($field.'_display')) {
                continue; // Existing API/canonical submissions remain supported.
            }
            $value = $request->input($field.'_display');
            $mode = $request->input($field.'_format');
            $period = $request->input($field.'_period');
            if ((! is_string($value) && $value !== null) || ! is_string($mode) || (! is_string($period) && $period !== null)) {
                throw ValidationException::withMessages([$field => 'Enter a valid time.']);
            }
            try {
                $normalized[$field] = self::canonical($value, $mode, $period);
            } catch (InvalidArgumentException $error) {
                throw ValidationException::withMessages([$field => $error->getMessage()]);
            }
        }
        $request->merge($normalized);
    }
}
