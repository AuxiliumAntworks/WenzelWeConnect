<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\CompactChangeLog;
use PDO;

final class ChangeLogMaintenance
{
    public function __construct(private PDO $pdo) {}

    public function cutoff(): string
    {
        return (string)$this->pdo->query('SELECT DATE_SUB(NOW(), INTERVAL 30 DAY)')->fetchColumn();
    }

    public function deleteExpiredBatch(string $cutoff, int $limit = 500): int
    {
        $this->requireOwnTransaction();
        $limit = max(1, min(500, $limit));
        $statement = $this->pdo->prepare('DELETE FROM change_logs WHERE created_at < :cutoff ORDER BY created_at, id LIMIT '.$limit);
        $statement->execute([':cutoff' => $cutoff]);
        return $statement->rowCount();
    }

    /** Primary-key cursor: bounded, restartable and excludes concurrent new inserts. */
    public function compactBatch(int $afterId, int $throughId, string $cutoff, int $limit = 50): array
    {
        $this->requireOwnTransaction();
        $limit = max(1, min(50, $limit));
        $this->pdo->beginTransaction();
        try {
            // JSON_KEYS returns names only; historical multi-MB values stay on the server.
            // Field lists over 128 KiB cannot be a normal list of SQL column identifiers.
            $statement = $this->pdo->prepare('SELECT id, CASE WHEN JSON_VALID(changed_fields) THEN
                CASE JSON_TYPE(changed_fields)
                    WHEN "OBJECT" THEN JSON_KEYS(changed_fields)
                    WHEN "ARRAY" THEN IF(OCTET_LENGTH(changed_fields)<=131072,changed_fields,"[]")
                    ELSE "[]" END ELSE "[]" END AS fields
                FROM change_logs WHERE id>:after_id AND id<=:through_id AND created_at>=:cutoff
                ORDER BY id LIMIT '.$limit.' FOR UPDATE');
            $statement->execute([':after_id'=>$afterId, ':through_id'=>$throughId, ':cutoff'=>$cutoff]);
            $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
            $update = $this->pdo->prepare('UPDATE change_logs SET before_data=NULL, after_data=NULL,
                changed_fields=:fields, meta_data=NULL, url=NULL, method=NULL, ip_address=NULL,
                user_agent=NULL, reverted_by=NULL, reverted_at=NULL WHERE id=:id');
            foreach ($rows as $row) {
                $update->execute([
                    ':fields'=>json_encode(CompactChangeLog::decodeFields($row['fields']), JSON_THROW_ON_ERROR),
                    ':id'=>$row['id'],
                ]);
                $afterId = (int)$row['id'];
            }
            $this->pdo->commit();
            return ['processed'=>count($rows), 'after_id'=>$afterId, 'done'=>count($rows)<$limit];
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $error;
        }
    }

    private function requireOwnTransaction(): void
    {
        if ($this->pdo->inTransaction()) {
            throw new \LogicException('Change-log maintenance must run outside business transactions.');
        }
    }
}
