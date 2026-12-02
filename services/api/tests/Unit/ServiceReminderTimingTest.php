<?php

namespace Tests\Unit;

use App\Services\ServiceReminderTiming;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class ServiceReminderTimingTest extends TestCase
{
    public function test_due_time_is_a_utc_instant_independent_of_server_timezone(): void
    {
        $timing = new ServiceReminderTiming();
        $original = date_default_timezone_get();
        date_default_timezone_set('Pacific/Auckland');
        try {
            $serviceStart = CarbonImmutable::parse('2026-03-08 09:00:00', 'America/New_York');
            $serverNow = CarbonImmutable::parse('2026-03-09 01:55:00', 'Pacific/Auckland');
            $this->assertSame('2026-03-08 12:55:00', $serverNow->utc()->format('Y-m-d H:i:s'));
            $this->assertTrue($timing->isDue($serviceStart, 5, $serverNow));
            $this->assertSame('2026-03-08 12:55:00', $timing->scheduledForUtc($serviceStart, 5)->format('Y-m-d H:i:s'));
        } finally {
            date_default_timezone_set($original);
        }
    }

    public function test_spring_daylight_saving_conversion_uses_each_iana_zone(): void
    {
        $timing = new ServiceReminderTiming();
        $serviceStart = CarbonImmutable::parse('2026-03-08 09:00:00', 'America/New_York');
        $this->assertSame('Sunday, March 8 at 9:00 AM · America/New York', $timing->displayStart($serviceStart, 'America/New_York'));
        $this->assertSame('Sunday, March 8 at 6:00 AM · America/Los Angeles', $timing->displayStart($serviceStart, 'America/Los_Angeles'));
        $this->assertSame('Sunday, March 8 at 1:00 PM · UTC', $timing->displayStart($serviceStart, 'UTC'));
    }

    public function test_fall_daylight_saving_transition_produces_one_unambiguous_utc_reminder(): void
    {
        $timing = new ServiceReminderTiming();
        $serviceStart = CarbonImmutable::parse('2026-11-01 09:00:00', 'America/New_York');
        $this->assertSame('2026-11-01 14:00:00', $serviceStart->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-01 13:00:00', $timing->scheduledForUtc($serviceStart, 60)->format('Y-m-d H:i:s'));
        $this->assertTrue($timing->isDue($serviceStart, 60, CarbonImmutable::parse('2026-11-01 13:00:00 UTC')));
    }

    public function test_quiet_hours_are_evaluated_in_the_members_timezone_even_across_midnight(): void
    {
        $timing = new ServiceReminderTiming();
        $now = CarbonImmutable::parse('2026-07-02 03:30:00 UTC');
        $this->assertTrue($timing->insideQuietHours($now, 'America/New_York', '22:00', '07:00'));
        $this->assertFalse($timing->insideQuietHours($now, 'Asia/Tokyo', '22:00', '07:00'));
    }
}
