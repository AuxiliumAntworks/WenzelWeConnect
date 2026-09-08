<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use RuntimeException;

final class M365ConnectionTokenService
{
    public static function accessToken(PDO $pdo,int $userId,int $connectionId): string {
        $c=\App\Services\M365ConnectionService::find($pdo,$userId,$connectionId);if(!$c)throw new RuntimeException('Das ausgewählte Microsoft-Konto ist nicht verfügbar.');
        $access=\App\Services\M365TokenCipher::decrypt($pdo, (string)($c['access_token_cipher']??''));
        if($access!==''&&(int)$c['token_expires_at']>time()+60){$pdo->prepare('UPDATE user_m365_connections SET last_used_at=NOW() WHERE id=:id')->execute([':id'=>$connectionId]);return $access;}
        $refresh=\App\Services\M365TokenCipher::decrypt($pdo, (string)($c['refresh_token_cipher']??''));
        if($refresh==='')throw new RuntimeException('Das Microsoft-Konto muss erneut verbunden werden.');
        try{
            // Kein scope-Parameter beim Refresh: exakt die bereits gewährten Rechte behalten.
            $token=\App\Services\GraphClient::postForm('https://login.microsoftonline.com/'.($c['tenant_id']?:\App\Services\M365UserOAuthConfig::tenant()).'/oauth2/v2.0/token',['client_id'=>\App\Services\M365UserOAuthConfig::clientId(),'client_secret'=>\App\Services\M365UserOAuthConfig::clientSecret(),'grant_type'=>'refresh_token','refresh_token'=>$refresh]);
            $access=(string)($token['access_token']??'');if($access==='')throw new RuntimeException('Microsoft hat kein neues Access Token geliefert.');
            $newRefresh=(string)($token['refresh_token']??$refresh);$expires=time()+(int)($token['expires_in']??3600)-120;
            $pdo->prepare('UPDATE user_m365_connections SET access_token_cipher=:access,refresh_token_cipher=:refresh,token_expires_at=:expires,granted_scopes=:scopes,connection_status="connected",last_error=NULL,last_used_at=NOW(),updated_at=NOW() WHERE id=:id')->execute([':access'=>\App\Services\M365TokenCipher::encrypt($pdo, $access),':refresh'=>\App\Services\M365TokenCipher::encrypt($pdo, $newRefresh),':expires'=>$expires,':scopes'=>(string)($token['scope']??$c['granted_scopes']??''),':id'=>$connectionId]);
            return $access;
        }catch(Throwable $e){$pdo->prepare('UPDATE user_m365_connections SET connection_status="error",last_error=:error,updated_at=NOW() WHERE id=:id')->execute([':error'=>mb_substr($e->getMessage(),0,2000),':id'=>$connectionId]);throw $e;}
    }
}
