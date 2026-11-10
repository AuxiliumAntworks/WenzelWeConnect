<?php
declare(strict_types=1);

namespace App\Auth;

use App\Core\Audit;
use App\Core\DatabaseSchema;
use App\Core\Env;
use App\Tenancy\TenantDomain;
use DomainException;
use PDO;
use Throwable;

/**
 * Verknüpfte Mandantenkonten (Nutzerauftrag 09.11.2026).
 *
 * Eine Person verknüpft ihre eigenen Konten verschiedener Mandanten selbst. Die Verknüpfung dient
 * ausschließlich der Anzeige des Wechsel-Icons und dem gemeinsamen Abmelden. Sie gewährt keinen Zugang:
 * Jedes Konto meldet sich auf der Domain seines Mandanten eigenständig an.
 */
final class AccountLinkService
{
    public const REQUEST_TTL_SECONDS = 600;
    private const MAX_REQUESTS_PER_HOUR = 10;
    public const SESSION_AUTH_AT = 'account_link_auth_at';
    public const SESSION_LOGIN_HINT = 'account_link_login_hint';

    public function __construct(private PDO $pdo) {}

    /**
     * Funktion ist erst nach Migration 492 aktiv. Eine Tabellenprüfung je Request genügt: 492 legt Tabellen und
     * Spalte gemeinsam an; ohne Spalte wirkt sessionRevoked() nicht und logoutLinked() scheitert abgefangen.
     */
    public function available(): bool
    {
        return DatabaseSchema::cachedTableExists($this->pdo, 'user_account_link_members');
    }

    /** Mandant der aufgerufenen Domain; null bei unbekannten oder von mehreren Mandanten geteilten Domains. */
    public function hostTenant(string $host): ?array
    {
        $code = TenantDomain::tenant($host, Env::get('APP_ENV') === 'local', $this->pdo);
        if ($code === null) { return null; }
        $s = $this->pdo->prepare('SELECT id, code, name, entry_domain FROM app_tenants WHERE code=? AND access_enabled=1');
        $s->execute([$code]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Verknüpfte aktive Konten anderer Mandanten mit Zieladresse (eine Abfrage).
     * @return list<array{user_id:int,username:string,tenant_id:int,code:string,name:string,url:string}>
     */
    /** @var array<string,list<array<string,mixed>>> Verknüpfte Konten je Verbindung und Konto (nur innerhalb eines Requests). */
    private static array $linkedCache = [];

    public function linked(int $actor, ?int $currentTenant): array
    {
        if ($actor <= 0 || !$this->available()) { return []; }
        $key = spl_object_id($this->pdo).'|'.$actor;
        if (!array_key_exists($key, self::$linkedCache)) { self::$linkedCache[$key] = $this->linkedRows($actor); }
        $rows = [];
        foreach (self::$linkedCache[$key] as $row) {
            if ($currentTenant !== null && $row['tenant_id'] === $currentTenant) { continue; }
            $rows[] = $row;
        }
        return $rows;
    }

    /** Für Fensternamen: hat das angemeldete Konto (ohne Ansichtswechsel) verknüpfte Konten? */
    public static function sessionHasLinks(PDO $pdo): bool
    {
        if (empty($_SESSION['user_id']) || Auth::isImpersonating() || Auth::isViewAsActive()) { return false; }
        try { return (new self($pdo))->linked((int)$_SESSION['user_id'], null) !== []; } catch (Throwable) { return false; }
    }

    /** Fenstername des Hauptfensters eines Mandanten für verknüpfte Konten (bisheriger Name plus Domain). */
    public static function windowName(string $domain): string
    {
        return 'wenzel-weconnect-'.strtolower($domain);
    }

    private function linkedRows(int $actor): array
    {
        $s = $this->pdo->prepare(
            'SELECT o.user_id, u.username, u.email, '.(isset(\App\Core\DatabaseSchema::columns($this->pdo, 'users')['m365_email']) ? 'u.m365_email' : 'NULL AS m365_email').', t.id AS tenant_id, t.code, t.name, t.entry_domain
               FROM user_account_link_members me
               JOIN user_account_link_members o ON o.group_id=me.group_id AND o.user_id<>me.user_id
               JOIN users u ON u.id=o.user_id AND u.status="active"
               JOIN app_tenants t ON t.id=o.tenant_id AND t.access_enabled=1
              WHERE me.user_id=?
              ORDER BY t.name, t.id'
        );
        $s->execute([$actor]);
        $rows = [];
        $fetched = $s->fetchAll(PDO::FETCH_ASSOC);
        // Microsoft-Anmeldekonto (09.11.2026): Bei Microsoft-Anmeldung das hinterlegte Anmeldekonto vorauswählen,
        // z. B. a.goedl@wenzel-logistics.com für das WeCombi-Konto mit freigegebenem Postfach.
        $microsoft = $fetched && \App\Services\MicrosoftLoginConfig::isEnabled($this->pdo);
        foreach ($fetched as $row) {
            $domain = self::domain((string)($row['entry_domain'] ?? ''));
            $hint = $microsoft && trim((string)($row['m365_email'] ?? '')) !== '' ? trim((string)$row['m365_email']) : (string)($row['email'] ?: $row['username']);
            $url = self::jumpUrl((string)($row['entry_domain'] ?? ''), $hint);
            if ($url === null || $domain === null) { continue; }
            $rows[] = ['user_id'=>(int)$row['user_id'], 'username'=>(string)$row['username'], 'tenant_id'=>(int)$row['tenant_id'],
                'code'=>(string)$row['code'], 'name'=>(string)$row['name'], 'url'=>$url, 'window'=>self::windowName($domain)];
        }
        return $rows;
    }

    /** Tests und lang laufende Prozesse: Request-Cache der Verknüpfungen leeren. */
    public static function forgetLinked(): void { self::$linkedCache = []; }

    /** Mandanten, mit denen das Konto auf dieser Domain noch verknüpft werden kann. */
    public function targets(int $actor, array $hostTenant): array
    {
        if (!$this->available()) { return []; }
        $s = $this->pdo->prepare(
            'SELECT t.id, t.code, t.name
               FROM app_tenants t
               JOIN tenant_workspace_releases r ON r.tenant_id=t.id AND r.is_ready=1
              WHERE t.access_enabled=1 AND t.entry_domain IS NOT NULL AND t.entry_domain<>"" AND t.id<>?
                AND NOT EXISTS (SELECT 1 FROM user_account_link_members me
                                  JOIN user_account_link_members o ON o.group_id=me.group_id
                                 WHERE me.user_id=? AND o.tenant_id=t.id)
              ORDER BY t.name, t.id'
        );
        $s->execute([(int)$hostTenant['id'], $actor]);
        return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Startet eine Verknüpfung und liefert die Bestätigungsadresse auf der Zieldomain. */
    public function start(int $actor, array $hostTenant, int $targetTenant): string
    {
        if (!$this->available()) { throw new DomainException('Die Kontoverknüpfung ist noch nicht eingerichtet.'); }
        $target = null;
        foreach ($this->targets($actor, $hostTenant) as $row) { if ((int)$row['id'] === $targetTenant) { $target = $row; } }
        if ($target === null) { throw new DomainException('Mit diesem Mandanten kann das Konto nicht verknüpft werden.'); }
        $s = $this->pdo->prepare('SELECT COUNT(*) FROM user_account_link_requests WHERE source_user_id=? AND created_at>=NOW(6)-INTERVAL 1 HOUR');
        $s->execute([$actor]);
        if ((int)$s->fetchColumn() >= self::MAX_REQUESTS_PER_HOUR) {
            throw new DomainException('Zu viele Verknüpfungsversuche. Bitte in einer Stunde erneut versuchen.');
        }
        $token = bin2hex(random_bytes(32));
        $this->pdo->prepare('INSERT INTO user_account_link_requests (token_hash, source_user_id, source_tenant_id, target_tenant_id, expires_at)
                             VALUES (?,?,?,?,NOW(6)+INTERVAL '.self::REQUEST_TTL_SECONDS.' SECOND)')
            ->execute([hash('sha256', $token), $actor, (int)$hostTenant['id'], $targetTenant]);
        Audit::log('account_link.requested', $actor, 'users', (string)$actor, ['source_tenant'=>(string)$hostTenant['code'], 'target_tenant'=>(string)$target['code']]);
        $s = $this->pdo->prepare('SELECT entry_domain FROM app_tenants WHERE id=?');
        $s->execute([$targetTenant]);
        $domain = self::domain((string)$s->fetchColumn());
        if ($domain === null) { throw new DomainException('Für diesen Mandanten ist keine Domain hinterlegt.'); }
        return self::scheme().'://'.$domain.'/system/account-links/confirm?token='.$token;
    }

    /** Offene Anfrage für die Bestätigungsseite; null bei ungültigem, abgelaufenem oder verbrauchtem Code. */
    public function pending(string $token, array $hostTenant): ?array
    {
        if (!$this->available() || !preg_match('/^[0-9a-f]{64}$/D', $token)) { return null; }
        $s = $this->pdo->prepare(
            'SELECT r.id, r.source_user_id, u.username AS source_username, st.name AS source_tenant_name, tt.name AS target_tenant_name
               FROM user_account_link_requests r
               JOIN users u ON u.id=r.source_user_id AND u.status="active"
               JOIN app_tenants st ON st.id=r.source_tenant_id
               JOIN app_tenants tt ON tt.id=r.target_tenant_id
              WHERE r.token_hash=? AND r.used_at IS NULL AND r.expires_at>NOW(6) AND r.target_tenant_id=?'
        );
        $s->execute([hash('sha256', $token), (int)$hostTenant['id']]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** Bestätigt die Verknüpfung durch das auf der Zieldomain angemeldete Konto. */
    public function confirm(int $actor, array $hostTenant, string $token): void
    {
        if (!$this->available() || !preg_match('/^[0-9a-f]{64}$/D', $token)) {
            throw new DomainException('Der Verknüpfungslink ist ungültig.');
        }
        $this->pdo->beginTransaction();
        try {
            $s = $this->pdo->prepare('SELECT * FROM user_account_link_requests WHERE token_hash=? FOR UPDATE');
            $s->execute([hash('sha256', $token)]);
            $request = $s->fetch(PDO::FETCH_ASSOC);
            $s = $this->pdo->prepare('SELECT NOW(6)');
            $s->execute();
            $now = (string)$s->fetchColumn();
            if (!$request || $request['used_at'] !== null || (string)$request['expires_at'] <= $now) {
                throw new DomainException('Der Verknüpfungslink ist abgelaufen oder wurde bereits verwendet. Bitte die Verknüpfung erneut starten.');
            }
            if ((int)$request['target_tenant_id'] !== (int)$hostTenant['id']) {
                throw new DomainException('Dieser Verknüpfungslink gehört zu einem anderen Mandanten.');
            }
            $source = (int)$request['source_user_id'];
            if ($source === $actor) {
                throw new DomainException('Bitte auf dieser Seite mit dem Konto des anderen Mandanten anmelden, nicht mit demselben Konto.');
            }
            // Beide Konten müssen beim Schreiben noch aktiv sein.
            $s = $this->pdo->prepare('SELECT id FROM users WHERE id IN (?,?) AND status="active" FOR UPDATE');
            $s->execute([$source, $actor]);
            if (count($s->fetchAll(PDO::FETCH_COLUMN)) !== 2) {
                throw new DomainException('Eines der beiden Konten ist nicht aktiv.');
            }
            $s = $this->pdo->prepare('SELECT user_id, group_id, tenant_id FROM user_account_link_members WHERE user_id IN (?,?) FOR UPDATE');
            $s->execute([$source, $actor]);
            $members = [];
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) { $members[(int)$row['user_id']] = $row; }
            $sourceGroup = isset($members[$source]) ? (int)$members[$source]['group_id'] : null;
            $actorGroup = isset($members[$actor]) ? (int)$members[$actor]['group_id'] : null;
            if ($actorGroup !== null && $actorGroup === $sourceGroup) {
                $this->markUsed((int)$request['id'], $actor);
                $this->pdo->commit();
                return;
            }
            if ($actorGroup !== null) {
                throw new DomainException('Dieses Konto ist bereits mit anderen Konten verknüpft. Bitte die bestehende Verknüpfung zuerst im Profil lösen.');
            }
            if ($sourceGroup === null) {
                $this->pdo->prepare('INSERT INTO user_account_link_groups () VALUES ()')->execute();
                $sourceGroup = (int)($this->pdo instanceof \App\Core\AuditedPDO
                    ? $this->pdo->lastInsertIdForTable('user_account_link_groups')
                    : $this->pdo->lastInsertId());
                if ($sourceGroup <= 0) { throw new \RuntimeException('Verknüpfungsgruppe konnte nicht angelegt werden.'); }
                $this->pdo->prepare('INSERT INTO user_account_link_members (user_id, group_id, tenant_id) VALUES (?,?,?)')
                    ->execute([$source, $sourceGroup, (int)$request['source_tenant_id']]);
            }
            $s = $this->pdo->prepare('SELECT 1 FROM user_account_link_members WHERE group_id=? AND tenant_id=? FOR UPDATE');
            $s->execute([$sourceGroup, (int)$hostTenant['id']]);
            if ($s->fetchColumn()) {
                throw new DomainException('Für diesen Mandanten ist bereits ein anderes Konto verknüpft.');
            }
            $this->pdo->prepare('INSERT INTO user_account_link_members (user_id, group_id, tenant_id) VALUES (?,?,?)')
                ->execute([$actor, $sourceGroup, (int)$hostTenant['id']]);
            $this->markUsed((int)$request['id'], $actor);
            self::forgetLinked();
            Audit::log('account_link.linked', $actor, 'users', (string)$source, ['group'=>$sourceGroup, 'tenant'=>(string)$hostTenant['code']]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    /** Löst ein verknüpftes Konto (oder das eigene) aus der Gruppe des handelnden Kontos. */
    public function unlink(int $actor, int $member): void
    {
        if (!$this->available()) { throw new DomainException('Die Kontoverknüpfung ist noch nicht eingerichtet.'); }
        $this->pdo->beginTransaction();
        try {
            $s = $this->pdo->prepare('SELECT group_id FROM user_account_link_members WHERE user_id=? FOR UPDATE');
            $s->execute([$actor]);
            $group = $s->fetchColumn();
            if ($group === false) { throw new DomainException('Dieses Konto ist nicht verknüpft.'); }
            $s = $this->pdo->prepare('SELECT user_id FROM user_account_link_members WHERE group_id=? FOR UPDATE');
            $s->execute([(int)$group]);
            $ids = array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
            if (!in_array($member, $ids, true)) { throw new DomainException('Dieses Konto gehört nicht zu den verknüpften Konten.'); }
            $remove = count($ids) <= 2 ? $ids : [$member];
            $this->pdo->prepare('DELETE FROM user_account_link_members WHERE group_id=? AND user_id IN ('.implode(',', array_fill(0, count($remove), '?')).')')
                ->execute(array_merge([(int)$group], $remove));
            if (count($remove) === count($ids)) {
                $this->pdo->prepare('DELETE FROM user_account_link_groups WHERE id=?')->execute([(int)$group]);
            }
            self::forgetLinked();
            Audit::log('account_link.unlinked', $actor, 'users', (string)$member, ['group'=>(int)$group]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    /** Abmelden beendet auch die Sitzungen aller verknüpften Konten (Nutzerentscheidung 09.11.2026). */
    public function logoutLinked(int $actor, float $now): int
    {
        if ($actor <= 0 || !$this->available()) { return 0; }
        $s = $this->pdo->prepare(
            'UPDATE users u
               JOIN user_account_link_members o ON o.user_id=u.id
               JOIN user_account_link_members me ON me.group_id=o.group_id AND me.user_id=?
                SET u.account_link_logout_at=?
              WHERE o.user_id<>?'
        );
        $s->execute([$actor, sprintf('%.6F', $now), $actor]);
        $count = $s->rowCount();
        if ($count > 0) { Audit::log('account_link.logout_propagated', $actor, 'users', (string)$actor, ['accounts'=>$count]); }
        return $count;
    }

    /** Sitzung wurde über ein verknüpftes Konto abgemeldet (kein zusätzlicher Datenbankzugriff). */
    public static function sessionRevoked(array $user, array $session): bool
    {
        $logout = $user['account_link_logout_at'] ?? null;
        if ($logout === null || $logout === '') { return false; }
        return (float)$logout >= (float)($session[self::SESSION_AUTH_AT] ?? 0);
    }

    public static function jumpUrl(string $entryDomain, string $username): ?string
    {
        $domain = self::domain($entryDomain);
        if ($domain === null) { return null; }
        return self::scheme().'://'.$domain.'/system/account-links/open?'.http_build_query(['login_hint'=>$username]);
    }

    /** Anmeldehinweis (E-Mail/Benutzername) des verknüpften Kontos; nur Vorauswahl, keine Anmeldung. */
    public static function loginHint(array $query): string
    {
        $hint = $query['login_hint'] ?? '';
        if (!is_string($hint)) { return ''; }
        $hint = trim($hint);
        if ($hint === '' || mb_strlen($hint) > 190 || preg_match('/[\x00-\x1F\x7F<>"\'\s]/', $hint)) { return ''; }
        return $hint;
    }

    /** Hinweis für Anmeldeseite und Microsoft-Anmeldung merken, damit er nicht in deren Adresse steht. */
    public static function rememberLoginHint(array $query, array &$session): void
    {
        $hint = self::loginHint($query);
        if ($hint === '') { unset($session[self::SESSION_LOGIN_HINT]); return; }
        $session[self::SESSION_LOGIN_HINT] = $hint;
    }

    public static function sessionLoginHint(array $session): string
    {
        return self::loginHint(['login_hint' => $session[self::SESSION_LOGIN_HINT] ?? '']);
    }

    /** Produktiv immer HTTPS; nur die lokale Testumgebung ohne TLS verwendet HTTP. */
    private static function scheme(): string
    {
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        return Env::get('APP_ENV') === 'local' && !$https && PHP_SAPI === 'cli-server' ? 'http' : 'https';
    }

    private static function domain(string $value): ?string
    {
        try { return TenantDomain::normalize($value); } catch (\InvalidArgumentException) { return null; }
    }

    private function markUsed(int $request, int $actor): void
    {
        $this->pdo->prepare('UPDATE user_account_link_requests SET used_at=NOW(6), used_by_user_id=? WHERE id=?')->execute([$actor, $request]);
    }
}
