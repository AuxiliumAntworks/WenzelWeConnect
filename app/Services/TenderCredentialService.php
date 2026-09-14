<?php

declare(strict_types=1);

namespace App\Services;

use App\Admin\Ui;
use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Core\Env;
use DateInterval;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

final class TenderCredentialService
{
    public static function portalPasswordEncrypt(string $password, ?PDO $pdo = null): string {
        if ($password === '') { return ''; }
        if (!function_exists('openssl_encrypt')) { throw new RuntimeException('OpenSSL ist für die sichere Passwortverwaltung erforderlich.'); }
        $iv=random_bytes(12); $tag='';
        $cipher=openssl_encrypt($password,'aes-256-gcm',\App\Services\CustomerAccessCipher::key($pdo ?? \App\Core\Database::pdo()),OPENSSL_RAW_DATA,$iv,$tag,'wenzel-tender-portal');
        if($cipher===false || strlen($tag)!==16){ throw new RuntimeException('Portalpasswort konnte nicht verschlüsselt werden.'); }
        return 'v1.'.base64_encode($iv.$tag.$cipher);
    }

    public static function portalPasswordDecrypt(string $payload, ?PDO $pdo = null): string {
        if($payload==='' || !str_starts_with($payload,'v1.') || !function_exists('openssl_decrypt')){ return ''; }
        $raw=base64_decode(substr($payload,3),true);
        if($raw===false || strlen($raw)<29){ return ''; }
        $iv=substr($raw,0,12); $tag=substr($raw,12,16); $cipher=substr($raw,28);
        $plain=openssl_decrypt($cipher,'aes-256-gcm',\App\Services\CustomerAccessCipher::key($pdo ?? \App\Core\Database::pdo()),OPENSSL_RAW_DATA,$iv,$tag,'wenzel-tender-portal');
        return is_string($plain)?$plain:'';
    }
}
