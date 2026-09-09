<?php
declare(strict_types=1);
namespace App\Services;
/** Isolated transport: tests must never call the real mail delivery implementation. */
final class MailDeliveryService
{
    public static array $calls=[];
    public static bool $succeed=true;
    public static function attachments(mixed ...$arguments): bool
    {
        self::$calls[]=$arguments;
        return self::$succeed;
    }
}
