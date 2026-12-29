<?php
declare(strict_types=1);

/**
 * Central configuration.
 * Edit DB credentials + base URL for your environment.
 */

// ---- Database (XAMPP defaults) ----
define('DB_HOST', getenv('KINGREM_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('KINGREM_DB_PORT') ?: '3306');
define('DB_NAME', getenv('KINGREM_DB_NAME') ?: 'kingrem_election');
define('DB_USER', getenv('KINGREM_DB_USER') ?: 'root');
define('DB_PASS', getenv('KINGREM_DB_PASS') ?: '');

// ---- App ----
define('APP_NAME', 'Kingrem Election');
define('APP_TIMEZONE', 'Africa/Lagos');
define('APP_DEBUG', true);               // set false in production
define('APP_LOG_MONITOR_POLLS', false); // true only for debugging monitor page

// Base URL path (no trailing slash). Empty if project is at domain root.
// Example: '/kingrem/public' for http://localhost/kingrem/public
define('APP_BASE_PATH', getenv('KINGREM_BASE_PATH') ?: '/kingrem/public');

// Filesystem paths
define('APP_ROOT', dirname(__DIR__));
define('PUBLIC_ROOT', APP_ROOT . '/public');
define('UPLOAD_DIR', PUBLIC_ROOT . '/uploads');
define('CANDIDATE_UPLOAD_DIR', UPLOAD_DIR . '/candidates');

// ---- Security ----
define('SESSION_NAME', 'kingrem_sid');
define('SESSION_LIFETIME', 60 * 60 * 8);       // 8h
define('CSRF_HEADER', 'HTTP_X_CSRF_TOKEN');
define('CSRF_SESSION_KEY', 'csrf_token');

// Rate limit token validation
define('TOKEN_RATE_WINDOW_MINUTES', 10);
define('TOKEN_RATE_MAX_ATTEMPTS', 15);

// ---- Runtime ----
date_default_timezone_set(APP_TIMEZONE);

if (APP_DEBUG) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
}