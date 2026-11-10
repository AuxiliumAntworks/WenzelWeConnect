<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\Auth;
use App\Auth\SysadminAccess;
use PDO;

/**
 * Feld „Microsoft-Anmeldekonto“ im Benutzerformular (Nutzerauftrag 09.11.2026).
 *
 * Ein Benutzer gehört genau einem Mandanten. Hat eine Person für einen weiteren Mandanten nur ein freigegebenes
 * Postfach (z. B. a.goedl@wecombi-intermodal.com zum Microsoft-Konto a.goedl@wenzel-logistics.com), meldet sie sich
 * für das Konto dieses Mandanten mit ihrem persönlichen Microsoft-Zugang an. Dieses Feld hält die Adresse fest
 * (Spalte `users.m365_email`, die die Microsoft-Anmeldung bereits auswertet). Leer = Anmeldung mit der E-Mail-Adresse
 * des Benutzers. Bearbeiten dürfen ausschließlich aktive globale Sysadmins.
 */
final class UserMicrosoftLoginAccount
{
    public static function value(array $user): string
    {
        return strtolower(trim((string)($user['m365_email'] ?? '')));
    }

    /** Live-Prüfung für Anzeige und Formularfeld; Ansichtswechsel/Impersonation bearbeiten nicht. */
    public static function editable(PDO $pdo, int $actor): bool
    {
        return $actor > 0 && !Auth::isViewAsActive() && !Auth::isImpersonating()
            && \App\Core\DatabaseSchema::hasColumn($pdo, 'users', 'm365_email') && SysadminAccess::allows($pdo, $actor);
    }

    /** Formularwert prüfen, bevor geschrieben wird. Leer → null. */
    public static function normalize(PDO $pdo, mixed $raw): ?string
    {
        if (!is_string($raw)) { throw new UserMicrosoftLoginAccountException('Ungültiges Microsoft-Anmeldekonto.'); }
        $value = strtolower(trim($raw));
        if ($value === '') { return null; }
        if (strlen($value) > 190 || !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            throw new UserMicrosoftLoginAccountException('Bitte beim Microsoft-Anmeldekonto eine gültige E-Mail-Adresse eingeben.');
        }
        if (!MicrosoftLoginConfig::allowedDomain($pdo, $value)) {
            throw new UserMicrosoftLoginAccountException('Die Domain des Microsoft-Anmeldekontos ist für die Microsoft-Anmeldung nicht freigegeben.');
        }
        return $value;
    }

    /**
     * Innerhalb der Speichertransaktion des Benutzerformulars, nach der Mandantenzuordnung.
     * @return array{before:string,after:string}|null null = unverändert
     */
    public static function save(PDO $pdo, int $actor, int $target, string $expected, ?string $value): ?array
    {
        if (!$pdo->inTransaction()) { throw new \LogicException('Microsoft-Anmeldekonto benötigt eine Transaktion.'); }
        if (!SysadminAccess::allows($pdo, $actor, true) || Auth::isViewAsActive() || Auth::isImpersonating()) {
            throw new \DomainException('Das Microsoft-Anmeldekonto dürfen nur Sysadmins ändern.');
        }
        $stmt = $pdo->prepare('SELECT * FROM users WHERE id=? FOR UPDATE');
        $stmt->execute([$target]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user) { throw new \DomainException('Benutzer nicht verfügbar.'); }
        $before = self::value($user);
        if (!hash_equals($before, strtolower(trim($expected)))) {
            throw new UserMicrosoftLoginAccountException('Das Microsoft-Anmeldekonto wurde inzwischen geändert. Bitte das Benutzerformular neu öffnen.');
        }
        $after = $value ?? '';
        if ($after === $before) { return null; }
        if ($value !== null) { self::assertUnique($pdo, $target, $value); }
        $pdo->prepare('UPDATE users SET m365_email=:value WHERE id=:id')->execute([':value' => $value, ':id' => $target]);
        return ['before' => $before, 'after' => $after];
    }

    /**
     * Dieselbe Microsoft-Adresse darf nicht zwei aktiven Konten desselben Mandanten gehören, sonst wäre die
     * Anmeldung auf dessen Domain mehrdeutig. Konten ohne aktive Mitgliedschaft (z. B. Sysadmin) prüfen gegen alle.
     */
    private static function assertUnique(PDO $pdo, int $target, string $value): void
    {
        $tenants = $pdo->prepare("SELECT tenant_id FROM user_tenant_memberships WHERE user_id=? AND status='active'");
        $tenants->execute([$target]);
        $tenantIds = array_map('intval', $tenants->fetchAll(PDO::FETCH_COLUMN) ?: []);
        $sql = "SELECT u.id, u.name FROM users u WHERE u.id<>:target AND u.status='active'
            AND (LOWER(u.email)=:address_email OR LOWER(u.m365_email)=:address_m365)";
        $params = [':target' => $target, ':address_email' => $value, ':address_m365' => $value];
        if ($tenantIds) {
            $marks = [];
            foreach ($tenantIds as $i => $tenantId) { $marks[] = ':tenant_'.$i; $params[':tenant_'.$i] = $tenantId; }
            $sql .= " AND EXISTS(SELECT 1 FROM user_tenant_memberships m WHERE m.user_id=u.id AND m.status='active'
                AND m.tenant_id IN (".implode(',', $marks)."))";
        }
        $stmt = $pdo->prepare($sql.' ORDER BY u.id LIMIT 1');
        $stmt->execute($params);
        $other = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($other) {
            throw new UserMicrosoftLoginAccountException('Das Microsoft-Anmeldekonto '.$value.' ist im selben Mandanten bereits dem Benutzer '
                .trim((string)$other['name']).' zugeordnet.');
        }
    }
}
