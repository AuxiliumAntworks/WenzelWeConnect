<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use PDO;
use RuntimeException;

/** Hiding preserves offer blocks, documents, mail, leads and their references. */
final class OfferTrashService
{
    public static function hide(PDO $pdo, int $offerId, int $userId, string $reason = ''): void
    {
        $offer = self::offer($pdo, $offerId);
        if (!empty($offer['hidden_at'])) { return; }
        $reason = trim(mb_substr($reason, 0, 250));
        $userId = max(0, $userId);
        $upd = $pdo->prepare('UPDATE offers SET hidden_at=NOW(), hidden_by=:hidden_by, hidden_reason=:hidden_reason, updated_at=NOW() WHERE id=:id LIMIT 1');
        $upd->execute([
            ':hidden_by' => $userId > 0 ? $userId : null,
            ':hidden_reason' => $reason !== '' ? $reason : null,
            ':id' => $offerId,
        ]);
        Audit::log('offer.hidden', $userId ?: null, 'offer', (string)$offerId, [
            'offer_number' => (string)($offer['offer_number'] ?? ''),
            'customer_id' => (int)($offer['customer_id'] ?? 0),
            'reason' => $reason,
        ]);
    }

    public static function restore(PDO $pdo, int $offerId, int $userId): void
    {
        $offer = self::offer($pdo, $offerId);
        if (empty($offer['hidden_at'])) { return; }
        $userId = max(0, $userId);
        $upd = $pdo->prepare('UPDATE offers SET hidden_at=NULL, hidden_by=NULL, hidden_reason=NULL, restored_at=NOW(), restored_by=:restored_by, updated_at=NOW() WHERE id=:id LIMIT 1');
        $upd->execute([
            ':restored_by' => $userId > 0 ? $userId : null,
            ':id' => $offerId,
        ]);
        Audit::log('offer.restored', $userId ?: null, 'offer', (string)$offerId, [
            'offer_number' => (string)($offer['offer_number'] ?? ''),
            'customer_id' => (int)($offer['customer_id'] ?? 0),
        ]);
    }

    public static function count(PDO $pdo, string $query = '', string $status = ''): int
    {
        [$whereSql, $params] = self::filters($query, $status);
        $statement = $pdo->prepare('SELECT COUNT(*) FROM offers o JOIN customers c ON c.id=o.customer_id'.$whereSql);
        $statement->execute($params);
        return (int)($statement->fetchColumn() ?: 0);
    }

    public static function forPage(PDO $pdo, string $query, string $status, int $perPage, int $offset): array
    {
        [$whereSql, $params] = self::filters($query, $status);
        $statement = $pdo->prepare('SELECT o.*, c.name AS customer_name, c.main_customer_number, u.name AS hidden_by_name FROM offers o JOIN customers c ON c.id=o.customer_id LEFT JOIN users u ON u.id=o.hidden_by'.$whereSql.' ORDER BY o.hidden_at DESC, o.id DESC LIMIT '.max(1, $perPage).' OFFSET '.max(0, $offset));
        $statement->execute($params);
        return $statement->fetchAll() ?: [];
    }

    private static function offer(PDO $pdo, int $offerId): array
    {
        if ($offerId <= 0) { throw new RuntimeException('Keine gültige Angebots-ID übergeben.'); }
        if (!OfferVisibilitySchemaService::ready($pdo)) { throw new RuntimeException('Papierkorb-Spalten konnten nicht vorbereitet werden.'); }
        $statement = $pdo->prepare('SELECT id, offer_number, customer_id, hidden_at FROM offers WHERE id=:id LIMIT 1');
        $statement->execute([':id' => $offerId]);
        $offer = $statement->fetch();
        if (!$offer) { throw new RuntimeException('Angebot wurde nicht gefunden.'); }
        return $offer;
    }

    private static function filters(string $query, string $status): array
    {
        $where = ['o.hidden_at IS NOT NULL'];
        $params = [];
        if ($query !== '') {
            $where[] = '(o.offer_number LIKE :q_offer OR o.title LIKE :q_title OR o.project_name LIKE :q_project OR c.name LIKE :q_customer OR c.main_customer_number LIKE :q_number)';
            foreach ([':q_offer', ':q_title', ':q_project', ':q_customer', ':q_number'] as $key) {
                $params[$key] = '%'.$query.'%';
            }
        }
        if ($status !== '') {
            $where[] = 'o.status=:status';
            $params[':status'] = $status;
        }
        return [' WHERE '.implode(' AND ', $where), $params];
    }
}
