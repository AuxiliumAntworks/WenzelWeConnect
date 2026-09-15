<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use RuntimeException;
use Throwable;

final class ImprovementSuggestionRepository
{
    public static function insert(PDO $pdo, array $data): int
    {
        if ($pdo->inTransaction()) { throw new RuntimeException('Die Vorschlagsanlage benötigt eine eigene Transaktion.'); }
        $columns = DatabaseSchema::columns($pdo, 'improvement_suggestions');
        if (!isset($columns['referrer_url'], $columns['referrer_path'])) { unset($data['referrer_url'], $data['referrer_path']); }
        $pdo->beginTransaction();
        try {
            $insert = static function(PDO $db) use ($data): int {
                $names = array_keys($data);
                $stmt = $db->prepare('INSERT INTO improvement_suggestions ('.implode(',', $names).',status,created_at,updated_at) VALUES (:'.implode(',:', $names).",'new',NOW(),NOW())");
                $stmt->execute($data);
                return (int)$db->lastInsertId();
            };
            $id = method_exists($pdo, 'withoutAudit') ? $pdo->withoutAudit($insert) : $insert($pdo);
            if ($id <= 0) { throw new RuntimeException('Die ID des gespeicherten Verbesserungsvorschlags konnte nicht ermittelt werden.'); }
            $verify = $pdo->prepare('SELECT id FROM improvement_suggestions WHERE id=:id LIMIT 1');
            $verify->execute([':id'=>$id]);
            if ((int)$verify->fetchColumn() !== $id) { throw new RuntimeException('Der gespeicherte Verbesserungsvorschlag konnte nicht bestätigt werden.'); }
            $pdo->commit();
            return $id;
        } catch (Throwable $e) { if ($pdo->inTransaction()) { $pdo->rollBack(); } throw $e; }
    }
}
