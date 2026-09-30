<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\Env;
use RuntimeException;

/** Purpose- and tenant-bound encryption for Microsoft OAuth credentials. */
final class TenantMailOAuthSecret
{
    private static function key(): string
    {
        $value=(string)Env::get('TENANT_MAIL_KEY',Env::get('APP_KEY',''));
        if(str_starts_with($value,'base64:'))$value=base64_decode(substr($value,7),true)?:'';
        if(strlen($value)<32)throw new RuntimeException('TENANT_MAIL_KEY oder APP_KEY mit mindestens 32 Bytes erforderlich.');
        return hash('sha256',$value,true);
    }

    public static function encrypt(int $tenant,string $purpose,string $plain): string
    {
        if(!in_array($purpose,['client_secret','access_token','refresh_token'],true))throw new RuntimeException('Unbekannter OAuth-Geheimnistyp.');
        $iv=random_bytes(12);$tag='';
        $cipher=openssl_encrypt($plain,'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,$iv,$tag,'tenant-mail-oauth:'.$tenant.':'.$purpose);
        if($cipher===false)throw new RuntimeException('Microsoft-Zugang konnte nicht verschlüsselt werden.');
        return 'v1.'.base64_encode($iv.$tag.$cipher);
    }

    public static function decrypt(int $tenant,string $purpose,string $cipher): string
    {
        if(!in_array($purpose,['client_secret','access_token','refresh_token'],true))throw new RuntimeException('Unbekannter OAuth-Geheimnistyp.');
        $raw=str_starts_with($cipher,'v1.')?base64_decode(substr($cipher,3),true):false;
        if($raw===false||strlen($raw)<29)throw new RuntimeException('Ungültiger verschlüsselter Microsoft-Zugang.');
        $plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),'tenant-mail-oauth:'.$tenant.':'.$purpose);
        if($plain===false)throw new RuntimeException('Microsoft-Zugang konnte nicht entschlüsselt werden.');
        return $plain;
    }
}
