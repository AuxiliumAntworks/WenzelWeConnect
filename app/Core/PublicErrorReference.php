<?php
declare(strict_types=1);
namespace App\Core;

final class PublicErrorReference
{
    public static function record(\Throwable $error, string $context): string
    {
        $reference = 'AUTH-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4));
        error_log($context.' ['.$reference.']: '.(string)$error);
        return $reference;
    }
}
