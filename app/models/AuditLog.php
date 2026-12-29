<?php
declare(strict_types=1);

class AuditLog
{
    public static function recent(int $limit = 100): array
    {
        return db_all(
            'SELECT al.*, a.name AS admin_name
             FROM audit_logs al
             LEFT JOIN admins a ON a.id = al.admin_id
             ORDER BY al.id DESC LIMIT ?',
            [$limit]
        );
    }
}