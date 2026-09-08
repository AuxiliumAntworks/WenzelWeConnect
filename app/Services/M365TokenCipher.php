<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class M365TokenCipher
{
    public static function key(\PDO $pdo): string {
        return hash('sha256',\App\Services\CustomerAccessCipher::key($pdo).'|wenzel-m365-token-v1',true);
    }

    public static function encrypt(\PDO $pdo, string $plain): string {
        if($plain==='')return '';
        if(!function_exists('openssl_encrypt'))throw new RuntimeException('OpenSSL ist für Microsoft-Verbindungen erforderlich.');
        $iv=random_bytes(12);$tag='';
        $cipher=openssl_encrypt($plain,'aes-256-gcm',\App\Services\M365TokenCipher::key($pdo),OPENSSL_RAW_DATA,$iv,$tag,'wenzel-m365-token');
        if($cipher===false)throw new RuntimeException('Microsoft-Token konnte nicht verschlüsselt werden.');
        return 'v1.'.rtrim(strtr(base64_encode($iv.$tag.$cipher),'+/','-_'),'=');
    }

    public static function decrypt(\PDO $pdo, string $payload): string {
        if($payload==='')return '';
        // Rückwärtskompatibilität für während der Migration übernommene Klartextwerte.
        if(!str_starts_with($payload,'v1.'))return $payload;
        $encoded=strtr(substr($payload,3),'-_','+/');$encoded.=str_repeat('=',(4-strlen($encoded)%4)%4);$raw=base64_decode($encoded,true);
        if($raw===false||strlen($raw)<29)return '';
        $iv=substr($raw,0,12);$tag=substr($raw,12,16);$cipher=substr($raw,28);
        $plain=openssl_decrypt($cipher,'aes-256-gcm',\App\Services\M365TokenCipher::key($pdo),OPENSSL_RAW_DATA,$iv,$tag,'wenzel-m365-token');
        return is_string($plain)?$plain:'';
    }

    public static function claims(string $access): array {
        $parts=explode('.',$access);if(count($parts)<2)return [];
        $body=$parts[1];$body.=str_repeat('=',(4-strlen($body)%4)%4);
        $raw=base64_decode(strtr($body,'-_','+/'),true);$data=$raw!==false?json_decode($raw,true):null;
        return is_array($data)?$data:[];
    }
}
