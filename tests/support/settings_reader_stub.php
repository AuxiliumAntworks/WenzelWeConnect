<?php
namespace App\Services;

/** Isolates settings for domain tests; SettingsReader itself has separate PDO tests. */
final class SettingsReader
{
    public static function offer(?\PDO $pdo, string $key, string $default = ''): string
    {
        return function_exists('offer_setting_value') ? (string)\offer_setting_value($key, $default) : $default;
    }
    public static function design(?\PDO $pdo, string $key, string $default = ''): string
    {
        return function_exists('design_setting_value') ? (string)\design_setting_value($key, $default) : $default;
    }
}
