<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/logger.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        DB_HOST, DB_PORT, DB_NAME
    );

    log_debug('db.connect.begin', ['host' => DB_HOST, 'port' => DB_PORT, 'db' => DB_NAME]);

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        log_info('db.connect.success', ['host' => DB_HOST, 'db' => DB_NAME]);
    } catch (PDOException $e) {
        log_critical('db.connect.failed', [
            'host'    => DB_HOST,
            'db'      => DB_NAME,
            'error'   => $e->getMessage(),
            'code'    => $e->getCode(),
        ]);
        http_response_code(500);
        header('Content-Type: application/json');
        echo json_encode([
            'ok'      => false,
            'error'   => 'database_unavailable',
            'message' => APP_DEBUG ? $e->getMessage() : 'Database connection failed.',
        ]);
        exit;
    }

    return $pdo;
}

function db_query(string $sql, array $params = []): PDOStatement
{
    $start = microtime(true);
    $shortSql = preg_replace('/\s+/', ' ', trim($sql));
    if (strlen($shortSql) > 200) {
        $shortSql = substr($shortSql, 0, 200) . '…';
    }

    try {
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $ms = round((microtime(true) - $start) * 1000, 2);

        if ($ms >= 500) {
            log_warning('db.slow_query', [
                'duration_ms' => $ms,
                'sql'         => $shortSql,
                'param_count' => count($params),
            ]);
        } else {
            log_debug('db.query', [
                'duration_ms' => $ms,
                'sql'         => $shortSql,
                'row_count'   => $stmt->rowCount(),
                'params'      => APP_DEBUG ? $params : null,
            ]);
        }
        return $stmt;
    } catch (PDOException $e) {
        log_error('db.query_failed', [
            'sql'         => $shortSql,
            'param_count' => count($params),
            'params'      => APP_DEBUG ? $params : null,
            'error'       => $e->getMessage(),
            'code'        => $e->getCode(),
        ]);
        throw $e;
    }
}

function db_one(string $sql, array $params = []): ?array
{
    $row = db_query($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function db_all(string $sql, array $params = []): array
{
    return db_query($sql, $params)->fetchAll();
}

function db_scalar(string $sql, array $params = [], mixed $default = null): mixed
{
    $val = db_query($sql, $params)->fetchColumn();
    return $val === false ? $default : $val;
}

function db_insert(string $sql, array $params = []): int
{
    db_query($sql, $params);
    return (int) db()->lastInsertId();
}

/** Transaction helpers that log begin/commit/rollback for troubleshooting. */
function db_begin(string $label = ''): void
{
    db()->beginTransaction();
    log_debug('db.tx.begin', ['label' => $label]);
}

function db_commit(string $label = ''): void
{
    db()->commit();
    log_debug('db.tx.commit', ['label' => $label]);
}

function db_rollback(string $label = '', ?string $reason = null): void
{
    if (db()->inTransaction()) {
        db()->rollBack();
    }
    log_debug('db.tx.rollback', ['label' => $label, 'reason' => $reason]);
}