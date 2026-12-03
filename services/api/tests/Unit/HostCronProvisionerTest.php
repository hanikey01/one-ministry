<?php

namespace Tests\Unit;

use App\Services\HostCronProvisioner;
use PHPUnit\Framework\TestCase;

final class HostCronProvisionerTest extends TestCase
{
    public function test_installer_preserves_other_jobs_and_replaces_only_its_own_entry(): void
    {
        $existing = "0 2 * * * /usr/bin/backup\n*/5 * * * * old-command # one-ministry-scheduler\n";
        $line = HostCronProvisioner::cronLine('/usr/bin/php', '/home/ministry/app');
        $updated = HostCronProvisioner::withSchedulerLine($existing, $line);

        $this->assertStringContainsString("0 2 * * * /usr/bin/backup\n", $updated);
        $this->assertStringNotContainsString('old-command', $updated);
        $this->assertSame(1, substr_count($updated, '# one-ministry-scheduler'));
        $this->assertSame($updated, HostCronProvisioner::withSchedulerLine($updated, $line));
    }

    public function test_scheduler_line_uses_five_minutes_and_quotes_application_paths(): void
    {
        $line = HostCronProvisioner::cronLine('/usr/local/bin/php', '/home/ministry/my site');

        $this->assertStringStartsWith('*/5 * * * * ', $line);
        $this->assertStringContainsString(escapeshellarg('/home/ministry/my site'), $line);
        $this->assertStringContainsString("artisan schedule:run", $line);
    }
}
