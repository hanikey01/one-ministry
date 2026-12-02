<?php

namespace Tests\Unit;

use App\Services\EmailTemplateService;
use PHPUnit\Framework\TestCase;

class NotificationTemplateCatalogTest extends TestCase
{
    public function test_remaining_operational_templates_are_bounded_and_registered(): void
    {
        $catalog = EmailTemplateService::catalog();

        foreach (['event_update', 'assignment_alert', 'security_alert', 'school_update', 'operational_alert'] as $key) {
            $this->assertArrayHasKey($key, $catalog);
            $this->assertNotEmpty($catalog[$key]['subject']);
            $this->assertNotEmpty($catalog[$key]['body']);
        }

        $this->assertArrayNotHasKey('prayer_text', $catalog['assignment_alert']['variables']);
        $this->assertArrayNotHasKey('care_notes', $catalog['assignment_alert']['variables']);
        $this->assertArrayNotHasKey('password', $catalog['security_alert']['variables']);
        $this->assertArrayNotHasKey('provider_credentials', $catalog['operational_alert']['variables']);
    }
}
