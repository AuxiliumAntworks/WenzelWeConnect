<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\Auth;
use App\Auth\SysadminAccess;
use DomainException;
use PDO;

/** Per-actor prerequisite; grants no document, tenant or workflow permissions. */
final class UserTenderOriginalPolicy
{
    public static function required(array $user): bool
    {
        return !in_array($user['tender_original_documents_required'] ?? null, [0, '0'], true);
    }

    public static function requiredFor(PDO $pdo, int $actor): bool
    {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE id=?'.($pdo->inTransaction() ? ' FOR UPDATE' : ''));
        $stmt->execute([$actor]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user || ($user['status'] ?? '') !== 'active' || !empty($user['deleted_at'])) {
            throw new DomainException('Benutzer ist nicht aktiv.');
        }
        return self::required($user);
    }

    public static function activeUser(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id=? AND status='active'");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Called before account/role writes, within the editor's transaction. */
    public static function authorizeChange(PDO $pdo, int $actor, int $target, int $expected): void
    {
        if (!$pdo->inTransaction()) { throw new \LogicException('Originaldokumentregel benötigt eine Transaktion.'); }
        $sysadmin = SysadminAccess::allows($pdo, $actor, true);
        $stmt = $pdo->prepare("SELECT u.id FROM users u WHERE u.id=? AND u.status='active' AND (
            EXISTS(SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id AND (LOWER(r.code)='superadmin' OR LOWER(r.name)='superadmin'))
            OR EXISTS(SELECT 1 FROM user_roles ur JOIN role_permissions rp ON rp.role_id=ur.role_id JOIN permissions p ON p.id=rp.permission_id WHERE ur.user_id=u.id AND p.code='users.manage')) FOR UPDATE");
        $stmt->execute([$actor]);
        if (!$stmt->fetchColumn() && !$sysadmin) { throw new DomainException('Kein Recht zur Benutzerverwaltung.'); }
        if (Auth::viewAsRoleId() !== null && !Auth::can('users.manage')) {
            throw new DomainException('Die gewählte Rollenansicht erlaubt keine Benutzerverwaltung.');
        }
        if ($target > 0) {
            $stmt = $pdo->prepare('SELECT * FROM users WHERE id=? FOR UPDATE');
            $stmt->execute([$target]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$user) { throw new DomainException('Benutzer nicht verfügbar.'); }
            if (UserAccountPolicy::isSysadmin($pdo, $target) && !$sysadmin) {
                throw new DomainException('Sysadmin-Konten dürfen nur Sysadmins ändern.');
            }
            if ((int)self::required($user) !== $expected) {
                throw new DomainException('Die Originaldokumentpflicht wurde inzwischen geändert. Bitte das Benutzerformular neu öffnen.');
            }
        } elseif ($expected !== 1) {
            throw new DomainException('Ungültiger Ausgangswert für die Originaldokumentpflicht.');
        }
    }
}
