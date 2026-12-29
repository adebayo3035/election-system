<?php
declare(strict_types=1);

class Setting
{
    public static function all(): array
    {
        $rows = db_all('SELECT setting_key, setting_value FROM settings');
        $out = [];
        foreach ($rows as $r) $out[$r['setting_key']] = $r['setting_value'];
        return $out;
    }

    public static function updateMany(array $kv): void
    {
        foreach ($kv as $key => $value) {
            set_setting((string)$key, (string)$value);
        }
    }
}