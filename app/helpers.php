<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

/** Escape HTML (for any server-rendered bits / public results page). */
function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Generate a readable token code: PREFIX-XXXX-XXXX
 * Alphabet excludes ambiguous chars: 0 O 1 I L
 */
function generate_token_code(?string $prefix = null): string
{
    $prefix = $prefix ?: (string) setting('token_prefix', 'KNG');
    $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $prefix));
    if ($prefix === '') $prefix = 'KNG';

    $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'; // no 0,1,I,L,O
    $gen = function (int $len) use ($alphabet): string {
        $out = '';
        $max = strlen($alphabet) - 1;
        for ($i = 0; $i < $len; $i++) {
            $out .= $alphabet[random_int(0, $max)];
        }
        return $out;
    };

    return sprintf('%s-%s-%s', $prefix, $gen(4), $gen(4));
}

/** Normalize user-entered token: trim, uppercase, collapse spaces. */
function normalize_token(string $code): string
{
    $code = strtoupper(trim($code));
    $code = preg_replace('/\s+/', '', $code);
    return $code ?? '';
}

/** Get a setting value (cached per request). */
function setting(string $key, mixed $default = null): mixed
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (db_all('SELECT setting_key, setting_value FROM settings') as $row) {
            $cache[$row['setting_key']] = $row['setting_value'];
        }
    }
    return array_key_exists($key, $cache) ? $cache[$key] : $default;
}

function setting_bool(string $key, bool $default = false): bool
{
    $v = setting($key);
    if ($v === null) return $default;
    return in_array(strtolower((string)$v), ['1', 'true', 'yes', 'on'], true);
}

function setting_int(string $key, int $default = 0): int
{
    $v = setting($key);
    return $v === null ? $default : (int)$v;
}

/** Set (upsert) a setting. */
function set_setting(string $key, string $value): void
{
    db_query(
        'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)',
        [$key, $value]
    );
}

/** Write an audit log entry. */
function audit(string $action, array $details = [], ?int $adminId = null): void
{
    if ($adminId === null) {
        $a = current_admin();
        $adminId = $a['id'] ?? null;
    }
    db_query(
        'INSERT INTO audit_logs (admin_id, action, details, ip_address) VALUES (?, ?, ?, ?)',
        [$adminId, $action, $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null, client_ip()]
    );
}

/** Current election (most recent). */
function current_election(): ?array
{
    return db_one('SELECT * FROM elections ORDER BY id DESC LIMIT 1');
}

/** The single Coordinator position of an election (first position). */
function coordinator_position(int $electionId): ?array
{
    return db_one(
        'SELECT * FROM positions WHERE election_id = ? ORDER BY display_order ASC, id ASC LIMIT 1',
        [$electionId]
    );
}

/** Validate an uploaded image; returns stored relative path or throws. */
function store_candidate_photo(array $file): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        log_warning('upload.store.failed', ['reason' => 'upload_error', 'error_code' => $file['error'] ?? null]);
        throw new RuntimeException('Photo upload failed or missing.');
    }
    $maxKb = setting_int('max_photo_size_kb', 2048);
    if ($file['size'] > $maxKb * 1024) {
        log_warning('upload.store.failed', ['reason' => 'too_large', 'size_kb' => round($file['size'] / 1024, 1), 'max_kb' => $maxKb]);
        throw new RuntimeException("Photo exceeds {$maxKb} KB limit.");
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($allowed[$mime])) {
        log_warning('upload.store.failed', ['reason' => 'invalid_mime', 'mime' => $mime]);
        throw new RuntimeException('Only JPG, PNG or WEBP images are allowed.');
    }
    if (!is_dir(CANDIDATE_UPLOAD_DIR) && !mkdir(CANDIDATE_UPLOAD_DIR, 0775, true)) {
        log_error('upload.store.failed', ['reason' => 'mkdir_failed', 'dir' => CANDIDATE_UPLOAD_DIR]);
        throw new RuntimeException('Upload directory is not writable.');
    }
    $name = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
    $dest = CANDIDATE_UPLOAD_DIR . '/' . $name;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        log_error('upload.store.failed', ['reason' => 'move_failed', 'dest' => $dest]);
        throw new RuntimeException('Could not save uploaded photo.');
    }
    log_info('upload.store.success', [
        'stored_as' => 'uploads/candidates/' . $name,
        'mime'      => $mime,
        'size_kb'   => round($file['size'] / 1024, 1),
    ]);
    return 'uploads/candidates/' . $name;
}

function delete_candidate_photo(string $relativePath): void
{
    if ($relativePath === '') return;
    $full = PUBLIC_ROOT . '/' . ltrim($relativePath, '/');
    if (is_file($full)) {
        @unlink($full);
    }
}