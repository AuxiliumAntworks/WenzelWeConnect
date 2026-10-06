<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/** Phone placeholders for the user already selected by the calling template context. */
final class UserPhoneVariableService
{
    /** Read only: no schema setup, Microsoft calls or fallback to the session user. */
    public static function forUser(?PDO $pdo, array $user): array
    {
        $values = ['phone'=>(string)($user['phone'] ?? ''), 'mobile'=>(string)($user['mobile'] ?? '')];
        $id = (int)($user['id'] ?? 0);
        if ($pdo && $id > 0 && DatabaseSchema::tableExists($pdo, 'user_signature_values')) {
            $stmt = $pdo->prepare("SELECT field_key,value_text FROM user_signature_values WHERE user_id=? AND field_key IN ('phone','mobile')");
            $stmt->execute([$id]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $values[(string)$row['field_key']] = (string)($row['value_text'] ?? '');
            }
        }
        return self::fromValues($values);
    }

    /** Captured tenant inputs use this pure map without a later live read. */
    public static function fromValues(array $values): array
    {
        return [
            '{user.phone}'=>(string)($values['phone'] ?? ''),
            '{{user.phone}}'=>(string)($values['phone'] ?? ''),
            '{user.mobile}'=>(string)($values['mobile'] ?? ''),
            '{{user.mobile}}'=>(string)($values['mobile'] ?? ''),
        ];
    }
}
