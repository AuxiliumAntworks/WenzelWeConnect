<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class OfferCustomerContactService
{
    /**
     * Stellt die Mehrfachzuordnung von Kunden-Ansprechpartnern zu Angeboten bereit.
     * offers.customer_contact_id bleibt der Hauptkontakt für bestehende Verbraucher.
     */
    public static function ensureSchema(PDO $pdo): void {
        if(\App\Tenancy\OfferReadMode::enabled() || $pdo->inTransaction()){
            if(!\App\Core\DatabaseSchema::cachedTableExists($pdo,'offer_customer_contacts'))throw new \RuntimeException('Angebotsschema muss vor dem Mandantenbetrieb installiert werden.');
            return;
        }
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offers') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_contacts')) { return; }
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS offer_customer_contacts (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            offer_id INT UNSIGNED NOT NULL,
            customer_contact_id INT UNSIGNED NOT NULL,
            is_primary TINYINT(1) NOT NULL DEFAULT 0,
            receive_email TINYINT(1) NOT NULL DEFAULT 1,
            sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 100,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_offer_customer_contact (offer_id, customer_contact_id),
            KEY idx_offer_customer_contacts_offer (offer_id, is_primary, sort_order),
            KEY idx_offer_customer_contacts_contact (customer_contact_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec('INSERT IGNORE INTO offer_customer_contacts
            (offer_id, customer_contact_id, is_primary, receive_email, sort_order, created_at, updated_at)
            SELECT id, customer_contact_id, 1, 1, 10, NOW(), NOW()
            FROM offers
            WHERE customer_contact_id IS NOT NULL AND customer_contact_id > 0');
        } catch (Throwable $e) {
            error_log('Offer customer contacts schema ensure failed: '.$e->getMessage());
        }
    }

    public static function forOffer(PDO $pdo, int $offerId): array {
        if ($offerId <= 0) { return []; }
        if(!$pdo->inTransaction())self::ensureSchema($pdo);
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_customer_contacts')) { return []; }
        try {
            $stmt = $pdo->prepare('SELECT cc.*, occ.is_primary, occ.receive_email, occ.sort_order
            FROM offer_customer_contacts occ
            JOIN customer_contacts cc ON cc.id=occ.customer_contact_id
            JOIN offers o ON o.id=occ.offer_id AND o.customer_id=cc.customer_id
            WHERE occ.offer_id=:offer_id
            ORDER BY occ.is_primary DESC, occ.sort_order, cc.last_name, cc.first_name, cc.id');
            $stmt->execute([':offer_id'=>$offerId]);
            return $stmt->fetchAll() ?: [];
        } catch (Throwable $e) {
            error_log('Offer customer contacts load failed for offer '.$offerId.': '.$e->getMessage());
            return [];
        }
    }

    public static function save(PDO $pdo, int $offerId, int $customerId, int $primaryContactId, array $contactIds, array $emailContactIds = []): void {
        if ($offerId <= 0 || $customerId <= 0) { return; }
        // Validate the offer/customer pair before replacing any existing relations.
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offers')) { return; }
        $offerStmt = $pdo->prepare('SELECT id FROM offers WHERE id=:offer_id AND customer_id=:customer_id');
        $offerStmt->execute([':offer_id'=>$offerId, ':customer_id'=>$customerId]);
        if (!$offerStmt->fetchColumn()) { return; }
        if(!$pdo->inTransaction())self::ensureSchema($pdo);
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_customer_contacts')) { return; }

        $contactIds[] = $primaryContactId;
        $contactIds = array_values(array_unique(array_filter(array_map('intval', $contactIds), static fn(int $id): bool => $id > 0)));
        $emailContactIds = array_fill_keys(array_filter(array_map('intval', $emailContactIds), static fn(int $id): bool => $id > 0), true);
        if ($primaryContactId <= 0 && $contactIds) { $primaryContactId = (int)$contactIds[0]; }
        if ($contactIds) {
            $placeholders = implode(',', array_fill(0, count($contactIds), '?'));
            $validStmt = $pdo->prepare('SELECT id FROM customer_contacts WHERE customer_id=? AND id IN ('.$placeholders.')');
            $validStmt->execute(array_merge([$customerId], $contactIds));
            $validIds = array_map('intval', $validStmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
            $validMap = array_fill_keys($validIds, true);
            $contactIds = array_values(array_filter($contactIds, static fn(int $id): bool => isset($validMap[$id])));
            if (!isset($validMap[$primaryContactId])) { $primaryContactId = $contactIds ? (int)$contactIds[0] : 0; }
        }

        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) { $pdo->beginTransaction(); }
        try {
            $pdo->prepare('DELETE FROM offer_customer_contacts WHERE offer_id=:offer_id')->execute([':offer_id'=>$offerId]);
            if ($contactIds) {
                usort($contactIds, static fn(int $a, int $b): int => ($a === $primaryContactId ? -1 : ($b === $primaryContactId ? 1 : 0)));
                $insert = $pdo->prepare('INSERT INTO offer_customer_contacts
                (offer_id, customer_contact_id, is_primary, receive_email, sort_order, created_at, updated_at)
                VALUES (:offer_id,:contact_id,:is_primary,:receive_email,:sort_order,NOW(),NOW())');
                foreach ($contactIds as $index => $contactId) {
                    $insert->execute([
                        ':offer_id'=>$offerId,
                        ':contact_id'=>$contactId,
                        ':is_primary'=>$contactId === $primaryContactId ? 1 : 0,
                        ':receive_email'=>($contactId === $primaryContactId || isset($emailContactIds[$contactId])) ? 1 : 0,
                        ':sort_order'=>($index + 1) * 10,
                    ]);
                }
            }
            $pdo->prepare('UPDATE offers SET customer_contact_id=:contact_id WHERE id=:offer_id AND customer_id=:customer_id')->execute([
                ':contact_id'=>$primaryContactId > 0 ? $primaryContactId : null,
                ':offer_id'=>$offerId,
                ':customer_id'=>$customerId,
            ]);
            if ($ownsTransaction) { $pdo->commit(); }
        } catch (Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    }

    public static function ccEmails(PDO $pdo, int $offerId): string {
        $emails = [];
        foreach (self::forOffer($pdo, $offerId) as $contact) {
            if (!empty($contact['is_primary']) || empty($contact['receive_email'])) { continue; }
            $email = trim((string)($contact['email'] ?? ''));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) { $emails[] = $email; }
        }
        return implode(', ', array_values(array_unique($emails)));
    }
}
