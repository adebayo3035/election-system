<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/bootstrap.php';

log_endpoint_entry('settings', request_input());
$admin = require_admin();
require_csrf_on_write();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $settings = Setting::all();
    log_info('settings.get.success', ['count' => count($settings)]);
    json_ok(['settings' => $settings]);
}

require_method('POST');
$in = request_input();

$allowed = [
    'team_name', 'election_title', 'election_year', 'token_prefix',
    'brand_color', 'team_logo', 'monitor_poll_seconds', 'kiosk_reset_seconds',
    'candidate_photo_required', 'max_photo_size_kb',
    'results_visibility', 'registration_open',
];

$updates = [];
foreach ($allowed as $key) {
    if (array_key_exists($key, $in)) {
        $v = $in[$key];
        if (is_bool($v)) $v = $v ? '1' : '0';
        $updates[$key] = (string)$v;
    }
}

if (!$updates) {
    log_warning('settings.update.failed', ['reason' => 'no_valid_fields']);
    json_err('nothing_to_update', 'No valid settings provided.');
}

Setting::updateMany($updates);
audit('settings.update', ['keys' => array_keys($updates)]);
log_info('settings.update.success', ['keys' => array_keys($updates)]);

json_ok(['settings' => Setting::all()]);