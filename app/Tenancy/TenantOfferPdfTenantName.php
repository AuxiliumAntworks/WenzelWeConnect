<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use PDO;

/**
 * {mandant.name} im Mandanten-PDF (Nutzerauftrag 25.11.2026): Firmenname der Mandantenzentrale
 * des Angebotsmandanten, im Snapshot erfasst; beim Rendern keine Live-Lesezugriffe.
 */
final class TenantOfferPdfTenantName
{
    public const KEYS = ['mandant.name','mandant_name','wenzel.name','wenzel_name'];

    public function capture(PDO $pdo,int $tenant): array
    {
        if($tenant<1)throw new DomainException('Ungültiger Mandant für den Mandantennamen.');
        try{$name=trim((string)((new TenantCompanyContacts($pdo))->load($tenant)['central']['company_name']??''));}
        catch(\JsonException){$name='';} // Beschädigte Firmendaten dürfen PDFs ohne diese Variable nicht blockieren.
        return ['tenant_id'=>$tenant,'company_name'=>$name];
    }

    /** Ältere Stände ohne Erfassung liefern keinen Wert; der Platzhalter bleibt dort wie bisher nicht angeschlossen. */
    public function values(array $stand): array
    {
        $captured=$stand['tenant_name']??null;
        if(!is_array($captured))return [];
        if((int)($captured['tenant_id']??0)!==(int)($stand['tenant_id']??-1)||!is_string($captured['company_name']??null)){
            throw new DomainException('Ungültiger Mandantennamenstand.');
        }
        return array_fill_keys(self::KEYS,$captured['company_name']);
    }
}
