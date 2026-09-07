<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use RuntimeException;

final class M365ProfileService
{
    public static function connections(PDO $pdo,int $userId): array {
        \App\Services\M365ConnectionSchemaService::ensure($pdo);
        \App\Services\M365ConnectionService::migrateLegacy($pdo,$userId);
        $st=$pdo->prepare('SELECT * FROM user_m365_connections WHERE user_id=:user_id ORDER BY connection_status="connected" DESC,is_default_calendar DESC,is_default_mail DESC,display_name,microsoft_email,id');
        $st->execute([':user_id'=>$userId]);
        return $st->fetchAll()?:[];
    }

    public static function connection(PDO $pdo,int $userId,int $connectionId=0): ?array {
        $connections=\App\Services\M365ProfileService::connections($pdo,$userId);
        if($connectionId>0){foreach($connections as $connection){if((int)$connection['id']===$connectionId)return $connection;}}
        foreach($connections as $connection){if((string)($connection['connection_status']??'')==='connected'&&!empty($connection['is_default_calendar']))return $connection;}
        foreach($connections as $connection){if((string)($connection['connection_status']??'')==='connected'&&!empty($connection['is_default_mail']))return $connection;}
        foreach($connections as $connection){if((string)($connection['connection_status']??'')==='connected')return $connection;}
        return $connections[0]??null;
    }

    public static function read(PDO $pdo,int $userId,int $connectionId=0): array {
        $connection=\App\Services\M365ProfileService::connection($pdo,$userId,$connectionId);
        if(!$connection)throw new RuntimeException('Für dieses Benutzerkonto ist noch kein Microsoft-365-Konto verbunden.');
        if((string)($connection['connection_status']??'')!=='connected')throw new RuntimeException('Die gewählte Microsoft-365-Verbindung ist nicht aktiv und muss erneuert werden.');
        $scopes=(string)($connection['granted_scopes']??'');
        if(!\App\Services\M365ScopeService::has($scopes,'User.Read'))throw new RuntimeException('Der Microsoft-Verbindung fehlt die Berechtigung User.Read.');
        $access=\App\Services\M365ConnectionTokenService::accessToken($pdo,$userId,(int)$connection['id']);
        $fields=['id','displayName','givenName','surname','jobTitle','department','companyName','mail','userPrincipalName','businessPhones','mobilePhone','faxNumber','officeLocation','streetAddress','postalCode','city','state','country','preferredLanguage','employeeId','employeeType','mySite','aboutMe'];
        $url='https://graph.microsoft.com/v1.0/me?%24select='.rawurlencode(implode(',',$fields));
        $profile=\App\Services\GraphClient::request('GET',$url,$access);
        $photoAvailable=false;$photoError='';$photo=[];
        try{$photo=\App\Services\GraphClient::request('GET','https://graph.microsoft.com/v1.0/me/photo',$access);$photoAvailable=!empty($photo['id'])||isset($photo['height'])||isset($photo['width']);}
        catch(Throwable $e){$message=$e->getMessage();if(stripos($message,'ImageNotFound')===false&&stripos($message,'photo')===false&&stripos($message,'404')===false)$photoError=$message;}
        return ['connection'=>$connection,'profile'=>$profile,'photo_available'=>$photoAvailable,'photo'=>$photo,'photo_error'=>$photoError,'loaded_at'=>date('Y-m-d H:i:s')];
    }

    public static function saveConnection(PDO $pdo,int $userId,array $token,array $me): int {
        \App\Services\M365ConnectionSchemaService::ensure($pdo);
        $access=(string)($token['access_token']??'');$claims=\App\Services\M365TokenCipher::claims($access);
        $tenant=trim((string)($claims['tid']??\App\Services\M365UserOAuthConfig::tenant()));
        $microsoftId=trim((string)($me['id']??$claims['oid']??''));
        $email=mb_strtolower(trim((string)($me['mail']??$me['userPrincipalName']??$claims['preferred_username']??'')),'UTF-8');
        if($email===''||!filter_var($email,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Microsoft hat keine gültige Konto-E-Mail-Adresse geliefert.');
        $existing=null;
        if($microsoftId!==''){$st=$pdo->prepare('SELECT * FROM user_m365_connections WHERE user_id=:user_id AND tenant_id=:tenant_id AND microsoft_user_id=:microsoft_user_id LIMIT 1');$st->execute([':user_id'=>$userId,':tenant_id'=>$tenant,':microsoft_user_id'=>$microsoftId]);$existing=$st->fetch()?:null;}
        if(!$existing){$st=$pdo->prepare('SELECT * FROM user_m365_connections WHERE user_id=:user_id AND LOWER(microsoft_email)=:email ORDER BY connection_status="connected" DESC,id LIMIT 1');$st->execute([':user_id'=>$userId,':email'=>$email]);$existing=$st->fetch()?:null;}
        if($existing){
            $hasExtendedScope=false;
            foreach(preg_split('/\s+/',trim((string)($existing['granted_scopes']??'')))?:[] as $scope){$scopeLower=mb_strtolower(trim($scope),'UTF-8');if($scopeLower===''||in_array($scopeLower,['openid','profile','email','offline_access','user.read'],true))continue;$hasExtendedScope=true;break;}
            if($hasExtendedScope){
                // Eine reine Profilfreigabe darf vorhandene Mail-/Kalender-Tokens nicht ersetzen.
                $pdo->prepare('UPDATE user_m365_connections SET microsoft_email=:email,display_name=:display_name,updated_at=NOW() WHERE id=:id AND user_id=:user_id')->execute([':email'=>$email,':display_name'=>trim((string)($me['displayName']??$email)),':id'=>(int)$existing['id'],':user_id'=>$userId]);
                return (int)$existing['id'];
            }
        }
        return \App\Services\M365ConnectionService::save($pdo,$userId,$token,$me,false);
    }

    public static function text(mixed $value): string {
        if(is_array($value)){$parts=[];foreach($value as $item){$item=trim((string)$item);if($item!=='')$parts[]=$item;}return implode(', ',$parts);}
        return trim((string)$value);
    }

    public static function address(array $profile): string {
        $line1=\App\Services\M365ProfileService::text($profile['streetAddress']??'');$line2=trim(\App\Services\M365ProfileService::text($profile['postalCode']??'').' '.\App\Services\M365ProfileService::text($profile['city']??''));$line3=\App\Services\M365ProfileService::text($profile['state']??'');$line4=\App\Services\M365ProfileService::text($profile['country']??'');
        return implode(', ',array_values(array_filter([$line1,$line2,$line3,$line4],static fn(string $v): bool=>$v!=='')));
    }
}
