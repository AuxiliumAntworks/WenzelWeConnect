<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use RuntimeException;

/**
 * Info-Feld „Abweichungen aus Translogica“ eines Ansprechpartners (Nutzerentscheidungen 20.11.2026, alle Mandanten).
 * - Der Import speichert Abweichungen je Ansprechpartner, Mandant und Feld (TranslogicaImportWriter::recordDifferences).
 * - „Übernehmen“ setzt den TL-Wert im Ansprechpartner, „Ablehnen“ behält den WeConnect-Wert. Eine abgelehnte Abweichung
 *   kommt erst wieder, wenn sich der TL-Wert ändert.
 * - Berechtigt ist, wer den Ansprechpartner bearbeiten darf (Route customers.edit + Kundenaktion im Mandanten).
 * - Sichtbar sind die Abweichungen des aktuellen Mandanten, auf dem Bestandsweg die des Grundmandanten; aktive globale
 *   Sysadmins sehen alle Mandanten.
 * - Angezeigt wird eine offene Abweichung nur, solange der WeConnect-Wert noch vom TL-Wert abweicht.
 */
final class TranslogicaContactDifferences
{
    public const TABLE = 'customer_contact_tl_differences';
    public const FIELDS = ['salutation', 'title', 'first_name', 'last_name', 'department', 'language_code', 'customer_address_id', 'email', 'phone', 'mobile', 'phone_private'];
    private const PHONES = ['phone', 'mobile', 'phone_private'];

    public function __construct(private readonly PDO $pdo) {}

    public function available(): bool
    {
        return DatabaseSchema::tableExists($this->pdo, self::TABLE);
    }

    /**
     * Sichtbare Mandanten für den Benutzer: null = alle (aktiver globaler Sysadmin), sonst Liste.
     *
     * @return list<int>|null
     */
    public function visibleTenants(int $actor): ?array
    {
        if (\App\Auth\SysadminAccess::allows($this->pdo, $actor)) return null;
        $context = \App\Tenancy\TenantCustomerRelation::context($this->pdo);
        if ($context !== null) return [(int)$context['tenant']];
        return [(new \App\Tenancy\TenantCustomerPaymentTerms($this->pdo))->legacyTenant()];
    }

    /**
     * Offene, noch bestehende Abweichungen eines Ansprechpartners.
     *
     * @param array<string,mixed> $contact aktueller Datensatz
     * @param list<int>|null $tenants
     * @return list<array<string,mixed>>
     */
    public function open(array $contact, ?array $tenants): array
    {
        $contactId = (int)($contact['id'] ?? 0);
        if ($contactId <= 0 || !$this->available() || $tenants === []) return [];
        [$where, $params] = $this->tenantFilter($tenants);
        $s = $this->pdo->prepare('SELECT d.*, t.name AS tenant_name FROM '.self::TABLE.' d LEFT JOIN app_tenants t ON t.id=d.tenant_id'
            ." WHERE d.contact_id=? AND d.status='open'".$where.' ORDER BY d.tenant_id, d.id');
        $s->execute([$contactId, ...$params]);
        $order = array_flip(self::FIELDS);
        $rows = array_values(array_filter($s->fetchAll(PDO::FETCH_ASSOC), fn(array $row): bool => $this->stillDifferent($row, $contact)));
        usort($rows, static fn(array $a, array $b): int => [(int)$a['tenant_id'], $order[$a['field']] ?? 99] <=> [(int)$b['tenant_id'], $order[$b['field']] ?? 99]);
        return $rows;
    }

    /**
     * Anzahl offener, noch bestehender Abweichungen je Ansprechpartner eines Unternehmens (für das Badge).
     *
     * @param list<array<string,mixed>> $contacts aktuelle Datensätze des Unternehmens
     * @param list<int>|null $tenants
     * @return array<int,int>
     */
    public function openCounts(int $customerId, array $contacts, ?array $tenants): array
    {
        if ($customerId <= 0 || $contacts === [] || !$this->available() || $tenants === []) return [];
        [$where, $params] = $this->tenantFilter($tenants);
        $s = $this->pdo->prepare('SELECT d.contact_id, d.field, d.tl_value FROM '.self::TABLE." d WHERE d.customer_id=? AND d.status='open'".$where);
        $s->execute([$customerId, ...$params]);
        $byId = [];
        foreach ($contacts as $contact) $byId[(int)($contact['id'] ?? 0)] = $contact;
        $counts = [];
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $contact = $byId[(int)$row['contact_id']] ?? null;
            if ($contact !== null && $this->stillDifferent($row, $contact)) $counts[(int)$row['contact_id']] = ($counts[(int)$row['contact_id']] ?? 0) + 1;
        }
        return $counts;
    }

    /**
     * Übernehmen (accept) oder Ablehnen (reject) einer offenen Abweichung, in einer Transaktion mit Zeilensperre.
     *
     * @param list<int>|null $tenants
     * @return array{field:string,changed:bool}
     */
    public function decide(int $differenceId, int $contactId, int $customerId, string $decision, int $actor, ?array $tenants): array
    {
        if (!in_array($decision, ['accept', 'reject'], true)) throw new RuntimeException('Unbekannte Aktion.');
        if (!$this->available()) throw new RuntimeException('Die Abweichungen aus Translogica sind noch nicht eingerichtet.');
        $own = !$this->pdo->inTransaction();
        if ($own) $this->pdo->beginTransaction();
        try {
            // Sysadmin-Sicht (alle Mandanten) innerhalb der Transaktion erneut prüfen.
            if ($tenants === null && !\App\Auth\SysadminAccess::allows($this->pdo, $actor, true)) throw new RuntimeException('Keine Berechtigung für diese Abweichung.', 403);
            $s = $this->pdo->prepare('SELECT * FROM '.self::TABLE.' WHERE id=? FOR UPDATE');
            $s->execute([$differenceId]);
            $row = $s->fetch(PDO::FETCH_ASSOC);
            if (!$row || (int)$row['contact_id'] !== $contactId || (int)$row['customer_id'] !== $customerId
                || ($tenants !== null && !in_array((int)$row['tenant_id'], $tenants, true))) {
                throw new RuntimeException('Die Abweichung wurde nicht gefunden.', 404);
            }
            if ($row['status'] !== 'open') throw new RuntimeException('Die Abweichung wurde inzwischen bereits bearbeitet.', 409);
            $c = $this->pdo->prepare('SELECT * FROM customer_contacts WHERE id=? AND customer_id=? FOR UPDATE');
            $c->execute([$contactId, $customerId]);
            $contact = $c->fetch(PDO::FETCH_ASSOC);
            if (!$contact) throw new RuntimeException('Ansprechpartner nicht gefunden.', 404);
            $field = (string)$row['field'];
            $changed = false;
            if ($decision === 'accept' && $this->stillDifferent($row, $contact)) {
                $value = $this->valueToWrite($field, (string)$row['tl_value'], $customerId);
                $cols = DatabaseSchema::columns($this->pdo, 'customer_contacts');
                if (!in_array($field, self::FIELDS, true) || !isset($cols[$field])) throw new RuntimeException('Dieses Feld kann nicht übernommen werden.');
                $before = CustomerMasterAudit::snapshot($this->pdo, 'contact', $contactId);
                $sql = 'UPDATE customer_contacts SET `'.$field.'`=?'.(isset($cols['updated_by']) ? ', updated_by=?' : '').(isset($cols['updated_at']) ? ', updated_at=NOW()' : '').' WHERE id=? AND customer_id=?';
                $params = [$value];
                if (isset($cols['updated_by'])) $params[] = $actor ?: null;
                $this->pdo->prepare($sql)->execute([...$params, $contactId, $customerId]);
                CustomerMasterAudit::updated($this->pdo, 'contact', $contactId, $customerId, $actor, $before);
                $changed = true;
            }
            $this->pdo->prepare('UPDATE '.self::TABLE.' SET status=?, decided_by=?, decided_at=NOW(), updated_at=NOW() WHERE id=?')
                ->execute([$decision === 'accept' ? 'accepted' : 'rejected', $actor ?: null, $differenceId]);
            \App\Core\Audit::log($decision === 'accept' ? 'customer_contact.translogica_difference_accepted' : 'customer_contact.translogica_difference_rejected',
                $actor, 'customer_contact', (string)$contactId, ['difference_id' => $differenceId, 'tenant_id' => (int)$row['tenant_id'], 'field' => $field,
                    'wc_value' => (string)($contact[$field] ?? ''), 'tl_value' => (string)$row['tl_value']]);
            if ($own) $this->pdo->commit();
            return ['field' => $field, 'changed' => $changed];
        } catch (\Throwable $e) {
            if ($own && $this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    /** Anzeigewert eines Felds (Sprache, Anrede, Niederlassung lesbar). @param array<int,string> $branchLabels */
    public static function display(string $field, string $value, array $branchLabels = []): string
    {
        if ($value === '') return '—';
        if ($field === 'customer_address_id') return (int)$value > 0 ? ($branchLabels[(int)$value] ?? 'Niederlassung '.(int)$value) : 'Hauptadresse';
        return TranslogicaContactFill::display($field, $value);
    }

    /** @param array<string,mixed> $row @param array<string,mixed> $contact */
    private function stillDifferent(array $row, array $contact): bool
    {
        $field = (string)$row['field'];
        $now = trim((string)($contact[$field] ?? ''));
        $tl = trim((string)$row['tl_value']);
        if ($field === 'customer_address_id') return (int)$now !== (int)$tl;
        if (in_array($field, self::PHONES, true)) return ContactPhoneNumber::key($now) !== ContactPhoneNumber::key($tl);
        return mb_strtolower((string)preg_replace('/\s+/u', ' ', $now), 'UTF-8') !== mb_strtolower((string)preg_replace('/\s+/u', ' ', $tl), 'UTF-8');
    }

    private function valueToWrite(string $field, string $value, int $customerId): mixed
    {
        if ($field === 'customer_address_id') {
            $s = $this->pdo->prepare('SELECT id FROM customer_addresses WHERE id=? AND customer_id=?');
            $s->execute([(int)$value, $customerId]);
            if (!$s->fetchColumn()) throw new RuntimeException('Die Niederlassung aus Translogica gibt es in diesem Unternehmen nicht mehr.');
            return (int)$value;
        }
        if ($field === 'salutation' && !in_array($value, ['frau', 'herr', 'divers', 'firma'], true)) throw new RuntimeException('Die Anrede aus Translogica ist ungültig.');
        if ($field === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Die E-Mail-Adresse aus Translogica ist ungültig.');
        return $value;
    }

    /** @param list<int>|null $tenants @return array{0:string,1:list<int>} */
    private function tenantFilter(?array $tenants): array
    {
        if ($tenants === null) return ['', []];
        return [' AND d.tenant_id IN ('.implode(',', array_fill(0, count($tenants), '?')).')', array_values(array_map('intval', $tenants))];
    }
}
