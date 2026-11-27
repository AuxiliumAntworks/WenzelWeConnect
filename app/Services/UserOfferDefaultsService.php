<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use App\Tenancy\TenantLegacyOwner;
use DomainException;
use PDO;
use Throwable;

/**
 * Nutzerauftrag 26.11.2026: Vorbelegung neuer Angebote je Benutzer und Mandant (Tabelle user_offer_defaults,
 * Migration 554), gepflegt im eigenen Profil. Vorbelegt wird ausschließlich der mit dem Benutzer verknüpfte
 * Ansprechpartner (users.wenzel_contact_id) sowie die angebotsweiten PDF-Schalter. Ohne Datensatz für den
 * Mandanten bleibt das bisherige Verhalten. Kunden-Standards haben Vorrang (Anwendung in OfferFormDataService).
 */
final class UserOfferDefaultsService
{
    public const TABLE = 'user_offer_defaults';
    /** Rollen, als die der eigene Ansprechpartner vorbelegt werden kann (Lagerverwaltung bewusst nicht). */
    public const ROLES = ['processor' => 'Innendienst', 'dispatcher' => 'Disponent', 'sales' => 'Kundenbetreuer'];

    public static function ready(PDO $pdo): bool
    {
        return DatabaseSchema::cachedTableExists($pdo, self::TABLE);
    }

    /** PDF-Rollen, die im Profil wie im Angebotsformular angeboten werden. @return array<string,string> */
    public static function pdfRoleLabels(PDO $pdo): array
    {
        $labels = [];
        foreach (['processor', 'sales', 'dispatcher', 'area_lead', 'warehouse'] as $role) {
            if ($role === 'warehouse' && !OfferContactRoleService::warehouseReady($pdo)) continue;
            $labels[$role] = OfferContactPdfService::LABELS[$role];
        }
        return $labels;
    }

    /**
     * Gespeicherte Vorbelegung oder null (kein Datensatz = bisheriges Verhalten).
     * @return array{assign:array<string,bool>,pdf_roles:array<string,int>,function_display:array{intro:bool,signature:bool,contact:bool}}|null
     */
    public static function load(PDO $pdo, int $userId, int $tenantId): ?array
    {
        if ($userId < 1 || $tenantId < 1 || !self::ready($pdo)) return null;
        $q = $pdo->prepare('SELECT assign_processor,assign_dispatcher,assign_sales,pdf_roles_json,function_display_json FROM '.self::TABLE.' WHERE user_id=? AND tenant_id=?');
        $q->execute([$userId, $tenantId]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        return $row ? self::fromRow($row) : null;
    }

    /** @return array<int,array> Vorbelegungen des Benutzers je Mandant (eine Abfrage). */
    public static function loadAll(PDO $pdo, int $userId): array
    {
        if ($userId < 1 || !self::ready($pdo)) return [];
        $q = $pdo->prepare('SELECT tenant_id,assign_processor,assign_dispatcher,assign_sales,pdf_roles_json,function_display_json FROM '.self::TABLE.' WHERE user_id=?');
        $q->execute([$userId]);
        $result = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
            try { $result[(int)$row['tenant_id']] = self::fromRow($row); }
            catch (DomainException $e) { error_log('User offer defaults invalid for tenant '.(int)$row['tenant_id'].': '.$e->getMessage()); }
        }
        return $result;
    }

    /** Vorbelegung für die Neuanlage im Formular; Fehler führen zum bisherigen Verhalten. */
    public static function forNewOffer(PDO $pdo, int $userId, ?int $tenantId): ?array
    {
        if ($userId < 1 || !self::ready($pdo)) return null;
        try {
            $tenant = $tenantId ?? TenantLegacyOwner::id($pdo);
            $defaults = self::load($pdo, $userId, $tenant);
            if ($defaults === null) return null;
            return $defaults + ['contact_id' => self::linkedContactId($pdo, $userId)];
        } catch (Throwable $e) {
            error_log('User offer defaults load failed: '.$e->getMessage());
            return null;
        }
    }

    public static function linkedContactId(PDO $pdo, int $userId): int
    {
        if ($userId < 1 || !DatabaseSchema::cachedHasColumn($pdo, 'users', 'wenzel_contact_id')) return 0;
        $q = $pdo->prepare("SELECT wenzel_contact_id FROM users WHERE id=? AND status='active'");
        $q->execute([$userId]);
        return (int)($q->fetchColumn() ?: 0);
    }

    /**
     * Rollen, für die der eigene Ansprechpartner im Mandanten auswählbar ist – dieselbe Kandidatenmenge wie im
     * Angebotsformular (Mandantenpfad: tenant_internal_contacts ∩ Rollenoptionen; Bestandsmandant: Rollenoptionen).
     * Kundenbetreuer nur mit der bestehenden Berechtigung zur Kundenbetreuer-Zuordnung.
     * @return list<string>
     */
    public static function allowedRoles(PDO $pdo, int $contactId, int $tenantId, bool $canManageSales): array
    {
        if ($contactId < 1 || $tenantId < 1) return [];
        $legacy = TenantLegacyOwner::id($pdo);
        $relations = new \App\Tenancy\TenantCustomerRelation($pdo);
        $allowed = [];
        foreach (array_keys(self::ROLES) as $role) {
            if ($role === 'sales' && !$canManageSales) continue;
            $options = $tenantId === $legacy ? OfferContactRoleService::safeOptions($pdo, $role) : $relations->contactOptions($tenantId, $role);
            if (in_array($contactId, array_map('intval', array_column($options, 'id')), true)) $allowed[] = $role;
        }
        return $allowed;
    }

    /**
     * Speichert die Profileingaben aller angebotenen Mandanten. Nicht aktivierte Mandanten verlieren ihre
     * Vorbelegung (bisheriges Verhalten). Rollen werden nur gespeichert, wenn sie aktuell zulässig sind.
     * @param array<int,array{allowed:list<string>}> $tenants angebotene Mandanten (Schlüssel = Mandanten-ID)
     * @return array{before:array,after:array}
     */
    public static function saveProfile(PDO $pdo, int $userId, array $tenants, array $input): array
    {
        if ($userId < 1 || !self::ready($pdo)) throw new DomainException('Die Vorbelegung für Angebote ist noch nicht eingerichtet.');
        $before = self::loadAll($pdo, $userId);
        $pdfRoles = array_keys(self::pdfRoleLabels($pdo));
        $after = [];
        $pdo->beginTransaction();
        try {
            $upsert = $pdo->prepare('INSERT INTO '.self::TABLE.' (user_id,tenant_id,assign_processor,assign_dispatcher,assign_sales,pdf_roles_json,function_display_json,created_at,updated_at)
                VALUES (:user,:tenant,:processor,:dispatcher,:sales,:pdf,:fn,NOW(),NOW())
                ON DUPLICATE KEY UPDATE assign_processor=VALUES(assign_processor),assign_dispatcher=VALUES(assign_dispatcher),assign_sales=VALUES(assign_sales),pdf_roles_json=VALUES(pdf_roles_json),function_display_json=VALUES(function_display_json),updated_at=VALUES(updated_at)');
            $delete = $pdo->prepare('DELETE FROM '.self::TABLE.' WHERE user_id=:user AND tenant_id=:tenant');
            foreach ($tenants as $tenantId => $tenant) {
                $tenantId = (int)$tenantId;
                $posted = is_array($input[$tenantId] ?? null) ? $input[$tenantId] : [];
                if (empty($posted['enabled'])) {
                    $delete->execute([':user' => $userId, ':tenant' => $tenantId]);
                    continue;
                }
                $assign = [];
                foreach (array_keys(self::ROLES) as $role) {
                    // Nicht mehr zulässige Rollen bleiben im Bestand erhalten, werden aber nicht neu gesetzt.
                    $assign[$role] = in_array($role, $tenant['allowed'], true)
                        ? !empty(is_array($posted['assign'] ?? null) ? ($posted['assign'][$role] ?? null) : null)
                        : (bool)($before[$tenantId]['assign'][$role] ?? false);
                }
                $roles = [];
                $postedRoles = is_array($posted['pdf'] ?? null) ? $posted['pdf'] : [];
                foreach ($pdfRoles as $role) $roles[$role] = !empty($postedRoles[$role]) ? 1 : 0;
                $postedFunctions = is_array($posted['function'] ?? null) ? $posted['function'] : [];
                $functions = [];
                foreach (array_keys(OfferContactFunctionPdfService::DEFAULTS) as $area) $functions[$area] = !empty($postedFunctions[$area]);
                $upsert->execute([
                    ':user' => $userId, ':tenant' => $tenantId,
                    ':processor' => (int)$assign['processor'], ':dispatcher' => (int)$assign['dispatcher'], ':sales' => (int)$assign['sales'],
                    ':pdf' => json_encode($roles, JSON_THROW_ON_ERROR), ':fn' => json_encode($functions, JSON_THROW_ON_ERROR),
                ]);
                $after[$tenantId] = ['assign' => $assign, 'pdf_roles' => $roles, 'function_display' => $functions];
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        return ['before' => array_intersect_key($before, $tenants), 'after' => $after];
    }

    /** @return array{assign:array<string,bool>,pdf_roles:array<string,int>,function_display:array{intro:bool,signature:bool,contact:bool}} */
    private static function fromRow(array $row): array
    {
        $roles = json_decode((string)$row['pdf_roles_json'], true);
        if (!is_array($roles)) throw new DomainException('Ungültige PDF-Vorbelegung.');
        $pdf = [];
        foreach (OfferContactPdfService::LABELS as $role => $label) if (array_key_exists($role, $roles)) $pdf[$role] = !empty($roles[$role]) ? 1 : 0;
        $functions = json_decode((string)$row['function_display_json'], true);
        return [
            'assign' => ['processor' => (int)$row['assign_processor'] === 1, 'dispatcher' => (int)$row['assign_dispatcher'] === 1, 'sales' => (int)$row['assign_sales'] === 1],
            'pdf_roles' => $pdf,
            'function_display' => OfferContactFunctionPdfService::normalize(is_array($functions) ? $functions : []),
        ];
    }
}
