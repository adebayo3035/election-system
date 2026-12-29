<?php
declare(strict_types=1);

/**
 * Lightweight structured JSON-lines logger.
 *
 * Writes:
 *   storage/logs/app-YYYY-MM-DD.log       (all levels)
 *   storage/logs/error-YYYY-MM-DD.log     (ERROR + CRITICAL)
 *   storage/logs/audit-YYYY-MM-DD.log     (business/security events, optional mirror)
 *
 * Every line is JSON with: ts, level, message, context, request{id,method,uri,ip}
 */

require_once __DIR__ . '/config.php';

if (!defined('APP_REQUEST_START')) {
    define('APP_REQUEST_START', microtime(true));
}

function request_id(): string
{
    static $id = null;
    if ($id === null) {
        $id = $_SERVER['HTTP_X_REQUEST_ID'] ?? bin2hex(random_bytes(8));
    }
    return $id;
}

function app_log(string $level, string $message, array $context = []): void
{
    $level = strtoupper($level);
    $valid = ['DEBUG', 'INFO', 'NOTICE', 'WARNING', 'ERROR', 'CRITICAL'];
    if (!in_array($level, $valid, true)) {
        $level = 'INFO';
    }

    // Skip DEBUG when not in debug mode
    if ($level === 'DEBUG' && !APP_DEBUG) {
        return;
    }

    $logDir = APP_ROOT . '/storage/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0775, true);
    }

    $now = new DateTimeImmutable('now');
    $entry = [
        'ts'      => $now->format('Y-m-d H:i:s.v'),
        'level'   => $level,
        'message' => $message,
        'context' => $context ?: null,
        'request' => [
            'id'     => request_id(),
            'method' => $_SERVER['REQUEST_METHOD'] ?? null,
            'uri'    => $_SERVER['REQUEST_URI'] ?? null,
            'ip'     => $_SERVER['REMOTE_ADDR'] ?? null,
        ],
    ];

    $line = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;

    $mainFile = $logDir . '/app-' . $now->format('Y-m-d') . '.log';
    @file_put_contents($mainFile, $line, FILE_APPEND | LOCK_EX);

    if (in_array($level, ['ERROR', 'CRITICAL'], true)) {
        $errFile = $logDir . '/error-' . $now->format('Y-m-d') . '.log';
        @file_put_contents($errFile, $line, FILE_APPEND | LOCK_EX);
    }
}

/** Shortcut loggers — keeps call sites tidy. */
function log_debug(string $msg, array $ctx = []): void    { app_log('DEBUG', $msg, $ctx); }
function log_info(string $msg, array $ctx = []): void     { app_log('INFO', $msg, $ctx); }
function log_notice(string $msg, array $ctx = []): void   { app_log('NOTICE', $msg, $ctx); }
function log_warning(string $msg, array $ctx = []): void  { app_log('WARNING', $msg, $ctx); }
function log_error(string $msg, array $ctx = []): void    { app_log('ERROR', $msg, $ctx); }
function log_critical(string $msg, array $ctx = []): void { app_log('CRITICAL', $msg, $ctx); }

/** Prune logs older than N days. */
function app_log_prune(int $keepDays = 14): void
{
    $logDir = APP_ROOT . '/storage/logs';
    if (!is_dir($logDir)) return;
    $cutoff = time() - ($keepDays * 86400);
    $removed = 0;
    foreach (glob($logDir . '/*.log') ?: [] as $file) {
        if (@filemtime($file) < $cutoff && @unlink($file)) {
            $removed++;
        }
    }
    if ($removed > 0) {
        log_info('logger.pruned', ['removed_files' => $removed, 'keep_days' => $keepDays]);
    }
}

/** Elapsed ms since request start. */
function elapsed_ms(): float
{
    return round((microtime(true) - APP_REQUEST_START) * 1000, 2);
}

/**
 * Safe context scrubber — remove any keys that could leak secrets.
 * Call before logging untrusted request payloads.
 */
function scrub_context(array $ctx): array
{
    $sensitive = ['password', 'password_hash', 'csrf_token', 'token', 'invite_code', 'token_code'];
    foreach ($ctx as $k => $v) {
        if (in_array(strtolower((string)$k), $sensitive, true)) {
            $ctx[$k] = '***';
        } elseif (is_array($v)) {
            $ctx[$k] = scrub_context($v);
        }
    }
    return $ctx;
}