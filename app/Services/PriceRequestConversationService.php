<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use PDO;
use RuntimeException;

/** Internal messages belong to the request, independently of prices and response status. */
final class PriceRequestConversationService
{
    public const MAX_LENGTH = 5000;

    public static function ensureSchema(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS spot_price_request_messages (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            request_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            author_name VARCHAR(255) NOT NULL,
            message_text TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_spot_message_request (request_id, created_at, id),
            CONSTRAINT fk_spot_message_request FOREIGN KEY (request_id)
                REFERENCES spot_price_requests (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS spot_price_request_conversation_completion (
            request_id INT UNSIGNED NOT NULL PRIMARY KEY,
            completed_by INT UNSIGNED NOT NULL,
            completed_by_name VARCHAR(255) NOT NULL,
            completed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            completed_message_id INT UNSIGNED NOT NULL,
            CONSTRAINT fk_spot_conversation_completion_request FOREIGN KEY (request_id)
                REFERENCES spot_price_requests (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function messages(PDO $pdo, int $requestId): array
    {
        $statement = $pdo->prepare('SELECT id, user_id, author_name, message_text, created_at
            FROM spot_price_request_messages WHERE request_id=:request_id ORDER BY created_at, id');
        $statement->execute([':request_id' => $requestId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** One persisted status for the whole exchange, independent of message authors. */
    public function state(PDO $pdo, int $requestId, int $userId): array
    {
        $statement = $pdo->prepare('SELECT r.created_by, m.id AS last_message_id, m.user_id AS last_author_id,
                c.completed_by, c.completed_by_name, c.completed_at, c.completed_message_id,
                actor.id AS actor_id, actor.name AS actor_name
            FROM spot_price_requests r
            LEFT JOIN spot_price_request_messages m ON m.id=(SELECT latest.id FROM spot_price_request_messages latest
                WHERE latest.request_id=r.id ORDER BY latest.created_at DESC, latest.id DESC LIMIT 1)
            LEFT JOIN spot_price_request_conversation_completion c ON c.request_id=r.id
            LEFT JOIN users actor ON actor.id=? WHERE r.id=?');
        $statement->execute([$userId, $requestId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new RuntimeException('Preisanfrage nicht gefunden.');
        }
        $hasMessages = (int)$row['last_message_id'] > 0;
        $completed = $row['completed_at'] !== null;
        // The controller enforces offers.edit. Any authorized editor can complete, including the last author.
        $authorizedEditor = $userId > 0 && (int)$row['actor_id'] === $userId;
        return $row + [
            'status' => !$hasMessages ? 'empty' : ($completed ? 'completed' : 'open'),
            'can_complete' => $hasMessages && !$completed && $authorizedEditor,
            'can_reopen' => $hasMessages && $completed && (int)$row['actor_id'] > 0,
        ];
    }

    /** A completion/reopening is explicit, authorized and checked against the displayed latest message. */
    public function changeStatus(PDO $pdo, int $requestId, int $userId, int $lastMessageId, string $action): void
    {
        if (!in_array($action, ['complete', 'reopen'], true)) {
            throw new InvalidArgumentException('Ungültige Statusaktion.');
        }
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) $pdo->beginTransaction();
        try {
            // Serialize status changes for the same request without replacing any conversation messages.
            $lock = $pdo->prepare('SELECT id FROM spot_price_requests WHERE id=?'.($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : ''));
            $lock->execute([$requestId]);
            if (!$lock->fetchColumn()) throw new RuntimeException('Preisanfrage nicht gefunden.');
            $state = $this->state($pdo, $requestId, $userId);
            if ($lastMessageId <= 0 || $lastMessageId !== (int)$state['last_message_id']) {
                throw new RuntimeException('Der Gesprächsverlauf hat sich geändert. Bitte neu laden und die neuesten Nachrichten prüfen.');
            }
            if (empty($state[$action === 'complete' ? 'can_complete' : 'can_reopen'])) {
                throw new \DomainException($action === 'complete'
                    ? 'Die Rückfrage ist nicht offen oder der Benutzer ist nicht mehr verfügbar.'
                    : 'Die Rückfrage ist nicht abgeschlossen oder der Benutzer ist nicht mehr verfügbar.');
            }
            if ($action === 'complete') {
                $statement = $pdo->prepare('INSERT INTO spot_price_request_conversation_completion
                    (request_id, completed_by, completed_by_name, completed_message_id) VALUES (?, ?, ?, ?)');
                $statement->execute([$requestId, $userId, $state['actor_name'], $lastMessageId]);
            } else {
                $statement = $pdo->prepare('DELETE FROM spot_price_request_conversation_completion WHERE request_id=?');
                $statement->execute([$requestId]);
            }
            if ($ownsTransaction) $pdo->commit();
        } catch (\Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /** Batch overview status, without reading message contents or interpreting who last replied. */
    public function unansweredRequestIds(PDO $pdo, array $requestIds): array
    {
        return array_keys(array_filter($this->statusesForRequests($pdo, $requestIds), static fn(string $status): bool => $status === 'open'));
    }

    /** @return array<int, string> Persisted conversation status for each existing selected request. */
    public function statusesForRequests(PDO $pdo, array $requestIds): array
    {
        $requestIds = array_values(array_unique(array_filter(array_map('intval', $requestIds), static fn(int $id): bool => $id > 0)));
        if (!$requestIds) return [];
        $placeholders = implode(',', array_fill(0, count($requestIds), '?'));
        $statement = $pdo->prepare('SELECT r.id,
                CASE WHEN NOT EXISTS(SELECT 1 FROM spot_price_request_messages m WHERE m.request_id=r.id) THEN \'empty\'
                    WHEN c.completed_at IS NOT NULL THEN \'completed\' ELSE \'open\' END AS conversation_status
            FROM spot_price_requests r
            LEFT JOIN spot_price_request_conversation_completion c ON c.request_id=r.id
            WHERE r.id IN ('.$placeholders.')
            ORDER BY r.id');
        $statement->execute($requestIds);
        $statuses = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $statuses[(int)$row['id']] = (string)$row['conversation_status'];
        }
        return $statuses;
    }

    public function add(PDO $pdo, int $requestId, int $userId, string $message): void
    {
        $message = trim(str_replace(["\r\n", "\r"], "\n", $message));
        if ($message === '') {
            throw new InvalidArgumentException('Bitte eine Nachricht eingeben.');
        }
        if (!mb_check_encoding($message, 'UTF-8') || mb_strlen($message, 'UTF-8') > self::MAX_LENGTH) {
            throw new InvalidArgumentException('Die Nachricht darf höchstens '.self::MAX_LENGTH.' Zeichen enthalten.');
        }
        if ($requestId <= 0 || $userId <= 0) {
            throw new RuntimeException('Preisanfrage oder Benutzer nicht gefunden.');
        }
        // An append does not overwrite a simultaneously posted reply or request changes.
        $statement = $pdo->prepare('INSERT INTO spot_price_request_messages (request_id, user_id, author_name, message_text)
            SELECT r.id, u.id, u.name, :message FROM spot_price_requests r
            JOIN users u ON u.id=:user_id WHERE r.id=:request_id');
        $statement->execute([':request_id' => $requestId, ':user_id' => $userId, ':message' => $message]);
        if ($statement->rowCount() !== 1) {
            throw new RuntimeException('Preisanfrage oder Benutzer nicht gefunden.');
        }
    }
}
