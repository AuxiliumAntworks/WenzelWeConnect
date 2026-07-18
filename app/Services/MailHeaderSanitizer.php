<?php

declare(strict_types=1);

namespace App\Services;

final class MailHeaderSanitizer
{
    public static function sanitize(string $value): string
    {
        return str_replace(["\r", "\n"], '', $value);
    }
}
