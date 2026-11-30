<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;

/** Capture once, render without live business reads, then recheck authority and content. */
final class TenantOfferPdfOutput
{
    /** Optional current-PDF factory has the same result contract as create(). */
    public function __construct(private readonly PDO $pdo,private readonly string $root,private readonly ?\Closure $renderCurrent=null) {}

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
            $transition=new TenantOfferLegacyApprovalTransition($this->pdo);
            $snapshot=(new TenantOfferContentSnapshot($this->pdo))->capture($tenant,$offer);
            if($transition->current($tenant,$offer,$snapshot)){
                $transition->verifyPreparedBinding($actor,$tenant,$offer,$action,$snapshot,$this->root);
                $this->pdo->commit();
                $result=$this->renderCurrent?($this->renderCurrent)($actor,$tenant,$offer,$action):$this->create($actor,$tenant,$offer,$action);
                // Rendering must not hold write locks; recheck the transition after rendering.
                $this->pdo->beginTransaction();
                (new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,$action,true);
                $current=(new TenantOfferContentSnapshot($this->pdo))->capture($tenant,$offer);
                if(!$transition->matches($tenant,$offer,$current)||!hash_equals($result['content_hash'],hash('sha256',json_encode($current,JSON_THROW_ON_ERROR))))throw new PermissionConflict('Bestandsübergang während der PDF-Erstellung geändert.');
                $transition->verifyPreparedBinding($actor,$tenant,$offer,$action,$current,$this->root);
                $this->pdo->commit();
                return $result;
            }
            $s=$this->pdo->prepare('SELECT b.document_id,d.archive_event FROM tenant_offer_approval_documents b JOIN offer_documents d ON d.id=b.document_id AND d.offer_id=b.offer_id WHERE b.tenant_id=? AND b.offer_id=?');$s->execute([$tenant,$offer]);$binding=$s->fetch(PDO::FETCH_ASSOC);$id=(int)($binding['document_id']??0);
            if(!$id)throw new \DomainException('Kein Freigabedokument vorhanden.');
            $binary=(new TenantOfferArchive($this->pdo,$this->root))->forWorkflow($actor,$tenant,$offer,$id,$action);
            $this->pdo->commit();return ['binary'=>$binary,'filename'=>($binding['archive_event']==='prepared'?'ANGEBOT-':'FREIGABE-ANGEBOT-').$offer.'.pdf'];
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }

    public function create(int $actor,int $tenant,int $offer,string $action): array
    {
        [$stand,$binary]=$this->render($actor,$tenant,$offer,$action);
        $current=(new TenantOfferPdfPreparation($this->pdo,$this->root))->capture($actor,$tenant,$offer,$action);
        if(!hash_equals($stand['sha256'],$current['sha256']))throw new PermissionConflict('Angebot oder PDF-Grundlagen während der Erstellung geändert. Bitte erneut öffnen.');
        return $this->result($stand,$binary);
    }

    /**
     * Nutzerentscheidung 30.11.2026 (PDF-Laufzeit, alle Mandanten): Beim Öffnen/Download eines nicht eingefrorenen Angebots
     * prüft die Kontrolle nach dem Rendern Zugriff und gespeicherten Angebotsinhalt (wie im PDF-Stand), nicht mehr den
     * vollständigen Stand mit Design, Katalogen und Einstellungen. Freigabe-, Versand-, Status- und Archivwege nutzen
     * weiterhin create().
     */
    public function open(int $actor,int $tenant,int $offer,string $action): array
    {
        if(!in_array($action,['pdf.open','pdf.download'],true))throw new \InvalidArgumentException('Ungültige PDF-Aktion.');
        [$stand,$binary]=$this->render($actor,$tenant,$offer,$action);
        $current=(new TenantOfferContentSnapshot($this->pdo))->capture($tenant,$offer);
        $current['offer_contact_assignments']=TenantOfferPdfPreparation::pdfContactAssignments($this->pdo,$current['offer_contact_assignments']??[]);
        if(!hash_equals(hash('sha256',json_encode($stand['content'],JSON_THROW_ON_ERROR)),hash('sha256',json_encode($current,JSON_THROW_ON_ERROR))))throw new PermissionConflict('Angebot oder PDF-Grundlagen während der Erstellung geändert. Bitte erneut öffnen.');
        return $this->result($stand,$binary);
    }

    /** Erfassen, rendern, Zugriff erneut prüfen. @return array{0:array,1:string} */
    private function render(int $actor,int $tenant,int $offer,string $action): array
    {
        $stand=(new TenantOfferPdfPreparation($this->pdo,$this->root))->capture($actor,$tenant,$offer,$action);
        $temp=$this->root.'/storage/tmp/tenant-pdf';
        if(!is_dir($temp)&&!mkdir($temp,0700,true)&&!is_dir($temp))throw new \RuntimeException('PDF-Arbeitsverzeichnis nicht verfügbar.');
        $binary=(new TenantOfferPdfRenderer($temp))->render($stand);
        (new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,$action);
        return [$stand,$binary];
    }

    private function result(array $stand,string $binary): array
    {
        $fingerprint=hash('sha256',json_encode($stand['content'],JSON_THROW_ON_ERROR));
        return ['binary'=>$binary,'filename'=>\App\Services\OfferPdfAttachmentService::filename($stand['content']['offer']),'download_filename'=>\App\Services\OfferPdfAttachmentService::downloadFilename($stand['content']['offer'],(string)($stand['parties']['customer']['name']??'')),'content_hash'=>$fingerprint,'stand_hash'=>$stand['sha256']];
    }
}
