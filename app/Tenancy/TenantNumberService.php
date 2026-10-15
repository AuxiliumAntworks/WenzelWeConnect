<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Services\AnnualNumberSequence;
use PDO;
use PDOException;
use DateTimeInterface;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
/** Explicit tenant required. Caller must authorize the business action before reserving. */
final class TenantNumberService
{
    public const KINDS=['offers'=>'Angebote','customers'=>'Kunden','cooperations'=>'Kooperationen'];
    public static function validate(string $prefix,string $format):array
    {
        $prefix=strtoupper(trim($prefix));$format=trim($format);
        if(!preg_match('/^[A-Z][A-Z0-9_-]{0,23}$/D',$prefix))throw new InvalidArgumentException('Präfix: 1–24 Zeichen, Beginn mit Buchstabe; Buchstaben, Ziffern, Bindestrich und Unterstrich.');
        if(strlen($format)>100||substr_count($format,'{prefix}')!==1||!str_starts_with($format,'{prefix}'))throw new InvalidArgumentException('Das Format muss mit {prefix} beginnen.');
        if(preg_match_all('/\{number(?::[1-9]|:10)?\}/',$format)!==1)throw new InvalidArgumentException('Das Format benötigt genau eine laufende Nummer, z. B. {number:5}.');
        $rest=preg_replace('/\{(?:prefix|yyyy|yy|yymm|mm|number(?::[1-9]|:10)?)\}/','',$format);
        if(!preg_match('/^[_.\/-]*$/D',$rest))throw new InvalidArgumentException('Unbekannte Variable oder ungültiges Zeichen im Nummernformat.');
        $longest=preg_replace('/\{number(?::[1-9]|:10)?\}/',str_repeat('9',12),$format);
        $longest=strtr($longest,['{prefix}'=>$prefix,'{yyyy}'=>'9999','{yy}'=>'99','{yymm}'=>'9999','{mm}'=>'99']);
        if(strlen($longest)>100)throw new InvalidArgumentException('Das Format kann Nummern mit mehr als 100 Zeichen erzeugen.');
        return [$prefix,$format];
    }
    public static function preview(string $prefix,string $format,int $next,?DateTimeInterface $date=null):string
    {
        [$prefix,$format]=self::validate($prefix,$format);$date=AnnualNumberSequence::date($date);
        if($next<1||$next>999999999999)throw new InvalidArgumentException('Nummernzähler außerhalb des zulässigen Bereichs.');
        $format=preg_replace_callback('/\{number(?::(\d+))?\}/',static fn($m)=>str_pad((string)$next,(int)($m[1]??5),'0',STR_PAD_LEFT),$format);
        $number=strtr($format,['{prefix}'=>$prefix,'{yyyy}'=>$date->format('Y'),'{yy}'=>$date->format('y'),'{yymm}'=>$date->format('ym'),'{mm}'=>$date->format('m')]);
        if(strlen($number)>100)throw new InvalidArgumentException('Die fertige Nummer darf höchstens 100 Zeichen haben.');
        return $number;
    }
    public static function reserve(PDO $pdo,int $tenant,string $kind,?DateTimeInterface $date=null):string
    {
        if(!isset(self::KINDS[$kind])||$tenant<1)throw new InvalidArgumentException('Expliziter Mandant und Nummernkreis erforderlich.');
        $own=!$pdo->inTransaction();if($own)$pdo->beginTransaction();else $pdo->exec('SAVEPOINT tenant_number_reserve');
        try {
            $s=$pdo->prepare('SELECT id FROM app_tenants WHERE id=? AND access_enabled=1 FOR UPDATE');$s->execute([$tenant]);if(!$s->fetchColumn())throw new RuntimeException('Mandant ist nicht freigeschaltet.');
            $s=$pdo->prepare('SELECT * FROM tenant_number_ranges WHERE tenant_id=? AND kind=? FOR UPDATE');$s->execute([$tenant,$kind]);$r=$s->fetch(PDO::FETCH_ASSOC);
            if(!$r)throw new RuntimeException('Nummernkreis des Mandanten ist nicht freigeschaltet.');
            [$table,$column]=match($kind){'offers'=>['offers','offer_number'],'customers'=>['customers','main_customer_number'],'cooperations'=>['cooperation_agreements','agreement_number']};
            // Fail closed if the business table is unavailable; never fall back to a global counter.
            $exists=$pdo->prepare('SELECT COUNT(*) FROM '.$table.' WHERE '.$column.'=?');
            $date=AnnualNumberSequence::date($date);
            if(AnnualNumberSequence::enabled($pdo))AnnualNumberSequence::assertFormat($kind,$r['format']);
            $next=AnnualNumberSequence::next($pdo,$tenant,$kind,(int)$r['next_value'],$date,true);$number='';
            AnnualNumberSequence::save($pdo,$tenant,$kind,$next,$date);
            for($attempt=0;$attempt<1000;$attempt++,$next++) {
                $candidate=self::preview($r['prefix'],$r['format'],$next,$date);$exists->execute([$candidate]);if((int)$exists->fetchColumn()>0)continue;
                try{$s=$pdo->prepare('INSERT INTO tenant_number_reservations(tenant_id,kind,number) VALUES(?,?,?)');$s->execute([$tenant,$kind,$candidate]);$number=$candidate;break;}
                catch(PDOException $e){if(($e->errorInfo[1]??null)!==1062)throw $e;}
            }
            if($number==='')throw new RuntimeException('Nummernkreis enthält zu viele Kollisionen; Prüfung erforderlich.');
            $s=$pdo->prepare('UPDATE tenant_number_ranges SET next_value=? WHERE tenant_id=? AND kind=?');$s->execute([$next+1,$tenant,$kind]);
            AnnualNumberSequence::save($pdo,$tenant,$kind,$next+1,$date);
            if($own)$pdo->commit();else $pdo->exec('RELEASE SAVEPOINT tenant_number_reserve');return $number;
        }catch(Throwable $e){if($own&&$pdo->inTransaction())$pdo->rollBack();elseif(!$own)$pdo->exec('ROLLBACK TO SAVEPOINT tenant_number_reserve');throw $e;}
    }
}
