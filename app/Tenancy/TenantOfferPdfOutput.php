<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;

/** Capture once, render without live business reads, then recheck authority and content. */
final class TenantOfferPdfOutput
{
    public function __construct(private readonly PDO $pdo,private readonly string $root) {}

    public function hasPreparedPackage(int $actor,int $tenant,int $offer,string $action): bool
    {
        (new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,$action);
        $s=$this->pdo->prepare("SELECT 1 FROM tenant_offer_approval_documents b JOIN offer_documents d ON d.id=b.document_id AND d.offer_id=b.offer_id AND d.archive_event='prepared' WHERE b.tenant_id=? AND b.offer_id=?");
        $s->execute([$tenant,$offer]);return (bool)$s->fetchColumn();
    }

    public function approved(int $actor,int $tenant,int $offer,string $action='pdf.open'): array
    {
        if(!in_array($action,['pdf.open','pdf.download'],true))throw new \InvalidArgumentException('Ungültige PDF-Aktion.');
        if($this->pdo->inTransaction())throw new \LogicException('PDF read owns transaction.');
        $this->pdo->beginTransaction();
        try{
            (new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,$action,true);
            $s=$this->pdo->prepare('SELECT b.document_id,d.archive_event FROM tenant_offer_approval_documents b JOIN offer_documents d ON d.id=b.document_id AND d.offer_id=b.offer_id WHERE b.tenant_id=? AND b.offer_id=?');$s->execute([$tenant,$offer]);$binding=$s->fetch(PDO::FETCH_ASSOC);$id=(int)($binding['document_id']??0);
            if(!$id)throw new \DomainException('Kein Freigabedokument vorhanden.');
            $binary=(new TenantOfferArchive($this->pdo,$this->root))->forWorkflow($actor,$tenant,$offer,$id,$action);
            $this->pdo->commit();return ['binary'=>$binary,'filename'=>($binding['archive_event']==='prepared'?'angebot-':'freigabe-angebot-').$offer.'.pdf'];
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }

    public function create(int $actor,int $tenant,int $offer,string $action): array
    {
        $stand=(new TenantOfferPdfPreparation($this->pdo,$this->root))->capture($actor,$tenant,$offer,$action);
        $temp=$this->root.'/storage/tmp/tenant-pdf';
        if(!is_dir($temp)&&!mkdir($temp,0700,true)&&!is_dir($temp))throw new \RuntimeException('PDF-Arbeitsverzeichnis nicht verfügbar.');
        $binary=(new TenantOfferPdfRenderer($temp))->render($stand);
        (new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,$action);
        $fingerprint=hash('sha256',json_encode($stand['content'],JSON_THROW_ON_ERROR));
        $current=(new TenantOfferPdfPreparation($this->pdo,$this->root))->capture($actor,$tenant,$offer,$action);
        if(!hash_equals($stand['sha256'],$current['sha256']))throw new PermissionConflict('Angebot oder PDF-Grundlagen während der Erstellung geändert. Bitte erneut öffnen.');
        return ['binary'=>$binary,'filename'=>'angebot-'.$offer.'.pdf','content_hash'=>$fingerprint,'stand_hash'=>$stand['sha256']];
    }
}
