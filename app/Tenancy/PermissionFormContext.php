<?php
declare(strict_types=1);
namespace App\Tenancy;
use DomainException;
final class PermissionFormContext
{
    public static function sign(array $context,string $secret): array
    {
        $payload=base64_encode(json_encode($context+['expires'=>time()+3600],JSON_THROW_ON_ERROR));
        return ['context'=>$payload,'signature'=>hash_hmac('sha256',$payload,$secret)];
    }
    public static function verify(string $payload,string $signature,string $secret,int $actor): array
    {
        if (strlen($payload)>2048 || !hash_equals(hash_hmac('sha256',$payload,$secret),$signature)) {
            throw new DomainException('Formularbezug ungültig. Bitte neu laden.');
        }
        $context=json_decode(base64_decode($payload,true) ?: '',true);
        if (!is_array($context) || ($context['actor']??null)!==$actor || ($context['expires']??0)<time()) {
            throw new DomainException('Formularbezug abgelaufen. Bitte neu laden.');
        }
        return $context;
    }
}
