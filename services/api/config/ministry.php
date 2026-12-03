<?php

return [
    'public_service_reminders_enabled' => false,
    'visit_scheduler_enabled' => (bool) env('VISIT_SCHEDULER_ENABLED', true),
    'playback_diagnostic_retention_days' => (int) env('PLAYBACK_DIAGNOSTIC_RETENTION_DAYS', 7),
    'livestream_probe_regions' => json_decode((string) env('LIVESTREAM_PROBE_REGIONS', '[]'), true) ?: [],
];
