<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use PDO;
use Throwable;
use InvalidArgumentException;
use RuntimeException;

final class OfferNoteService
{
    public static function ensureSchema(\PDO $pdo): void
    {
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS offer_notes (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                offer_id BIGINT UNSIGNED NOT NULL,
                user_id INT UNSIGNED NULL,
                note_text LONGTEXT NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                INDEX idx_offer_notes_offer (offer_id),
                INDEX idx_offer_notes_user (user_id),
                INDEX idx_offer_notes_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } catch (Throwable $e) {
            error_log('Offer notes schema ensure failed: '.$e->getMessage());
        }
    }

    public static function create(\PDO $pdo, int $offerId, string $noteText, int $userId): int
    {
        self::ensureSchema($pdo);
        $offerId = max(0, $offerId);
        $noteText = OfferCommentService::normalizeForStorage($noteText);
        if ($offerId < 1) { throw new InvalidArgumentException('Angebot fehlt.'); }
        if ($noteText === '') { throw new InvalidArgumentException('Notiz fehlt.'); }

        $offerStmt = $pdo->prepare('SELECT id FROM offers WHERE id=:id LIMIT 1');
        $offerStmt->execute([':id' => $offerId]);
        if (!$offerStmt->fetchColumn()) { throw new RuntimeException('Angebot wurde nicht gefunden.'); }

        $userId = max(0, $userId);
        $insert = $pdo->prepare('INSERT INTO offer_notes (offer_id,user_id,note_text,created_at,updated_at) VALUES (:offer_id,:user_id,:note_text,NOW(),NOW())');
        $insert->execute([
            ':offer_id' => $offerId,
            ':user_id' => $userId > 0 ? $userId : null,
            ':note_text' => $noteText,
        ]);
        $noteId = (int)$pdo->lastInsertId();
        Audit::log('offer.note.created', $userId, 'offer', (string)$offerId, ['note_id' => $noteId, 'note_length' => mb_strlen($noteText)]);
        return $noteId;
    }

    public static function forOffer(\PDO $pdo, int $offerId, int $limit = 12): array
    {
        self::ensureSchema($pdo);
        $limit = max(1, min(50, $limit));
        try {
            $stmt = $pdo->prepare('SELECT n.*, u.name AS user_name FROM offer_notes n LEFT JOIN users u ON u.id=n.user_id WHERE n.offer_id=:offer_id ORDER BY n.created_at DESC, n.id DESC LIMIT '.$limit);
            $stmt->execute([':offer_id' => $offerId]);
            return $stmt->fetchAll() ?: [];
        } catch (Throwable $e) {
            error_log('Offer notes could not be loaded: '.$e->getMessage());
            return [];
        }
    }
}
