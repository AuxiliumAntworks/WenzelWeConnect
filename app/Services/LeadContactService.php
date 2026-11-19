<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\DatabaseSchema;
use DomainException;
use PDO;

/**
 * Weitere Ansprechpartner eines Leads (Nutzerauftrag 16.11.2026).
 * Der Hauptansprechpartner bleibt leads.customer_contact_id; lead_contacts enthält nur die
 * zusätzlichen Kontakte in gewählter Reihenfolge. Ohne Migration 505 bleibt alles wie bisher.
 */
final class LeadContactService
{
    public const FIELD = 'additional_contact_ids';
    /** Nur Formulare mit diesem Merker verwalten weitere Ansprechpartner; ältere offene Formulare lassen sie unverändert. */
    public const MARKER = 'additional_contacts_present';
    public const MAX = 20;

    public static function enabled(PDO $pdo): bool
    {
        return DatabaseSchema::cachedTableExists($pdo, 'lead_contacts');
    }

    public static function posted(array $post): bool
    {
        return (string)($post[self::MARKER] ?? '') === '1';
    }

    /** @return list<int> */
    public static function postedIds(array $post): array
    {
        $raw = $post[self::FIELD] ?? [];
        if (!is_array($raw)) return [];
        $ids = [];
        foreach ($raw as $value) {
            if (!is_scalar($value)) continue;
            $id = (int)$value;
            if ($id > 0 && !in_array($id, $ids, true)) $ids[] = $id;
        }
        if (count($ids) > self::MAX) throw new DomainException('Es können höchstens '.self::MAX.' weitere Ansprechpartner zugeordnet werden.');
        return $ids;
    }

    /**
     * Erster gewählter Kontakt ist Hauptansprechpartner. Fehlt er, rückt der erste weitere nach.
     * @return array{0:int,1:list<int>}
     */
    public static function normalize(int $primary, array $additional): array
    {
        $ids = [];
        foreach ([$primary, ...$additional] as $id) {
            $id = (int)$id;
            if ($id > 0 && !in_array($id, $ids, true)) $ids[] = $id;
        }
        return [$ids[0] ?? 0, array_slice($ids, 1)];
    }

    /** Alle Kontakte müssen zum Unternehmen des Leads gehören. */
    public static function validate(PDO $pdo, int $customerId, array $ids): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
        if (!$ids) return;
        if ($customerId < 1) throw new DomainException('Ansprechpartner benötigen ein Unternehmen.');
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM customer_contacts WHERE customer_id=? AND id IN ('.implode(',', array_fill(0, count($ids), '?')).')');
        $stmt->execute([$customerId, ...$ids]);
        if ((int)$stmt->fetchColumn() !== count($ids)) throw new DomainException('Ein ausgewählter Ansprechpartner gehört nicht zum Unternehmen.');
    }

    /** @return list<int> */
    public static function additionalIds(PDO $pdo, int $leadId): array
    {
        if ($leadId < 1 || !self::enabled($pdo)) return [];
        $stmt = $pdo->prepare('SELECT customer_contact_id FROM lead_contacts WHERE lead_id=? ORDER BY sort_order,id');
        $stmt->execute([$leadId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Ersetzt die weiteren Ansprechpartner. Aufrufer validiert vorher und hält die Transaktion.
     * Schreibt nur bei tatsächlicher Änderung; protokolliert vorher/nachher.
     */
    public static function replace(PDO $pdo, int $leadId, int $primary, array $additional, ?int $actorId): void
    {
        if ($leadId < 1 || !self::enabled($pdo)) return;
        $additional = array_values(array_filter(array_unique(array_map('intval', $additional)), static fn(int $id): bool => $id > 0 && $id !== $primary));
        $before = self::additionalIds($pdo, $leadId);
        if ($before === $additional) return;
        $pdo->prepare('DELETE FROM lead_contacts WHERE lead_id=?')->execute([$leadId]);
        if ($additional) {
            $insert = $pdo->prepare('INSERT INTO lead_contacts (lead_id,customer_contact_id,sort_order,created_by,created_at) VALUES (?,?,?,?,NOW())');
            foreach ($additional as $position => $contactId) $insert->execute([$leadId, $contactId, $position + 1, $actorId ?: null]);
        }
        Audit::log('lead.contacts.updated', $actorId ?: null, 'lead', (string)$leadId, ['before'=>$before, 'after'=>$additional]);
    }

    /** Folgelead übernimmt alle weiteren Ansprechpartner des Ausgangsleads (Nutzerentscheidung 16.11.2026). */
    public static function copy(PDO $pdo, int $fromLeadId, int $toLeadId, ?int $actorId): void
    {
        if ($fromLeadId < 1 || $toLeadId < 1 || !self::enabled($pdo)) return;
        $stmt = $pdo->prepare('SELECT customer_id,customer_contact_id FROM leads WHERE id=?');
        $stmt->execute([$toLeadId]);
        $target = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$target) return;
        $ids = self::additionalIds($pdo, $fromLeadId);
        if (!$ids) return;
        // Nur Kontakte des Zielunternehmens übernehmen; Hauptansprechpartner nicht doppelt führen.
        $valid = $pdo->prepare('SELECT id FROM customer_contacts WHERE customer_id=? AND id IN ('.implode(',', array_fill(0, count($ids), '?')).')');
        $valid->execute([(int)$target['customer_id'], ...$ids]);
        $allowed = array_map('intval', $valid->fetchAll(PDO::FETCH_COLUMN));
        $ids = array_values(array_filter($ids, static fn(int $id): bool => in_array($id, $allowed, true)));
        self::replace($pdo, $toLeadId, (int)($target['customer_contact_id'] ?? 0), $ids, $actorId);
    }

    /** Weitere Ansprechpartner mit Kontaktdaten für die Detailansicht. */
    public static function additionalContacts(PDO $pdo, int $leadId, int $customerId): array
    {
        if ($leadId < 1 || $customerId < 1 || !self::enabled($pdo)) return [];
        $stmt = $pdo->prepare('SELECT cc.id,cc.title,cc.first_name,cc.last_name,cc.position,cc.department,cc.email,cc.phone,cc.mobile
            FROM lead_contacts lc JOIN customer_contacts cc ON cc.id=lc.customer_contact_id AND cc.customer_id=?
            WHERE lc.lead_id=? ORDER BY lc.sort_order,lc.id');
        $stmt->execute([$customerId, $leadId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Namen der weiteren Ansprechpartner je Lead mit einer Abfrage (Listenseite).
     * @param list<int> $leadIds
     * @return array<int,list<string>>
     */
    public static function namesForLeads(PDO $pdo, array $leadIds): array
    {
        $leadIds = array_values(array_unique(array_filter(array_map('intval', $leadIds), static fn(int $id): bool => $id > 0)));
        if (!$leadIds || !self::enabled($pdo)) return [];
        $stmt = $pdo->prepare('SELECT lc.lead_id,TRIM(CONCAT_WS(" ",cc.first_name,cc.last_name)) name
            FROM lead_contacts lc JOIN leads l ON l.id=lc.lead_id
            JOIN customer_contacts cc ON cc.id=lc.customer_contact_id AND cc.customer_id=l.customer_id
            WHERE lc.lead_id IN ('.implode(',', array_fill(0, count($leadIds), '?')).') ORDER BY lc.lead_id,lc.sort_order,lc.id');
        $stmt->execute($leadIds);
        $names = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $names[(int)$row['lead_id']][] = (string)$row['name'];
        return $names;
    }

    /** Suchbedingung über die weiteren Ansprechpartner (Name, E-Mail); eindeutige Platzhalter. */
    public static function searchCondition(PDO $pdo, string $leadAlias, string $nameParam, string $emailParam): string
    {
        if (!self::enabled($pdo)) return '';
        return 'EXISTS(SELECT 1 FROM lead_contacts lcs JOIN customer_contacts lccs ON lccs.id=lcs.customer_contact_id AND lccs.customer_id='.$leadAlias.'.customer_id'
            .' WHERE lcs.lead_id='.$leadAlias.'.id AND (CONCAT_WS(" ",lccs.first_name,lccs.last_name) LIKE '.$nameParam.' OR lccs.email LIKE '.$emailParam.'))';
    }
}
