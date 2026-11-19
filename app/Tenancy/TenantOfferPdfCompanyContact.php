<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferContactBlockService;
use App\Services\OfferPdfCompanyGraphics;
use App\Views\OfferContactRenderer;
use DomainException;
use PDO;

/** Company contacts belong to a tenant, independently of shared offer-company resources. */
final class TenantOfferPdfCompanyContact
{
    public function capture(PDO $pdo,int $tenant,array $structure): ?array
    {
        if(!$pdo->inTransaction())throw new \LogicException('Company contact capture requires snapshot transaction');
        $needed=false;
        foreach($structure['blocks'] as $block)if(OfferContactBlockService::isCompany($block)||OfferContactBlockService::isGroup($block)){$needed=true;break;}
        if(!$needed)return null;
        if($tenant<1)throw new DomainException('Ungültiger Firmenkontakt-Mandant.');
        $query=$pdo->prepare('SELECT central_json,branches_json FROM tenant_company_contacts WHERE tenant_id=?');
        $query->execute([$tenant]);$row=$query->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('Firmenkontaktdaten für diesen Mandanten sind noch nicht eingerichtet.');
        if(strlen((string)$row['central_json'])+strlen((string)$row['branches_json'])>2097152)throw new DomainException('Firmenkontaktdaten sind zu umfangreich.');
        try{$central=json_decode($row['central_json'],true,32,JSON_THROW_ON_ERROR);$branches=json_decode($row['branches_json'],true,32,JSON_THROW_ON_ERROR);}
        catch(\JsonException $error){throw new DomainException('Ungültige Firmenkontaktdaten.',0,$error);}
        // Grafiken am Bausteinende reisen mit Inhalt und Fingerabdruck im Stand (keine späteren Live-Lesezugriffe).
        return ['tenant_id'=>$tenant]+self::validate($central,$branches)+['graphics'=>(new TenantCompanyGraphics($pdo))->forPdf($tenant)];
    }

    public function render(array $stand,array $block,array $data): string
    {
        TenantOfferPdfLayout::assertStand($stand);
        if(OfferContactBlockService::placeholderSource($block,$data)!=='company_contact')throw new DomainException('Kein Firmenkontakt-Baustein.');
        if(trim((string)($block['content']??''))!=='')throw new DomainException('Zusätzlicher Inhalt im Firmenkontakt-Platzhalter ist noch nicht angeschlossen.');
        $contact=$stand['company_contact']??null;
        if(!is_array($contact)||(int)($contact['tenant_id']??0)!==(int)$stand['tenant_id'])throw new DomainException('Erfasste Firmenkontaktdaten fehlen oder gehören zu einem anderen Mandanten.');
        $values=self::validate($contact['central']??null,$contact['branches']??null);
        return OfferContactRenderer::companyPdfHtml($values+['baseFontSize'=>TenantOfferPdfSettings::typography($stand)['base'],'graphics'=>self::graphics($stand)]);
    }

    /** Erfasste Grafiken des Stands; Stände ohne Grafiken (auch ältere) ergeben eine leere Liste. */
    public static function graphics(array $stand): array
    {
        return OfferPdfCompanyGraphics::normalize($stand['company_contact']['graphics']??null);
    }

    private static function validate(mixed $central,mixed $branches): array
    {
        if(!is_array($central)||!is_array($branches)||!array_is_list($branches)||count($branches)>100)throw new DomainException('Ungültige Firmenkontaktstruktur.');
        $central=self::row($central,['company_name','street','zip','city','country','phone','email','website','uid','company_register','court','legal_notes','certifications']);
        if($central['company_name']==='')throw new DomainException('Firmenname im Mandantenkontakt fehlt.');
        foreach($branches as &$branch)$branch=self::row($branch,['name','street','zip','city','country','phone','email']);
        unset($branch);
        return compact('central','branches');
    }

    private static function row(mixed $row,array $fields): array
    {
        if(!is_array($row)||array_diff(array_keys($row),$fields))throw new DomainException('Ungültige Firmenkontaktfelder.');
        $result=[];
        foreach($fields as $field){$value=$row[$field]??'';
            if(!is_string($value)||strlen($value)>20000||!mb_check_encoding($value,'UTF-8'))throw new DomainException('Ungültiger Firmenkontaktwert.');
            $result[$field]=trim($value);
        }
        return $result;
    }
}
