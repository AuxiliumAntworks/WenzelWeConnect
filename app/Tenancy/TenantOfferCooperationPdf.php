<?php
declare(strict_types=1);

namespace App\Tenancy;

use DomainException;
use PDO;
use RuntimeException;
use App\Services\CooperationPdfService;

/** Existing KV document from a tenant-owned, read-only offer and agreement snapshot. */
final class TenantOfferCooperationPdf
{
    private ?int $authorizedOfferId=null;
    public function __construct(private readonly PDO $pdo,private readonly string $root) {}

    public function authorizedOfferId(): ?int { return $this->authorizedOfferId; }

    /** @return array{binary:string,filename:string,offer_id:int} */
    public function create(int $actor,int $tenant,int $id,string $number=''): array
    {
        $this->authorizedOfferId=null;
        $preparation=new TenantOfferPdfPreparation($this->pdo,$this->root);
        $stand=$preparation->captureCooperation($actor,$tenant,$id,$number);
        $this->authorizedOfferId=(int)$stand['offer_id'];
        $agreement=$stand['cooperation']['agreement']??null;
        if(!is_array($agreement))throw new DomainException('Kooperationsstand fehlt.');
        if(($stand['cooperation']['tenant_code']??'')==='wenzel'){
            // The productive Wenzel document keeps its exact existing renderer and layout.
            [$filename,$binary]=CooperationPdfService::create($this->pdo,$agreement,$actor);
        }else{
            $temp=$this->root.'/storage/tmp/tenant-pdf';
            if(!is_dir($temp)&&!mkdir($temp,0700,true)&&!is_dir($temp)){
                throw new RuntimeException('PDF-Arbeitsverzeichnis nicht verfügbar.');
            }
            $binary=(new TenantOfferPdfRenderer($temp))->render($stand);
            $filename='kooperationsvereinbarung-'.preg_replace('/[^A-Za-z0-9_-]+/','-',(string)$agreement['agreement_number']).'.pdf';
        }
        if(!is_string($binary)||!str_starts_with($binary,'%PDF-')){
            throw new RuntimeException('Kooperations-PDF konnte nicht erzeugt werden.');
        }
        $current=$preparation->captureCooperation($actor,$tenant,$id,$number);
        if(!hash_equals($stand['sha256'],$current['sha256'])){
            throw new PermissionConflict('Angebot oder Kooperationsvereinbarung wurde während der PDF-Erstellung geändert. Bitte erneut öffnen.');
        }
        return ['binary'=>$binary,'filename'=>$filename,'offer_id'=>(int)$stand['offer_id']];
    }
}
