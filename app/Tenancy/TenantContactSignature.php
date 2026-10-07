<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Services\OfferSignatureService;
use DomainException;
use PDO;

final class TenantContactSignature
{
    public static function text(PDO $pdo,int $contact,?int $tenant=null): string
    {
        $owner=TenantContactScope::forContacts($pdo,[$contact],$tenant);
        if($owner===null)throw new DomainException('Signaturmandant fehlt.');
        $row=TenantContactScope::requireContact($pdo,$owner,$contact,false);
        if($row['tenant_signature_text']===null)throw new DomainException('Mandantensignatur wurde noch nicht übernommen.');
        $text=OfferSignatureService::preserveLines((string)$row['tenant_signature_text']);
        if(!str_contains($text,'{company.'))return $text;
        $company=(new TenantCompanyContacts($pdo))->load($owner)['central'];
        return strtr($text,['{company.name}'=>(string)$company['company_name'],'{company.phone}'=>(string)$company['phone'],'{company.email}'=>(string)$company['email']]);
    }
}
