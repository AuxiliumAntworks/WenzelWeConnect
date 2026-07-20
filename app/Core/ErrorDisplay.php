<?php

declare(strict_types=1);

namespace App\Core;

final class ErrorDisplay
{
    public static function configureFromEnvironment(): bool
    {
        return self::configure(Env::get('APP_DEBUG', 'false'));
    }

    public static function configure(mixed $value): bool
    {
        $debug = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false;

        error_reporting(E_ALL);
        ini_set('display_errors', $debug ? '1' : '0');
        ini_set('display_startup_errors', $debug ? '1' : '0');
        ini_set('log_errors', '1');

        return $debug;
    }
}
