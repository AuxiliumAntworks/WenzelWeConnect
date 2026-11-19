<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;
use DomainException;

/** File append + database record in caller's transaction; caller removes new files on rollback. */
final class TenantOfferArchiveWriter
{
    private array $created=[];
    public function __construct(private readonly PDO $pdo,private readonly string $root) {}

    public function append(int $actor,int $tenant,int $offer,string $event,string $binary): int
    {
        // Nutzerauftrag 13.11.2026: "price_increase" = unveränderbarer Stand unmittelbar vor einer Preiserhöhung.
        if(!in_array($event,['approval_requested','approved','prepared','sent','price_increase'],true))throw new DomainException('Ungültiger Archivstand.');
        return $this->appendRecord($actor,$tenant,$offer,$event,$binary,false);
    }

    /** Public acceptance has no internal actor; preserve the existing customer archive filename. */
    public function appendAccepted(int $tenant,int $offer,string $binary):int
    {
        return $this->appendRecord(null,$tenant,$offer,'accepted',$binary,true);
    }

    private function appendRecord(?int $actor,int $tenant,int $offer,string $event,string $binary,bool $legacyName):int
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Archive requires transaction.');
        if(!str_starts_with($binary,'%PDF-')||strlen($binary)>64*1024*1024)throw new DomainException('Ungültiger Archivstand.');
        $s=$this->pdo->prepare('SELECT status,offer_number FROM offers WHERE tenant_id=? AND id=? FOR UPDATE');$s->execute([$tenant,$offer]);
        $row=$s->fetch(PDO::FETCH_ASSOC);if(!$row)throw new DomainException('Angebot nicht verfügbar.');
        $status=(string)$row['status'];
        if($legacyName&&$status!=='accepted')throw new DomainException('Kundenannahme fehlt.');
        $now=new \DateTimeImmutable('now',new \DateTimeZone('Europe/Vienna'));
        // Nutzerauftrag 13.11.2026: Stand vor Preiserhöhung mit Angebotsnummer am Anfang, Schema wie gesendete Angebote.
        $numbered=$legacyName||$event==='price_increase';
        $relative='storage/offer_pdf_archive/'.($numbered?$now->format('Y/m'):date('Y/m')).'/'.$offer;
        $path=realpath($this->root);if(!$path)throw new DomainException('Archivverzeichnis nicht verfügbar.');
        foreach(explode('/',$relative) as $part) {
            $path.='/'.$part;
            if(is_link($path))throw new DomainException('Archivverknüpfungen sind nicht zulässig.');
            if(!is_dir($path)&&!@mkdir($path,0750)&&!is_dir($path))throw new DomainException('Archivverzeichnis nicht verfügbar.');
        }
        $name=$event.'-'.bin2hex(random_bytes(16)).'.pdf';
        if($numbered){
            $number=preg_replace('/[^A-Za-z0-9_-]+/','-',trim((string)($row['offer_number']??('offer-'.$offer))))?:('offer-'.$offer);
            $name=$number.'_'.$event.'_'.$now->format('Y-m-d_H-i-s').'_'.substr(hash('sha256',$binary),0,12).'_'.bin2hex(random_bytes(3)).'.pdf';
        }
        $path.='/'.$name;
        $handle=@fopen($path,'xb');if(!$handle)throw new DomainException('Archivdatei konnte nicht angelegt werden.');
        $this->created[$path]=$relative.'/'.$name;
        try {
            $length=strlen($binary);$written=0;
            while($written<$length){$n=fwrite($handle,substr($binary,$written));if(!$n)throw new \RuntimeException('Archivdatei unvollständig.');$written+=$n;}
            if(!fflush($handle))throw new \RuntimeException('Archivdatei konnte nicht gesichert werden.');
        }finally{fclose($handle);}
        if(!chmod($path,0440))throw new \RuntimeException('Archivdatei konnte nicht geschützt werden.');
        $archivedAt=$legacyName?"?":"NOW()";
        $s=$this->pdo->prepare("INSERT INTO offer_documents(offer_id,document_type,file_name,file_path,mime_type,file_size,created_by,archive_event,offer_status_snapshot,sha256,archived_at,is_immutable,created_at) VALUES(?,'pdf',?,?,'application/pdf',?,?,?,?,?,$archivedAt,1,NOW())");
        $params=[$offer,$name,$relative.'/'.$name,strlen($binary),$actor,$event,$status,hash('sha256',$binary)];
        if($legacyName)$params[]=$now->format('Y-m-d H:i:s');
        $s->execute($params);
        // Audited PDO may have advanced lastInsertId with an audit record.
        $s=$this->pdo->prepare('SELECT id FROM offer_documents WHERE offer_id=? AND file_path=?');$s->execute([$offer,$relative.'/'.$name]);
        return (int)$s->fetchColumn();
    }
    public function committed(): void {$this->created=[];}
    public function rollback(): void
    {
        foreach($this->created as $path=>$relative) {
            // Commit acknowledgement can fail after commit. Never remove a referenced archive.
            try{$s=$this->pdo->prepare('SELECT COUNT(*) FROM offer_documents WHERE file_path=?');$s->execute([$relative]);if((int)$s->fetchColumn()===0)@unlink($path);}catch(\Throwable){}
        }
        $this->created=[];
    }
}
