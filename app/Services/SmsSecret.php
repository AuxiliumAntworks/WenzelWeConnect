<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Env;
use RuntimeException;
final class SmsSecret
{
    private static function key():string
    {
        $key=(string)Env::get('TENANT_SMS_KEY',Env::get('APP_KEY',''));
        if(str_starts_with($key,'base64:'))$key=base64_decode(substr($key,7),true)?:'';
        if(strlen($key)<32)throw new RuntimeException('TENANT_SMS_KEY oder APP_KEY mit mindestens 32 Bytes erforderlich.');
        return hash('sha256',$key,true);
    }
    public static function encrypt(int $tenant,string $token):string
    {
        $iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($token,'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,$iv,$tag,'tenant-sms:'.$tenant);
        if($cipher===false)throw new RuntimeException('SMS-Zugang konnte nicht verschlüsselt werden.');
        return 'v1.'.base64_encode($iv.$tag.$cipher);
    }
    public static function decrypt(int $tenant,string $cipher):string
    {
        $raw=str_starts_with($cipher,'v1.')?base64_decode(substr($cipher,3),true):false;
        if($raw===false||strlen($raw)<29)throw new RuntimeException('SMS-Zugang ungültig.');
        $token=openssl_decrypt(substr($raw,28),'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),'tenant-sms:'.$tenant);
        if($token===false)throw new RuntimeException('SMS-Zugang konnte nicht entschlüsselt werden.');
        return $token;
    }
}
