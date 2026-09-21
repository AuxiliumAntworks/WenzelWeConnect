<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Core\Env;
use RuntimeException;
final class TenantMailSecret
{
    private static function key():string
    {
        $v=(string)Env::get('TENANT_MAIL_KEY',Env::get('APP_KEY',''));
        if(str_starts_with($v,'base64:'))$v=base64_decode(substr($v,7),true)?:'';
        if(strlen($v)<32)throw new RuntimeException('TENANT_MAIL_KEY oder APP_KEY mit mindestens 32 Bytes erforderlich.');
        return hash('sha256',$v,true);
    }
    public static function encrypt(int $tenant,string $password):string
    {
        $iv=random_bytes(12);$tag='';$bytes=openssl_encrypt($password,'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,$iv,$tag,'tenant-mail:'.$tenant);
        if($bytes===false)throw new RuntimeException('Kennwort konnte nicht verschlüsselt werden.');
        return 'v1.'.base64_encode($iv.$tag.$bytes);
    }
    public static function decrypt(int $tenant,string $cipher):string
    {
        $raw=str_starts_with($cipher,'v1.')?base64_decode(substr($cipher,3),true):false;
        if($raw===false||strlen($raw)<29)throw new RuntimeException('Ungültiges verschlüsseltes Mandantenkennwort.');
        $plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),'tenant-mail:'.$tenant);
        if($plain===false)throw new RuntimeException('Mandantenkennwort konnte nicht entschlüsselt werden.');
        return $plain;
    }
}
