<?php
declare(strict_types=1);
namespace App\Services;

use PDO;

final class InternalTransportRequestContext
{
    public static function forLead(PDO $pdo, int $id): array
    {
        $stmt = $pdo->prepare('SELECT metadata_json FROM leads WHERE id=:id');
        $stmt->execute([':id'=>$id]);
        $data = json_decode((string)($stmt->fetchColumn() ?: ''), true);
        return is_array($data) && ($data['request_origin'] ?? '') === 'internal' ? $data : [];
    }
}
