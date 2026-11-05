<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\Audit;
use PDO;

/** Append the current accepted PDF after the customer decision has committed. */
final class TenantOfferCustomerAcceptanceArchive
{
    public function __construct(private readonly PDO $pdo,private readonly string $root,private readonly ?\Closure $render=null) {}

    public function capture(string|TenantOfferLinkGrant $token,array $server,array $receipt):int
    {
        if($this->pdo->inTransaction())throw new \LogicException('Acceptance archive owns transaction.');
        $expected=$receipt['offer']??null;$decision=(int)($receipt['action_id']??0);
        if(!is_array($expected)||$decision<=0)throw new \InvalidArgumentException('Gespeicherte Kundenentscheidung fehlt.');
        $tenant=(int)($expected['tenant_id']??0);$offer=(int)($expected['id']??0);$host=(string)($server['HTTP_HOST']??'');
        $capture=new TenantOfferPdfPreparation($this->pdo,$this->root);
        $stand=$capture->capturePublic($token,$host);
        if($stand['content']['offer']!==$expected)throw new PermissionConflict('Angebot seit der Kundenannahme geändert.');
        $this->decision($tenant,$offer,$decision);
        if($this->render){$binary=($this->render)($stand);}
        else{
            $temp=$this->root.'/storage/tmp/tenant-pdf';
            if(!is_dir($temp)&&!mkdir($temp,0700,true)&&!is_dir($temp))throw new \RuntimeException('PDF-Arbeitsverzeichnis nicht verfügbar.');
            $binary=(new TenantOfferPdfRenderer($temp))->render($stand);
        }
        if(!is_string($binary)||!str_starts_with($binary,'%PDF-'))throw new \RuntimeException('PDF konnte nicht erzeugt werden.');
        $current=$capture->capturePublic($token,$host);
        if(!hash_equals($stand['sha256'],$current['sha256']))throw new PermissionConflict('Angebot oder PDF-Grundlagen während der Archivierung geändert.');
        $writer=new TenantOfferArchiveWriter($this->pdo,$this->root);
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $this->pdo->beginTransaction();
        try{
            $row=TenantPublicOfferAccess::offer($this->pdo,$token,$host,true);
            if((int)$row['id']!==$offer||(int)$row['tenant_id']!==$tenant)throw new PermissionConflict('Kundenlink wurde neu zugeordnet.');
            $this->decision($tenant,$offer,$decision);
            $content=(new TenantOfferContentSnapshot($this->pdo))->capture($tenant,$offer);
            if($content!==$stand['content'])throw new PermissionConflict('Angebot vor dem Archivieren geändert.');
            $id=$writer->appendAccepted($tenant,$offer,$binary);
            $s=$this->pdo->prepare('SELECT file_path FROM offer_documents WHERE id=? AND offer_id=?');$s->execute([$id,$offer]);$path=$s->fetchColumn();
            if(!is_string($path)||$path==='')throw new \RuntimeException('Archivbeleg fehlt.');
            $this->pdo->commit();$writer->committed();
        }catch(\Throwable $error){
            if($this->pdo->inTransaction())$this->pdo->rollBack();
            $writer->rollback();throw $error;
        }
        Audit::log('offer.pdf.archived',null,'offer',(string)$offer,['event'=>'accepted','file'=>$path,'sha256'=>hash('sha256',$binary),'size'=>strlen($binary),'tenant_id'=>$tenant,'customer_action_id'=>$decision]);
        return $id;
    }

    private function decision(int $tenant,int $offer,int $decision):void
    {
        $s=$this->pdo->prepare("SELECT a.id FROM offer_customer_actions a JOIN offers o ON o.id=a.offer_id AND o.tenant_id=? WHERE a.id=? AND a.offer_id=? AND a.action_type='accepted' AND o.status='accepted' AND o.customer_response_status='accepted' AND NOT EXISTS(SELECT 1 FROM offer_customer_actions later WHERE later.offer_id=a.offer_id AND later.id>a.id)");
        $s->execute([$tenant,$decision,$offer]);
        if(!$s->fetchColumn())throw new PermissionConflict('Zugehörige Kundenannahme fehlt oder wurde geändert.');
    }
}
