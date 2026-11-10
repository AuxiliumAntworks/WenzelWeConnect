<?php
declare(strict_types=1);

namespace App\Auth;

use PDO;

/**
 * Nutzerauftrag 09.11.2026: Angebote bzw. Ausschreibungen in den Papierkorb verschieben,
 * den Papierkorb ansehen und wiederherstellen nur mit eigener Berechtigung.
 *
 * Wie jede globale Berechtigung gilt sie für Superadmins automatisch; aktive globale
 * Sysadmins haben immer Vollzugriff. Vergabe über die Zusatzrollen
 * „Angebote löschen“ (offers.trash, Migration 491) und „Ausschreibungen löschen“ (tenders.delete, Migration 490).
 */
final class TrashPermission
{
    public const OFFERS = 'offers.trash';
    public const TENDERS = 'tenders.delete';

    /** Request-Prüfung für Anzeige und Routen; berücksichtigt die gewählte Rollenansicht. */
    public static function can(string $permission): bool
    {
        self::assertKnown($permission);
        return Auth::can($permission);
    }

    /**
     * Live-Prüfung für Schreibvorgänge: aktives Konto und aktuelle Rollenzuordnung.
     * Mit $lock innerhalb der Schreibtransaktion aufrufen.
     */
    public static function allows(PDO $pdo, int $actor, string $permission, bool $lock = false): bool
    {
        self::assertKnown($permission);
        if ($actor <= 0) return false;
        $s = $pdo->prepare('SELECT u.id FROM users u WHERE u.id=? AND '.self::userSql().($lock ? ' FOR UPDATE' : ''));
        $s->execute([$actor, $permission]);
        return (bool)$s->fetchColumn();
    }

    /**
     * SQL-Bedingung für den vertrauten Benutzeralias u im selben Abfragestand.
     * Erwartet genau einen positionalen Parameter: den Berechtigungscode.
     */
    public static function userSql(): string
    {
        return "(u.status='active' AND (EXISTS (
            SELECT 1 FROM user_roles trash_admin_assignment
            JOIN roles trash_admin_role ON trash_admin_role.id=trash_admin_assignment.role_id
            WHERE trash_admin_assignment.user_id=u.id
              AND (LOWER(trash_admin_role.code) IN ('sysadmin','superadmin') OR LOWER(trash_admin_role.name) IN ('sysadmin','superadmin'))
        ) OR EXISTS (
            SELECT 1 FROM user_roles trash_assignment
            JOIN role_permissions trash_role_permission ON trash_role_permission.role_id=trash_assignment.role_id
            JOIN permissions trash_permission ON trash_permission.id=trash_role_permission.permission_id
            WHERE trash_assignment.user_id=u.id AND trash_permission.code=?
        )))";
    }

    private static function assertKnown(string $permission): void
    {
        if (!in_array($permission, [self::OFFERS, self::TENDERS], true)) {
            throw new \InvalidArgumentException('Unbekannte Papierkorbberechtigung.');
        }
    }
}
