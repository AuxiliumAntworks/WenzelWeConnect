<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Auth\Auth;
use DomainException;
use InvalidArgumentException;
use PDO;

/** Resolve old id-only links from the record, never from an unrelated current workspace. */
final class TenantCustomerDocumentRequest
{
    public static function read(PDO $pdo,int $id,array $query): array
    {
        $actor=(int)(Auth::user()['id']??0);
        $q=$pdo->prepare('SELECT tenant_id,offer_id FROM customer_documents WHERE id=?');$q->execute([$id]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if (!$row || (int)$row['tenant_id']<1) throw new DomainException('Dokument nicht verfügbar.');
        $tenant=(int)$row['tenant_id'];$offer=(int)($row['offer_id']??0);
        if (isset($query['tenant']) && self::id($query['tenant'])!==$tenant) throw new DomainException('Falscher Dokumentmandant.');
        if (isset($query['offer_id']) && self::id($query['offer_id'],true)!==$offer) throw new DomainException('Falscher Angebotsbezug.');
        (new TenantCustomerDocumentAccess($pdo))->document($actor,$tenant,$id);
        $c=TenantCustomerRelation::documentContext($pdo,$tenant);
        return $c+['offer'=>$offer,'document'=>$id];
    }
    public static function id(mixed $value,bool $optional=false): int
    {
        if ($optional && ($value===null || $value==='' || $value===0 || $value==='0')) return 0;
        if ((!is_string($value)&&!is_int($value)) || !preg_match('/^[1-9][0-9]*$/D',(string)$value) || filter_var($value,FILTER_VALIDATE_INT)===false) throw new InvalidArgumentException('Ungültiger Dokumentbezug.');
        return (int)$value;
    }
}
