<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/logger.php';
require_once __DIR__ . '/response.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/helpers.php';

spl_autoload_register(function (string $class): void {
    $file = __DIR__ . '/models/' . $class . '.php';
    if (is_file($file)) {
        require_once $file;
        log_debug('autoload.model', ['class' => $class]);
    }
});

// ---- Log every request start (DEBUG) ----
log_debug('http.request', [
    'method'  => $_SERVER['REQUEST_METHOD'] ?? null,
    'path'    => parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH),
    'query'   => $_GET ?: null,
    'referer' => $_SERVER['HTTP_REFERER'] ?? null,
    'user_agent' => isset($_SERVER['HTTP_USER_AGENT'])
        ? substr((string)$_SERVER['HTTP_USER_AGENT'], 0, 120) : null,
    'content_length' => $_SERVER['CONTENT_LENGTH'] ?? null,
]);

// ---- Global exception handler ----
set_exception_handler(function (Throwable $e): void {
    log_critical('uncaught_exception', [
        'class'   => get_class($e),
        'message' => $e->getMessage(),
        'file'    => $e->getFile(),
        'line'    => $e->getLine(),
        'trace'   => APP_DEBUG ? $e->getTraceAsString() : null,
    ]);

    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json');
        header('X-Request-Id: ' . request_id());
    }
    echo json_encode([
        'ok'      => false,
        'error'   => 'server_error',
        'message' => APP_DEBUG ? $e->getMessage() : 'Something went wrong.',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
});

// ---- PHP warnings/notices → log lines ----
set_error_handler(function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false; // respect @ suppression
    }
    $levels = [
        E_WARNING         => 'WARNING',
        E_USER_WARNING    => 'WARNING',
        E_NOTICE          => 'NOTICE',
        E_USER_NOTICE     => 'NOTICE',
        E_DEPRECATED      => 'DEBUG',
        E_USER_DEPRECATED => 'DEBUG',
        E_ERROR           => 'ERROR',
        E_USER_ERROR      => 'ERROR',
    ];
    app_log($levels[$severity] ?? 'ERROR', 'php.error', [
        'severity' => $severity,
        'message'  => $message,
        'file'     => $file,
        'line'     => $line,
    ]);
    return false;
});

// ---- Shutdown handler: detect fatals that bypassed exception handler ----
register_shutdown_function(function (): void {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        log_critical('php.fatal', [
            'type'    => $err['type'],
            'message' => $err['message'],
            'file'    => $err['file'],
            'line'    => $err['line'],
        ]);
    }
});