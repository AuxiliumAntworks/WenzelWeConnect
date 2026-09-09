<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use RuntimeException;

final class UserProfilePhotoService
{
    public static function load(PDO $pdo, int $userId, int $connectionId): array
    {
        $connection = M365ProfileService::connection($pdo, $userId, $connectionId);
        if (!$connection || (int)$connection['id'] !== $connectionId) { throw new RuntimeException('Microsoft-Verbindung nicht gefunden.'); }
        $access = M365ConnectionTokenService::accessToken($pdo, $userId, $connectionId);
        $photo = GraphClient::binary('https://graph.microsoft.com/v1.0/me/photo/%24value', $access);
        $mime = strtolower(trim(explode(';', (string)$photo['content_type'])[0]));
        if (!in_array($mime, ['image/jpeg','image/png','image/gif','image/webp'], true)) { $mime = 'image/jpeg'; }
        return ['mime'=>$mime, 'body'=>$photo['body']];
    }
}
