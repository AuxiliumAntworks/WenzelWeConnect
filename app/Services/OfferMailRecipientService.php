<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

final class OfferMailRecipientService
{
    public static function users(PDO $pdo): array
    {
        $rows = $pdo->query("SELECT id,name,email,".PersonNameQueryService::columns($pdo, 'users')." FROM users WHERE status='active' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
        $recipients = [];
        foreach ($rows as $row) {
            $row['email'] = trim((string)$row['email']);
            if (!filter_var($row['email'], FILTER_VALIDATE_EMAIL)) { continue; }
            $recipients[] = $row;
        }
        return array_values(PersonNameService::forList($recipients));
    }
}
