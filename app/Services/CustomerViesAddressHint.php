<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/**
 * Hinweis „Hauptadresse weicht von VIES ab“ mit „VIES-Adresse übernehmen“ (Konzept _docs/adresspool-konzept.md,
 * Entscheidungen 1 und 9, Paket 4b; Darstellung freigegeben mit dem Entwurf Paket 3).
 *
 * Grundlage ist die letzte erfolgreiche VIES-Prüfung der eingetragenen UID (gültig, Adresse zerlegbar). Abweichung wie im
 * Pool-Abgleich: Straße per Schreibvergleich, gleicher Ort, gleiches Land. Übernommen wird nur auf Klick; Schreibweise nach
 * der Regel vom 19.11.2026 (nur Groß-/Kleinschreibung anders → WeConnect-Wert bleibt).
 */
final class CustomerViesAddressHint
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return array{check_id:int,uid:string,checked_at:string,target:array{street:string,zip:string,city:string,country_code:string}}|null */
    public function hint(array $customer): ?array
    {
        $uid = TranslogicaSyncComparison::uid((string)($customer['uid_number'] ?? ''));
        if ($uid === '' || !TranslogicaViesMatch::addressExpected($uid) || !DatabaseSchema::tableExists($this->pdo, 'customer_vat_checks')) return null;
        $s = $this->pdo->prepare('SELECT id, is_valid, vies_address, checked_at FROM customer_vat_checks WHERE check_ok = 1 AND uid_checked = ? ORDER BY id DESC LIMIT 1');
        $s->execute([$uid]);
        $check = $s->fetch(PDO::FETCH_ASSOC);
        return $check ? self::compare($customer, $check) : null;
    }

    /**
     * Vergleich mit einer VIES-Prüfung (auch für die tägliche Vorberechnung des Listenfilters).
     *
     * @param array<string,mixed> $check Zeile aus customer_vat_checks (id, is_valid, vies_address, checked_at)
     * @return array{check_id:int,uid:string,checked_at:string,target:array{street:string,zip:string,city:string,country_code:string}}|null
     */
    public static function compare(array $customer, array $check): ?array
    {
        $uid = TranslogicaSyncComparison::uid((string)($customer['uid_number'] ?? ''));
        if ($uid === '' || !TranslogicaViesMatch::addressExpected($uid)) return null;
        if ((int)$check['is_valid'] !== 1 || trim((string)$check['vies_address']) === '') return null;
        $parsed = TranslogicaViesMatch::parse((string)$check['vies_address'], $uid);
        if (!$parsed['ok']) return null;
        $current = ['street' => (string)($customer['street'] ?? ''), 'zip' => (string)($customer['zip'] ?? ''), 'city' => (string)($customer['city'] ?? ''), 'country_code' => (string)($customer['country_code'] ?? '')];
        if (CustomerSourceLinks::sameAddress($parsed['fields'], $current)) return null;
        return ['check_id' => (int)$check['id'], 'uid' => (string)($customer['uid_number'] ?? $uid), 'checked_at' => (string)$check['checked_at'],
            'target' => TranslogicaViesMatch::target($current, $parsed['fields'])];
    }

    /**
     * Übernimmt die VIES-Adresse als Hauptadresse. Prüft innerhalb der Transaktion, dass die angezeigte VIES-Prüfung noch die
     * aktuelle ist und weiterhin abweicht (sonst keine Änderung). Recht „Kunden bearbeiten“ prüft die Route.
     */
    public function adopt(int $customerId, int $checkId, int $actor): bool
    {
        if ($customerId <= 0 || $checkId <= 0 || $actor <= 0) return false;
        $this->pdo->beginTransaction();
        try {
            $s = $this->pdo->prepare('SELECT * FROM customers WHERE id = ? FOR UPDATE');
            $s->execute([$customerId]);
            $customer = $s->fetch(PDO::FETCH_ASSOC);
            $hint = $customer ? $this->hint($customer) : null;
            if ($hint === null || $hint['check_id'] !== $checkId) {
                $this->pdo->rollBack();
                return false;
            }
            $before = CustomerMasterAudit::snapshot($this->pdo, 'customer', $customerId);
            $target = $hint['target'];
            $country = strtoupper($target['country_code']) ?: (string)$customer['country_code'];
            // Bundesland gehört zum Land: bei Landwechsel leeren (Formular wählt es neu).
            $region = DatabaseSchema::hasColumn($this->pdo, 'customers', 'region_id') && strtoupper((string)$customer['country_code']) !== $country ? ', region_id = NULL' : '';
            $this->pdo->prepare('UPDATE customers SET street = ?, zip = ?, city = ?, country_code = ?'.$region.', updated_by = ?, updated_at = NOW() WHERE id = ?')
                ->execute([$target['street'], $target['zip'], $target['city'], $country, $actor, $customerId]);
            CustomerMasterAudit::updated($this->pdo, 'customer', $customerId, $customerId, $actor, $before);
            // Listenkennzeichen sofort nachziehen (sonst erst beim nächsten Tageslauf).
            if (DatabaseSchema::tableExists($this->pdo, 'customer_source_flags')) $this->pdo->prepare("DELETE FROM customer_source_flags WHERE customer_id = ? AND kind = 'vies'")->execute([$customerId]);
            \App\Tenancy\TenantLegacyCustomerMirror::sync($this->pdo, [$customerId]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
        \App\Core\Audit::log('customer.vies_address_adopted', $actor, 'customer', (string)$customerId, ['check_id' => $checkId,
            'before' => ['street' => $customer['street'], 'zip' => $customer['zip'], 'city' => $customer['city'], 'country_code' => $customer['country_code']], 'after' => $target]);
        return true;
    }
}
