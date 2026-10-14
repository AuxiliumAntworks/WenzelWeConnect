<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use PDO;

/** Captures owned letterhead bytes and the self-contained design logo. No global branding fallback. */
final class TenantOfferPdfAssets
{
    public function __construct(private readonly PDO $pdo,private readonly string $projectRoot) {}

    public function capture(int $tenant,array $offer,array $design,bool $useLetterhead=true): array
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('PDF assets require snapshot transaction');
        if((int)$offer['tenant_id']!==$tenant||(int)$design['tenant_id']!==$tenant)throw new DomainException('Fremder PDF-Dateibezug.');
        $company=(int)$offer['offer_company_id'];
        (new TenantOfferResources($this->pdo))->require($tenant,'company',$company);
        $query=$this->pdo->prepare('SELECT letterhead_path FROM offer_companies WHERE id=?');$query->execute([$company]);
        $path=$query->fetchColumn();
        if($path===false)throw new DomainException('Firmenkonfiguration fehlt.');
        $assets=['letterhead'=>null,'design_logo'=>null];
        if($useLetterhead)$assets['letterhead']=(new \App\Services\OfferTemplateLetterheadService($this->pdo))->capture($offer,$tenant);
        if($useLetterhead&&$assets['letterhead']===null&&$path!==null&&$path!==''){
            if(!is_string($path)||!preg_match('~\Astorage/offer-company-letterheads/company-'.$company.'-offer-[0-9]{14}\.pdf\z~D',$path))throw new DomainException('Briefpapierpfad gehört nicht zur freigegebenen Firmenkonfiguration.');
            $bytes=(new TenantOfferAssetFile($this->projectRoot))->read($path,20*1024*1024);
            if(!str_starts_with($bytes,'%PDF-'))throw new DomainException('Briefpapier besitzt keine PDF-Kennung.');
            // Importability and PDF semantics must still be checked by the later renderer.
            $assets['letterhead']=$this->asset('application/pdf',$bytes)+['company_id'=>$company];
        }
        $values=TenantDesignCatalog::validate($design['values'],true);
        if($values['logo']!==''){
            if(!preg_match('~\Adata:(image/(?:png|jpeg|svg\+xml));base64,(.+)\z~D',$values['logo'],$match))throw new DomainException('Ungültiges Mandantenlogo.');
            $bytes=base64_decode($match[2],true);
            if($bytes===false)throw new DomainException('Ungültiges Mandantenlogo.');
            $assets['design_logo']=$this->asset($match[1],$bytes);
        }
        return $assets;
    }

    private function asset(string $mime,string $bytes): array
    {
        return ['mime_type'=>$mime,'size'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),'content_base64'=>base64_encode($bytes)];
    }

}
