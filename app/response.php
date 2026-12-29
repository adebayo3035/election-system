<?php
declare(strict_types=1);

require_once __DIR__ . '/logger.php';

/** Read JSON or form body once per request. */
function request_input(): array
{
    static $cached = null;
    if ($cached !== null) return $cached;

    $raw = file_get_contents('php://input');
    $data = [];
    if ($raw !== false && $raw !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $data = $decoded;
        }
    }
    if (!$data) {
        $data = $_POST;
    }
    $cached = $data;
    return $data;
}

/** Emit JSON response + always log the outcome. */
function json_out(array $payload, int $status = 200): never
{
    $duration = elapsed_ms();
    $level = $status >= 500 ? 'ERROR' : ($status >= 400 ? 'WARNING' : 'INFO');

    $isMonitorPoll = str_contains($_SERVER['REQUEST_URI'] ?? '', '/api/monitor.php');
    $skipLog = $isMonitorPoll && !APP_LOG_MONITOR_POLLS && $status === 200;

    if (!$skipLog) {
        app_log($level, 'http.response', [
            'status'      => $status,
            'duration_ms' => $duration,
            'path'        => parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH),
            'ok'          => $payload['ok'] ?? null,
            'error'       => $payload['error'] ?? null,
            'message'     => $payload['message'] ?? null,
        ]);
    }

    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Request-Id: ' . request_id());
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_ok(array $data = []): never
{
    json_out(['ok' => true] + $data);
}

function json_err(string $error, string $message = '', int $status = 400, array $extra = []): never
{
    json_out([
        'ok'      => false,
        'error'   => $error,
        'message' => $message !== '' ? $message : $error,
    ] + $extra, $status);
}

function require_method(string $method): void
{
    $actual = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if ($actual !== strtoupper($method)) {
        log_warning('http.method_not_allowed', [
            'expected' => strtoupper($method),
            'actual'   => $actual,
            'path'     => parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH),
        ]);
        json_err('method_not_allowed', 'HTTP ' . $method . ' required.', 405);
    }
}

function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

/**
 * Log the entry to an endpoint, including a scrubbed request snapshot.
 * Call this as the first line of every endpoint after bootstrap.
 */
function log_endpoint_entry(string $endpoint, ?array $input = null): void
{
    $ctx = [
        'endpoint' => $endpoint,
        'method'   => $_SERVER['REQUEST_METHOD'] ?? null,
    ];
    if ($input !== null) {
        $ctx['input_keys'] = array_keys($input);
        if (APP_DEBUG) {
            $ctx['input'] = scrub_context($input);
        }
    }
    if (!empty($_FILES)) {
        $ctx['files'] = array_map(fn($f) => [
            'name' => $f['name'] ?? null,
            'size' => $f['size'] ?? null,
            'error' => $f['error'] ?? null,
        ], $_FILES);
    }
    log_info('endpoint.entry', $ctx);
}