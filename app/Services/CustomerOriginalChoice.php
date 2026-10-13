<?php
declare(strict_types=1);
namespace App\Services;

/** Each checkbox binds its immutable source revision to the signed selection form. */
final class CustomerOriginalChoice
{
    public static function value(int $id,int $revision,string $request,string $secret): string
    {
        $value=$id.':'.$revision;return $value.':'.hash_hmac('sha256',$request.':'.$value,$secret);
    }
    public static function verify(mixed $values,string $request,string $secret): array
    {
        if (!is_array($values)||!$values||count($values)>20) throw new \InvalidArgumentException('Bitte 1 bis 20 Originaldokumente auswählen.');
        $revisions=[];
        foreach ($values as $value) {
            if (!is_string($value)||!preg_match('/^([1-9][0-9]*):([1-9][0-9]*):[a-f0-9]{64}$/D',$value,$m)) throw new \DomainException('Ungültige Dokumentauswahl.');
            $id=filter_var($m[1],FILTER_VALIDATE_INT);$revision=filter_var($m[2],FILTER_VALIDATE_INT);
            if (!$id||!$revision||!hash_equals(self::value($id,$revision,$request,$secret),$value)) throw new \DomainException('Die Dokumentauswahl wurde verändert. Bitte neu laden.');
            $revisions[$id]=$revision;
        }
        return $revisions;
    }
}
