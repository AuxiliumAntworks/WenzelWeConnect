<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use Throwable;
use RuntimeException;
use App\Core\Audit;
final class MicrosoftLoginFlowService
{
    public static function start(PDO $pdo, array $server, array &$session): string
    {

    if (!\App\Services\MicrosoftLoginConfig::isEnabled($pdo)) { return '/system/login?oauth_error='.urlencode('Microsoft Login ist nicht aktiviert.'); }
    $clientId = trim((string)OfferSettingStore::get($pdo, 'auth_m365_client_id', ''));
    if ($clientId === '') { return '/system/login?oauth_error='.urlencode('Microsoft Login ist nicht konfiguriert.'); }
    $state = bin2hex(random_bytes(24));
    $session['wenzel_auth_m365_state'] = $state;
    $params = [
        'client_id' => $clientId,
        'response_type' => 'code',
        'redirect_uri' => \App\Services\MicrosoftLoginConfig::redirectUri($server),
        'response_mode' => 'query',
        'scope' => \App\Services\MicrosoftLoginConfig::scope(),
        'state' => $state,
        'prompt' => 'select_account',
    ];
    // Verknüpfte Mandantenkonten: Konto des Zielmandanten bei Microsoft vorauswählen (nur Hinweis).
    $loginHint = \App\Auth\AccountLinkService::sessionLoginHint($session);
    unset($session[\App\Auth\AccountLinkService::SESSION_LOGIN_HINT]);
    if ($loginHint !== '') { $params['login_hint'] = $loginHint; }
    return 'https://login.microsoftonline.com/'.\App\Services\MicrosoftLoginConfig::tenant($pdo).'/oauth2/v2.0/authorize?'.http_build_query($params);

    }
    public static function callback(PDO $pdo, array $query, array $server, array &$session): array
    {

    try {
        if (!\App\Services\MicrosoftLoginConfig::isEnabled($pdo)) { throw new RuntimeException('Microsoft Login ist nicht aktiviert.'); }
        $state = (string)($query['state'] ?? '');
        if ($state === '' || !hash_equals((string)($session['wenzel_auth_m365_state'] ?? ''), $state)) { throw new RuntimeException('OAuth-State ist ungültig. Bitte Microsoft Login erneut starten.'); }
        unset($session['wenzel_auth_m365_state']);
        if (!empty($query['error'])) { throw new RuntimeException((string)($query['error_description'] ?? $query['error'])); }
        $code = (string)($query['code'] ?? '');
        if ($code === '') { throw new RuntimeException('Microsoft hat keinen Autorisierungscode geliefert.'); }
        $token = \App\Services\MicrosoftLoginService::exchangeCode($pdo, $server, $code);
        $access = (string)($token['access_token'] ?? '');
        if ($access === '') { throw new RuntimeException('Microsoft hat kein Access Token geliefert.'); }
        $me = \App\Services\GraphClient::request('GET', 'https://graph.microsoft.com/v1.0/me?$select=mail,userPrincipalName,displayName', $access);
        $email = strtolower(trim((string)($me['mail'] ?? $me['userPrincipalName'] ?? '')));
        if ($email === '') { throw new RuntimeException('Microsoft hat keine E-Mail-Adresse geliefert.'); }
        if (!\App\Services\MicrosoftLoginConfig::allowedDomain($pdo, $email)) { throw new RuntimeException('Diese Microsoft-Domain ist für den Login nicht freigegeben.'); }
        $user = \App\Services\MicrosoftLoginService::findUserByEmail($pdo, $email, $server);
        if (!$user) { throw new RuntimeException('Für '.$email.' existiert kein aktiver Benutzer im System.'); }
        \App\Services\MicrosoftLoginService::recordLogin($pdo, $server, $user, $email, $me);

        $next = \App\Services\LoginSessionService::completeMicrosoft($pdo, $server, $session, $user, $email, $me);
        return ['next'=>$next];
    } catch (Throwable $e) {
        Audit::log('login.microsoft_failed', null, 'users', null, ['error'=>$e->getMessage()]);
        return ['next'=>'/system/login?oauth_error='.urlencode($e->getMessage())];
    }

    }
}
