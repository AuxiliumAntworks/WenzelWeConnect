<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use App\Core\DatabaseSchema;
use App\Services\OfferSettingStore;

final class MicrosoftLoginService
{
    public static function exchangeCode(PDO $pdo, array $server, string $code): array {
        $clientId = trim((string)OfferSettingStore::get($pdo, 'auth_m365_client_id', ''));
        $clientSecret = (string)OfferSettingStore::get($pdo, 'auth_m365_client_secret', '');
        if ($clientId === '' || $clientSecret === '') { throw new RuntimeException('Microsoft Login ist nicht vollständig konfiguriert.'); }
        return \App\Services\GraphClient::postForm('https://login.microsoftonline.com/'.\App\Services\MicrosoftLoginConfig::tenant($pdo).'/oauth2/v2.0/token', [
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => \App\Services\MicrosoftLoginConfig::redirectUri($server),
            'scope' => \App\Services\MicrosoftLoginConfig::scope(),
        ]);
    }

    /**
     * Aktives Benutzerkonto zur Microsoft-Adresse.
     *
     * Nutzerauftrag 09.11.2026 (Microsoft-Anmeldekonto): Ein Microsoft-Zugang kann mehreren Konten gehören,
     * z. B. dem Wenzel-Konto und dem WeCombi-Konto mit freigegebenem Postfach. Bei genau einem Treffer bleibt
     * das bisherige Verhalten. Bei mehreren Treffern entscheidet dieselbe Mandantenprüfung wie bei der
     * Anmeldung (`TenantLoginAccess::allows`) für die aufgerufene Domain; bleiben mehrere zulässig oder keiner,
     * gilt das Konto, dessen eigene E-Mail-Adresse die Microsoft-Adresse ist. Es entsteht kein Zugang, den die
     * nachfolgenden Anmeldeprüfungen nicht ohnehin gewähren.
     */
    public static function findUserByEmail(PDO $pdo, string $email, array $server = []): ?array {
        $email = strtolower(trim($email));
        if ($email === '') { return null; }
        $cols = DatabaseSchema::columns($pdo, 'users');

        // PDO mit ATTR_EMULATE_PREPARES=false erlaubt denselben benannten Parameter
        // in einem Statement nicht mehrfach. Daher getrennte Placeholder verwenden.
        $where = 'LOWER(email)=:email_primary';
        $params = [':email_primary' => $email];
        if (isset($cols['m365_email'])) {
            $where .= ' OR LOWER(m365_email)=:email_m365';
            $params[':email_m365'] = $email;
        }

        $stmt = $pdo->prepare('SELECT * FROM users WHERE ('.$where.') AND status="active" ORDER BY id LIMIT 20');
        $stmt->execute($params);
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if (count($users) <= 1) { return $users[0] ?? null; }

        $own = static fn(array $user): bool => strtolower(trim((string)($user['email'] ?? ''))) === $email;
        $allowed = array_values(array_filter($users, static fn(array $user): bool
            => \App\Tenancy\TenantLoginAccess::allows($pdo, (int)$user['id'], $server)));
        if (count($allowed) === 1) { return $allowed[0]; }
        foreach ($allowed ?: $users as $user) { if ($own($user)) { return $user; } }
        throw new RuntimeException('Für '.$email.' sind mehrere Benutzer hinterlegt. Bitte die Zuordnung des Microsoft-Anmeldekontos prüfen lassen.');
    }

    public static function recordLogin(PDO $pdo, array $server, array $user, string $email, array $graphUser = []): void {
        $cols = DatabaseSchema::columns($pdo, 'users');
        $sets = ['last_login_at=NOW()', 'last_login_ip=:ip', 'failed_login_count=0', 'updated_at=NOW()'];
        $params = [':ip'=>$server['REMOTE_ADDR'] ?? null, ':id'=>(int)$user['id']];
        if (isset($cols['m365_email'])) { $sets[]='m365_email=:m365_email'; $params[':m365_email']=$email; }
        if (isset($cols['m365_last_login_at'])) { $sets[]='m365_last_login_at=NOW()'; }
        if (isset($cols['m365_display_name'])) { $sets[]='m365_display_name=:m365_display_name'; $params[':m365_display_name']=(string)($graphUser['displayName'] ?? ''); }
        $pdo->prepare('UPDATE users SET '.implode(', ', $sets).' WHERE id=:id')->execute($params);
    }
}
