<?php

declare(strict_types=1);

namespace App\Support;

final class DurationFormatter
{
    public static function compact(?int $minutes): string
    {
        if ($minutes === null) {
            return '—';
        }

        $hours = intdiv($minutes, 60);
        $remainder = $minutes % 60;

        if ($hours === 0) {
            return $remainder.'m';
        }

        return $hours.'h'.($remainder > 0 ? $remainder.'m' : '');
    }
}
