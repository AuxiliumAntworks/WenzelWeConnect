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
        return self::token($pdo,$userId,$connectionId,$c);
    }

    /** Exact account identity, without default-account selection or legacy adoption. */
    public static function pinned(PDO $pdo,int $userId,int $connectionId,string $providerTenant,string $providerUser): string {
        $st=$pdo->prepare('SELECT * FROM user_m365_connections WHERE id=? AND user_id=? AND tenant_id=? AND microsoft_user_id=? AND connection_status="connected"');
        $st->execute([$connectionId,$userId,$providerTenant,$providerUser]);$c=$st->fetch(PDO::FETCH_ASSOC);
        if(!$c)throw new RuntimeException('Das zugeordnete Microsoft-Konto ist nicht mehr verfügbar.');
        $token=self::token($pdo,$userId,$connectionId,$c);
        $st->execute([$connectionId,$userId,$providerTenant,$providerUser]);
        if(!$st->fetch())throw new RuntimeException('Das Microsoft-Konto wurde während des Zugriffs geändert.');
        return $token;
    }

    private static function token(PDO $pdo,int $userId,int $connectionId,array $c): string {
        $access=\App\Services\M365TokenCipher::decrypt($pdo, (string)($c['access_token_cipher']??''));
        if($access!==''&&(int)$c['token_expires_at']>time()+60){$pdo->prepare('UPDATE user_m365_connections SET last_used_at=NOW() WHERE id=:id AND user_id=:user AND tenant_id=:provider_tenant AND microsoft_user_id=:provider_user AND connection_status=:status')->execute([':id'=>$connectionId,':user'=>$userId,':provider_tenant'=>$c['tenant_id'],':provider_user'=>$c['microsoft_user_id'],':status'=>$c['connection_status']]);return $access;}
        $refresh=\App\Services\M365TokenCipher::decrypt($pdo, (string)($c['refresh_token_cipher']??''));
        if($refresh==='')throw new RuntimeException('Das Microsoft-Konto muss erneut verbunden werden.');
        try{
            // Kein scope-Parameter beim Refresh: exakt die bereits gewährten Rechte behalten.
            $token=\App\Services\GraphClient::postForm('https://login.microsoftonline.com/'.($c['tenant_id']?:\App\Services\M365UserOAuthConfig::tenant()).'/oauth2/v2.0/token',['client_id'=>\App\Services\M365UserOAuthConfig::clientId(),'client_secret'=>\App\Services\M365UserOAuthConfig::clientSecret(),'grant_type'=>'refresh_token','refresh_token'=>$refresh]);
            $access=(string)($token['access_token']??'');if($access==='')throw new RuntimeException('Microsoft hat kein neues Access Token geliefert.');
            $newRefresh=(string)($token['refresh_token']??$refresh);$expires=time()+(int)($token['expires_in']??3600)-120;
            $update=$pdo->prepare('UPDATE user_m365_connections SET access_token_cipher=:access,refresh_token_cipher=:refresh,token_expires_at=:expires,granted_scopes=:scopes,connection_status="connected",last_error=NULL,last_used_at=NOW(),updated_at=NOW() WHERE id=:id AND user_id=:user AND tenant_id=:provider_tenant AND microsoft_user_id=:provider_user AND connection_status=:status');
            $update->execute([':user'=>$userId,':status'=>$c['connection_status'],':provider_tenant'=>$c['tenant_id'],':provider_user'=>$c['microsoft_user_id'],':access'=>\App\Services\M365TokenCipher::encrypt($pdo, $access),':refresh'=>\App\Services\M365TokenCipher::encrypt($pdo, $newRefresh),':expires'=>$expires,':scopes'=>(string)($token['scope']??$c['granted_scopes']??''),':id'=>$connectionId]);
            if($update->rowCount()!==1)throw new RuntimeException('Das Microsoft-Konto wurde während der Erneuerung geändert.');
            return $access;
        }catch(Throwable $e){$pdo->prepare('UPDATE user_m365_connections SET connection_status="error",last_error=:error,updated_at=NOW() WHERE id=:id AND user_id=:user AND tenant_id=:provider_tenant AND microsoft_user_id=:provider_user AND connection_status=:status')->execute([':user'=>$userId,':status'=>$c['connection_status'],':error'=>mb_substr($e->getMessage(),0,2000),':id'=>$connectionId,':provider_tenant'=>$c['tenant_id'],':provider_user'=>$c['microsoft_user_id']]);throw $e;}
    }
}
