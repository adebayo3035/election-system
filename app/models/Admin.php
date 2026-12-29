<?php
declare(strict_types=1);

class Admin
{
    public static function find(int $id): ?array
    {
        return db_one('SELECT * FROM admins WHERE id = ?', [$id]);
    }

    public static function findByEmail(string $email): ?array
    {
        return db_one('SELECT * FROM admins WHERE email = ?', [strtolower(trim($email))]);
    }

    public static function create(string $name, string $email, string $password): int
    {
        return db_insert(
            'INSERT INTO admins (name, email, password_hash) VALUES (?, ?, ?)',
            [trim($name), strtolower(trim($email)), password_hash($password, PASSWORD_DEFAULT)]
        );
    }

    public static function verifyPassword(array $admin, string $password): bool
    {
        return password_verify($password, $admin['password_hash']);
    }

    public static function touchLogin(int $id): void
    {
        db_query('UPDATE admins SET last_login_at = NOW() WHERE id = ?', [$id]);
    }

    public static function updatePassword(int $id, string $password): void
    {
        db_query(
            'UPDATE admins SET password_hash = ? WHERE id = ?',
            [password_hash($password, PASSWORD_DEFAULT), $id]
        );
    }

    public static function updateProfile(int $id, string $name, string $email): void
    {
        db_query(
            'UPDATE admins SET name = ?, email = ? WHERE id = ?',
            [trim($name), strtolower(trim($email)), $id]
        );
    }
}