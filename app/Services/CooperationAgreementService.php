<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use RuntimeException;
use App\Core\Audit;
use App\Core\DatabaseSchema;

final class CooperationAgreementService
{
    public static function offer(PDO $pdo, int $offerId): ?array {
        if ($offerId <= 0) { return null; }
        $stmt = $pdo->prepare('SELECT o.*, c.name AS customer_name, c.name_addition AS customer_name_addition, c.main_customer_number, c.street, c.street_addition, c.zip, c.city, c.country_code, c.email, c.phone, c.customer_logo_path,
            cc.salutation AS contact_salutation, cc.first_name AS contact_first_name, cc.last_name AS contact_last_name, cc.title AS contact_title, cc.position AS contact_position, cc.department AS contact_department, cc.email AS contact_email, cc.phone AS contact_phone, cc.mobile AS contact_mobile
            FROM offers o
            JOIN customers c ON c.id=o.customer_id
            LEFT JOIN customer_contacts cc ON cc.id=o.customer_contact_id
            WHERE o.id=:id
            LIMIT 1');
        $stmt->execute([':id' => $offerId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function isAccepted(array $offer): bool {
        $statusKey = \App\Services\OfferStatusService::key((string)($offer['status'] ?? ''));
        return $statusKey === 'accepted' || (string)($offer['customer_response_status'] ?? '') === 'accepted';
    }

    public static function customerContacts(PDO $pdo, int $customerId): array {
        if ($customerId <= 0 || !DatabaseSchema::tableExists($pdo, 'customer_contacts')) { return []; }
        $statusSql = DatabaseSchema::hasColumn($pdo, 'customer_contacts', 'status') ? ' AND COALESCE(status,"active") IN ("active","invited","")' : '';
        // Funktionspostfächer nicht in der Kooperationsvereinbarung (Nutzerauftrag 19.11.2026).
        $statusSql .= \App\Services\CustomerContactFunctionMailbox::selectionFilterSql($pdo, '');
        $order = (DatabaseSchema::hasColumn($pdo, 'customer_contacts', 'is_primary') ? 'is_primary DESC, ' : '')
            . (DatabaseSchema::hasColumn($pdo, 'customer_contacts', 'is_offer_contact') ? 'is_offer_contact DESC, ' : '')
            . 'last_name, first_name, id';
        $stmt = $pdo->prepare('SELECT id, title, first_name, last_name, position, department, email FROM customer_contacts WHERE customer_id=:customer_id'.$statusSql.' ORDER BY '.$order);
        $stmt->execute([':customer_id' => $customerId]);
        return $stmt->fetchAll() ?: [];
    }

    public static function wenzelContacts(PDO $pdo,?int $tenant=null): array {
        if (!DatabaseSchema::tableExists($pdo, 'wenzel_contacts')) { return []; }
        $order = DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'sort_order') ? 'sort_order, name' : 'name';
        $stmt = $pdo->query('SELECT id, name, role_title, email FROM wenzel_contacts wc WHERE is_active=1'.\App\Tenancy\TenantContactScope::optionPredicate($pdo,$tenant).' ORDER BY '.$order);
        return $stmt ? ($stmt->fetchAll() ?: []) : [];
    }

    public static function selectedName(array $rows, int $id): string {
        if ($id <= 0) { return ''; }
        foreach ($rows as $row) {
            if ((int)($row['id'] ?? 0) === $id) {
                return \App\Services\OfferContactLabelService::displayName($row);
            }
        }
        return '';
    }

    public static function forOffer(PDO $pdo, int $offerId): array
    {
        try {
            $stmt = $pdo->prepare('SELECT id, agreement_number, created_at FROM cooperation_agreements WHERE offer_id=:offer_id ORDER BY created_at DESC, id DESC');
            $stmt->execute([':offer_id'=>$offerId]);
            return $stmt->fetchAll() ?: [];
        } catch (Throwable) { return []; }
    }

    public static function latestForOffer(PDO $pdo, int $offerId): array
    {
        try {
            CooperationSchemaService::ensure($pdo);
            return self::forOffer($pdo, $offerId)[0] ?? [];
        } catch (Throwable) { return []; }
    }

    public static function find(PDO $pdo, int $id, string $number = ''): array
    {
        $stmt = $pdo->prepare($number !== ''
            ? 'SELECT * FROM cooperation_agreements WHERE agreement_number=:number LIMIT 1'
            : 'SELECT * FROM cooperation_agreements WHERE id=:id LIMIT 1');
        $stmt->execute($number !== '' ? [':number'=>$number] : [':id'=>$id]);
        $row = $stmt->fetch();
        if (!$row) { throw new RuntimeException('Kooperationsvereinbarung nicht gefunden.'); }
        return $row;
    }

    private static function existingNumber(PDO $pdo, int $offerId): string
    {
        $stmt = $pdo->prepare('SELECT agreement_number FROM cooperation_agreements WHERE offer_id=:offer_id LIMIT 1');
        $stmt->execute([':offer_id'=>$offerId]);
        return (string)($stmt->fetchColumn() ?: '');
    }

    /** Existing rows win, including a concurrent insert protected by uq_cooperation_offer. */
    public static function create(PDO $pdo, array $offer, array $draft, ?int $actorId): string
    {
        $offerId = (int)$offer['id'];
        $existing = self::existingNumber($pdo, $offerId);
        if ($existing !== '') {
            Audit::log('offer.cooperation.duplicate_blocked', $actorId, 'offer', (string)$offerId, ['agreement_number'=>$existing]);
            return $existing;
        }
        $number = CooperationNumberService::reserve($pdo);
        $stmt = $pdo->prepare('INSERT INTO cooperation_agreements (agreement_number, offer_id, original_offer_number, intro_text, customer_contact_id, customer_signatory_name, wenzel_contact_id, wenzel_signatory_name, created_by, updated_by, created_at, updated_at) VALUES (:agreement_number,:offer_id,:original_offer_number,:intro_text,:customer_contact_id,:customer_signatory_name,:wenzel_contact_id,:wenzel_signatory_name,:created_by,:updated_by,NOW(),NOW())');
        try {
            $stmt->execute([
                ':agreement_number'=>$number, ':offer_id'=>$offerId,
                ':original_offer_number'=>(string)($offer['offer_number'] ?? ''),
                ':intro_text'=>$draft['introText'],
                ':customer_contact_id'=>$draft['customerContactId'] > 0 ? $draft['customerContactId'] : null,
                ':customer_signatory_name'=>$draft['customerName'],
                ':wenzel_contact_id'=>$draft['wenzelContactId'] > 0 ? $draft['wenzelContactId'] : null,
                ':wenzel_signatory_name'=>$draft['wenzelName'],
                ':created_by'=>$actorId, ':updated_by'=>$actorId,
            ]);
        } catch (Throwable $e) {
            $existing = self::existingNumber($pdo, $offerId);
            if ($existing !== '') {
                Audit::log('offer.cooperation.duplicate_blocked', $actorId, 'offer', (string)$offerId, ['agreement_number'=>$existing]);
                return $existing;
            }
            throw $e;
        }
        // Audit inserts can change lastInsertId(); resolve through the unique business key.
        $resolve = $pdo->prepare('SELECT id FROM cooperation_agreements WHERE agreement_number=:agreement_number LIMIT 1');
        $resolve->execute([':agreement_number'=>$number]);
        $id = (int)($resolve->fetchColumn() ?: 0);
        if ($id <= 0) { throw new RuntimeException('Die Kooperationsvereinbarung wurde gespeichert, konnte aber nicht eindeutig ermittelt werden.'); }
        Audit::log('offer.cooperation.created', $actorId, 'offer', (string)$offerId, ['agreement_id'=>$id,'agreement_number'=>$number]);
        return $number;
    }

    public static function delete(PDO $pdo, int $id, string $number, ?int $actorId): array
    {
        if ($id > 0) {
            $stmt = $pdo->prepare('SELECT ca.*,o.offer_number FROM cooperation_agreements ca JOIN offers o ON o.id=ca.offer_id WHERE ca.id=:id LIMIT 1');
            $stmt->execute([':id'=>$id]);
        } elseif ($number !== '') {
            $stmt = $pdo->prepare('SELECT ca.*,o.offer_number FROM cooperation_agreements ca JOIN offers o ON o.id=ca.offer_id WHERE ca.agreement_number=:number LIMIT 1');
            $stmt->execute([':number'=>$number]);
        } else { throw new RuntimeException('Keine Kooperationsvereinbarung übergeben.'); }
        $agreement = $stmt->fetch();
        if (!$agreement) { throw new RuntimeException('Kooperationsvereinbarung nicht gefunden.'); }
        $delete = $pdo->prepare('DELETE FROM cooperation_agreements WHERE id=:id LIMIT 1');
        $delete->execute([':id'=>(int)$agreement['id']]);
        if ((int)$delete->rowCount() !== 1) { throw new RuntimeException('Kooperationsvereinbarung konnte nicht gelöscht werden.'); }
        Audit::log('offer.cooperation.deleted', $actorId, 'offer', (string)$agreement['offer_id'], ['agreement_id'=>(int)$agreement['id'],'agreement_number'=>(string)$agreement['agreement_number'],'offer_number'=>(string)($agreement['offer_number'] ?? '')]);
        return $agreement;
    }

    private static function listQuery(string $query): array
    {
        $where = ''; $params = [];
        if ($query !== '') {
            $where = ' WHERE (ca.agreement_number LIKE :q_agreement OR ca.original_offer_number LIKE :q_offer OR o.offer_number LIKE :q_offer_current OR o.title LIKE :q_title OR c.name LIKE :q_customer OR c.main_customer_number LIKE :q_customer_number)';
            foreach ([':q_agreement', ':q_offer', ':q_offer_current', ':q_title', ':q_customer', ':q_customer_number'] as $key) { $params[$key] = '%'.$query.'%'; }
        }
        return [' FROM cooperation_agreements ca JOIN offers o ON o.id=ca.offer_id JOIN customers c ON c.id=o.customer_id LEFT JOIN users u ON u.id=ca.created_by'.$where, $params];
    }

    public static function count(PDO $pdo, string $query): int
    {
        [$sql, $params] = self::listQuery($query);
        $stmt = $pdo->prepare('SELECT COUNT(*)'.$sql); $stmt->execute($params);
        return (int)($stmt->fetchColumn() ?: 0);
    }

    public static function forPage(PDO $pdo, string $query, int $perPage, int $offset): array
    {
        [$sql, $params] = self::listQuery($query);
        $stmt = $pdo->prepare('SELECT ca.*, o.offer_number, o.title AS offer_title, o.status AS offer_status, c.name AS customer_name, c.main_customer_number, u.name AS created_by_name'.$sql.' ORDER BY ca.created_at DESC, ca.id DESC LIMIT '.max(1,$perPage).' OFFSET '.max(0,$offset));
        $stmt->execute($params);
        return $stmt->fetchAll() ?: [];
    }
}
