<?php
declare(strict_types=1);
require_once __DIR__.'/support/mail_communication_bootstrap.php';

use App\Services\{M365ConnectionService, M365ConnectionTokenService, M365ProfileService, M365TokenCipher, M365ScopeService, GraphClient};

$pdo = mailFixture();
$pdo->noisyInsertId = true;
$id = mailConnection($pdo);
mailSame(1, $id, 'Connection identity survives unrelated audited inserts');
$row = M365ConnectionService::find($pdo, 7, $id);
mailCheck(str_starts_with($row['access_token_cipher'], 'v1.'), 'Access token encrypted');
mailSame('access-7', M365TokenCipher::decrypt($pdo, $row['access_token_cipher']), 'Access token decrypts');
mailSame('refresh-7', M365TokenCipher::decrypt($pdo, $row['refresh_token_cipher']), 'Refresh token decrypts');
mailSame(null, M365ConnectionService::find($pdo, 8, $id), 'Connection belongs to one WeConnect user');
mailSame($id, mailConnection($pdo), 'Repeated OAuth completion retains identity');
mailSame(1, (int)$pdo->query('SELECT COUNT(*) FROM user_m365_mailboxes')->fetchColumn(), 'Personal mailbox remains unique');
mailCheck(mailConnection($pdo, 8) !== $id, 'Same Microsoft account for another user stays separate');
mailSame('access-7', M365ConnectionTokenService::accessToken($pdo, 7, $id), 'Valid access token needs no HTTP');
mailThrows(fn()=>M365ConnectionTokenService::accessToken($pdo, 8, $id), 'nicht verfügbar');

$pdo->exec('UPDATE user_m365_connections SET token_expires_at=0 WHERE id=1');
$http = new MailGraphAdapter();
$http->responses = [['body'=>'{"access_token":"refreshed-access","expires_in":3600}']];
GraphClient::usingTransport($http, function () use ($pdo, $id): void {
    mailSame('refreshed-access', M365ConnectionTokenService::accessToken($pdo, 7, $id), 'Refresh succeeds');
});
parse_str((string)$http->requests[0]['body'], $form);
mailCheck(!isset($form['scope']), 'User refresh does not broaden scopes');
mailSame('refresh-7', $form['refresh_token'], 'Refresh uses decrypted token');
$row = M365ConnectionService::find($pdo, 7, $id);
mailSame('refresh-7', M365TokenCipher::decrypt($pdo, $row['refresh_token_cipher']), 'Omitted refresh token preserved');
mailSame('User.Read Mail.Read Mail.Send', $row['granted_scopes'], 'Omitted scopes preserved');
$before = $row['access_token_cipher'];
M365ProfileService::saveConnection($pdo, 7, ['access_token'=>'profile-only', 'scope'=>'openid User.Read'], ['id'=>'account-joerg@example.test','mail'=>'joerg@example.test','displayName'=>'Jörg Größe']);
$row = M365ConnectionService::find($pdo, 7, $id);
mailSame($before, $row['access_token_cipher'], 'Profile-only consent cannot replace mail token');
mailSame('Jörg Größe', $row['display_name'], 'Profile display name updates');
$pdo->exec('UPDATE user_m365_connections SET token_expires_at=0 WHERE id=1');
$http->responses = [['body'=>'{"error_description":"consent required"}', 'status'=>400]];
GraphClient::usingTransport($http, fn()=>mailThrows(fn()=>M365ConnectionTokenService::accessToken($pdo, 7, $id), 'consent required'));
mailSame('error', M365ConnectionService::find($pdo, 7, $id)['connection_status'], 'Refresh errors retained for reconnect');

$legacy = mailFixture();
$legacy->exec("INSERT INTO user_m365_calendar_connections (user_id,microsoft_email,access_token,refresh_token,token_expires_at,created_at,updated_at) VALUES (7,'legacy@example.test','legacy-access','legacy-refresh',9999999999,NOW(),NOW())");
M365ConnectionService::migrateLegacy($legacy, 7);
M365ConnectionService::migrateLegacy($legacy, 7);
$mailboxes = $legacy->query('SELECT * FROM user_m365_mailboxes')->fetchAll();
mailSame(1, count($mailboxes), 'Legacy migration is idempotent');
mailSame(0, (int)$mailboxes[0]['can_send'], 'Legacy calendar grants no Mail.Send');
$profile = M365ConnectionService::reconnectProfile($legacy, 7, 1);
mailCheck($profile['sync_calendar'], 'Legacy calendar remains the default');
mailCheck(M365ScopeService::has($profile['scope'], 'Calendars.ReadWrite'), 'Reconnect retains calendar scope');
$additional=mailConnection($legacy,7,M365ScopeService::standard(),'global@example.test');
$additionalProfile=M365ConnectionService::reconnectProfile($legacy,7,$additional);
mailCheck(M365ScopeService::has($additionalProfile['scope'],'Calendars.ReadWrite'),'Additional calendar keeps calendar permission on reconnect');
mailCheck(!$additionalProfile['sync_calendar'],'Additional calendar reconnect must not replace the legacy calendar connection');
mailSame(1,(int)$legacy->query('SELECT id FROM user_m365_connections WHERE user_id=7 AND is_default_calendar=1')->fetchColumn(),'Additional calendar preserved Wenzel default');
mailCheck(!M365ScopeService::has('Mail.Send.Shared', 'Mail.Send'), 'Permission names match exactly');
mailSame('User.Read Mail.Send', M365ScopeService::join(['User.Read Mail.Send','user.read']), 'Case insensitive scope deduplication');

foreach (['', 'legacy plaintext', 'Größe & Süd', 'binary'.chr(0).'token'] as $plain) {
    mailSame($plain, M365TokenCipher::decrypt($pdo, M365TokenCipher::encrypt($pdo, $plain)), 'Token round trip');
}
mailSame('old-plaintext-token', M365TokenCipher::decrypt($pdo, 'old-plaintext-token'), 'Legacy plaintext fallback');
mailSame('', M365TokenCipher::decrypt($pdo, 'v1.broken'), 'Malformed cipher rejected');
$cipher = M365TokenCipher::encrypt($pdo, 'token');
$raw = base64_decode(strtr(substr($cipher, 3), '-_', '+/'));
$raw[15] = chr(ord($raw[15]) ^ 1);
mailSame('', M365TokenCipher::decrypt($pdo, 'v1.'.rtrim(strtr(base64_encode($raw), '+/', '-_'), '=')), 'Tampered authentication tag rejected');
$GLOBALS['mail_settings']['app_url'] = '';
mailSame('https://weconnect.test/admin/leads/microsoft/callback', App\Services\M365UserOAuthConfig::redirectUri(['HTTPS'=>'on','HTTP_HOST'=>'weconnect.test']), 'User OAuth callback uses supplied request host');
mailSame('http://localhost/admin/settings/mail/oauth/callback', App\Services\M365SystemConnectionService::redirectUri([]), 'System callback fallback');
$GLOBALS['mail_settings']['app_url'] = 'https://configured.test/base/';
mailSame('https://configured.test/base/admin/leads/microsoft/callback', App\Services\M365UserOAuthConfig::redirectUri(['HTTP_HOST'=>'ignored.test']), 'Configured app URL takes precedence');
echo "m365 connection services test passed\n";
