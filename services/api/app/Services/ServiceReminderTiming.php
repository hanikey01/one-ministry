<?php

namespace App\Services;

use Carbon\CarbonImmutable;

final class ServiceReminderTiming
{
    public function scheduledForUtc(CarbonImmutable $serviceStart, int $leadMinutes): CarbonImmutable
    {
        return $serviceStart->utc()->subMinutes($leadMinutes);
    }

    public function isDue(CarbonImmutable $serviceStart, int $leadMinutes, CarbonImmutable $now): bool
    {
        $startUtc = $serviceStart->utc();
        $nowUtc = $now->utc();
        return $startUtc->isAfter($nowUtc) && $this->scheduledForUtc($startUtc, $leadMinutes)->lessThanOrEqualTo($nowUtc);
    }

    public function displayStart(CarbonImmutable $serviceStart, string $timezone): string
    {
        return $serviceStart->utc()->setTimezone($timezone)->format('l, F j \\a\\t g:i A').' · '.str_replace('_', ' ', $timezone);
    }

    public function insideQuietHours(CarbonImmutable $now, ?string $timezone, ?string $startTime, ?string $endTime): bool
    {
        if (! $timezone || ! $startTime || ! $endTime) return false;
        $local = $now->utc()->setTimezone($timezone);
        $start = CarbonImmutable::parse($local->toDateString().' '.$startTime, $timezone);
        $end = CarbonImmutable::parse($local->toDateString().' '.$endTime, $timezone);
        if ($end->lessThanOrEqualTo($start)) return $local->greaterThanOrEqualTo($start) || $local->lessThan($end);
        return $local->betweenIncluded($start, $end);
    }
}
