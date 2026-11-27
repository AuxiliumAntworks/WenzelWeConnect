<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use DomainException;
use PDO;

/**
 * Nutzerauftrag 26.11.2026: Angebotsvorlagen (offer_block_template_sets) je Mandant freischalten.
 * all_tenants=1 → für alle Mandanten (auch künftige) auswählbar; sonst nur für die in offer_block_template_tenants
 * eingetragenen Mandanten. Die Freigabe ist eine fachliche Eigenschaft der Vorlage, keine Berechtigung: auch ein
 * globaler Sysadmin bekommt im Angebot eines Mandanten nur die dort freigegebenen Vorlagen angeboten
 * (Nutzerentscheidung 26.11.2026). Pflege der Freigabe nur durch aktive globale Sysadmins.
 * Vor Migration 551 bleibt das bisherige Verhalten (alle Vorlagen für alle Mandanten).
 */
final class OfferBlockTemplateTenantRelease
{
    public static function ready(PDO $pdo): bool
    {
        return DatabaseSchema::cachedTableExists($pdo, 'offer_block_template_tenants')
            && isset(DatabaseSchema::cachedColumns($pdo, 'offer_block_template_sets')['all_tenants']);
    }

    /**
     * Arbeitsmandant des aktuellen Angebotskontexts: im Mandanten-Angebotsmodus der gewählte Arbeitsmandant,
     * auf dem bisherigen Weg der Bestandsmandant (dem alle nicht umgestellten Angebote gehören).
     */
    public static function currentTenant(PDO $pdo): int
    {
        return \App\Tenancy\LegacyOfferTenantGate::tenant() ?? \App\Tenancy\TenantLegacyOwner::id($pdo);
    }

    /** SQL-Bedingung für Vorlagen-Alias $alias; ein Platzhalter (Mandanten-ID). Vor Migration: immer wahr. */
    public static function condition(PDO $pdo, string $alias): string
    {
        if (preg_match('/^[a-z_]+$/', $alias) !== 1) throw new \InvalidArgumentException('Ungültiger Tabellenalias.');
        if (!self::ready($pdo)) return '(1=1 OR ?=0)';
        return '(COALESCE('.$alias.'.all_tenants,1)=1 OR EXISTS(SELECT 1 FROM offer_block_template_tenants obtt'
            .' WHERE obtt.template_id='.$alias.'.id AND obtt.tenant_id=?))';
    }

    /** $tenant null = aktueller Arbeitsmandant; wird erst nach der Migrationsprüfung ermittelt. */
    public static function allows(PDO $pdo, int $templateId, ?int $tenant = null): bool
    {
        if (!self::ready($pdo)) return true;
        $tenant ??= self::currentTenant($pdo);
        $s = $pdo->prepare('SELECT t.id FROM offer_block_template_sets t WHERE t.id=? AND '.self::condition($pdo, 't'));
        $s->execute([$templateId, $tenant]);
        return (bool)$s->fetchColumn();
    }

    public static function require(PDO $pdo, int $templateId, ?int $tenant = null): void
    {
        if (!self::allows($pdo, $templateId, $tenant)) {
            throw new DomainException('Diese Angebotsvorlage ist für den Mandanten nicht freigegeben.');
        }
    }

    /**
     * $tenant null = aktueller Arbeitsmandant. Behält nur die für $tenant freigegebenen Vorlagenzeilen (Schlüssel id, all_tenants), Reihenfolge bleibt.
     * Eine Abfrage für alle eingeschränkten Vorlagen.
     *
     * @param array<int|string,array<string,mixed>> $rows
     * @return array<int|string,array<string,mixed>>
     */
    public static function filter(PDO $pdo, array $rows, ?int $tenant = null): array
    {
        if (!$rows || !self::ready($pdo)) return $rows;
        $tenant ??= self::currentTenant($pdo);
        $restricted = [];
        foreach ($rows as $row) {
            if (array_key_exists('all_tenants', $row) && (int)$row['all_tenants'] !== 1) $restricted[] = (int)$row['id'];
        }
        $granted = [];
        if ($restricted) {
            $s = $pdo->prepare('SELECT template_id FROM offer_block_template_tenants WHERE tenant_id=? AND template_id IN ('
                .implode(',', array_fill(0, count($restricted), '?')).')');
            $s->execute([$tenant, ...$restricted]);
            $granted = array_flip(array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN) ?: []));
        }
        return array_filter($rows, static fn(array $row): bool => !array_key_exists('all_tenants', $row)
            || (int)$row['all_tenants'] === 1 || isset($granted[(int)$row['id']]));
    }

    /** Alle Mandanten zur Auswahl: Bestandsmandant zuerst, dann nach Name. @return list<array{id:int,name:string}> */
    public static function tenantOptions(PDO $pdo): array
    {
        try { $legacy = \App\Tenancy\TenantLegacyOwner::id($pdo); } catch (DomainException) { $legacy = 0; }
        $s = $pdo->prepare('SELECT id,name FROM app_tenants ORDER BY id=? DESC, name, id');
        $s->execute([$legacy]);
        return array_map(static fn(array $r): array => ['id' => (int)$r['id'], 'name' => (string)$r['name']], $s->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /** @return list<int> */
    public static function tenantIds(PDO $pdo, int $templateId): array
    {
        if ($templateId < 1 || !self::ready($pdo)) return [];
        $s = $pdo->prepare('SELECT tenant_id FROM offer_block_template_tenants WHERE template_id=? ORDER BY tenant_id');
        $s->execute([$templateId]);
        return array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN) ?: []);
    }

    /** Anzahl eingetragener Mandanten je Vorlage (eine Abfrage). @return array<int,int> */
    public static function tenantCounts(PDO $pdo): array
    {
        if (!self::ready($pdo)) return [];
        $counts = [];
        foreach ($pdo->query('SELECT template_id, COUNT(*) AS c FROM offer_block_template_tenants GROUP BY template_id')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $counts[(int)$r['template_id']] = (int)$r['c'];
        }
        return $counts;
    }

    /**
     * Speichert die Freigabe innerhalb der laufenden Transaktion des Aufrufers. Prüft die Sysadmin-Berechtigung
     * live (mit Sperre) in derselben Transaktion. Unbekannte Mandanten-IDs werden abgelehnt.
     *
     * @param list<int> $tenantIds
     * @return array{all_tenants:int,tenant_ids:list<int>,before_all_tenants:int,before_tenant_ids:list<int>}
     */
    public static function save(PDO $pdo, int $actor, int $templateId, bool $allTenants, array $tenantIds): array
    {
        if (!$pdo->inTransaction()) throw new \LogicException('Mandantenfreigabe nur innerhalb einer Transaktion speichern.');
        if (!self::ready($pdo)) throw new DomainException('Bitte zuerst Migration 551 ausführen. Die Mandantenfreigabe wurde nicht gespeichert.');
        if (!\App\Auth\SysadminAccess::allows($pdo, $actor, true)) {
            throw new DomainException('Die Mandantenfreigabe einer Vorlage dürfen nur globale Sysadmins ändern.');
        }
        $tenantIds = array_values(array_unique(array_filter(array_map('intval', $tenantIds), static fn(int $id): bool => $id > 0)));
        sort($tenantIds);
        if ($tenantIds) {
            $s = $pdo->prepare('SELECT COUNT(*) FROM app_tenants WHERE id IN ('.implode(',', array_fill(0, count($tenantIds), '?')).')');
            $s->execute($tenantIds);
            if ((int)$s->fetchColumn() !== count($tenantIds)) throw new DomainException('Ein ausgewählter Mandant existiert nicht mehr. Bitte die Seite neu laden.');
        }
        if (!$allTenants && !$tenantIds) {
            throw new \App\Services\OfferBlockTemplateFieldException('tenant_release', 'Bitte mindestens einen Mandanten auswählen oder „Für alle Mandanten“ aktivieren.');
        }
        $before = $pdo->prepare('SELECT all_tenants FROM offer_block_template_sets WHERE id=? FOR UPDATE');
        $before->execute([$templateId]);
        $beforeAll = (int)$before->fetchColumn();
        $beforeIds = self::tenantIds($pdo, $templateId);

        $pdo->prepare('UPDATE offer_block_template_sets SET all_tenants=? WHERE id=?')->execute([$allTenants ? 1 : 0, $templateId]);
        // Bei „alle Mandanten“ bleiben keine Einzelzuordnungen stehen, damit die Anzeige eindeutig ist.
        $keep = $allTenants ? [] : $tenantIds;
        $remove = array_values(array_diff($beforeIds, $keep));
        if ($remove) {
            $d = $pdo->prepare('DELETE FROM offer_block_template_tenants WHERE template_id=? AND tenant_id IN ('.implode(',', array_fill(0, count($remove), '?')).')');
            $d->execute([$templateId, ...$remove]);
        }
        $insert = $pdo->prepare('INSERT INTO offer_block_template_tenants (template_id,tenant_id,created_by,created_at) VALUES (?,?,?,NOW())');
        foreach (array_diff($keep, $beforeIds) as $tenant) {
            $insert->execute([$templateId, $tenant, $actor]);
        }
        return ['all_tenants' => $allTenants ? 1 : 0, 'tenant_ids' => $keep, 'before_all_tenants' => $beforeAll, 'before_tenant_ids' => $beforeIds];
    }
}
