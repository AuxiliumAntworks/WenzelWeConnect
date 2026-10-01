<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;
use DomainException;
use InvalidArgumentException;

/** Immutable closure proof for one concrete tender result. */
final class TenantTenderArchive
{
    private const LIMIT=35*1024*1024;
    private array $createdFiles=[];

    public function __construct(private PDO $pdo,private string $root) {}

    public function allowed(int $actor,int $tenant,int $tender): bool
    {
        $filter=TenantScopeReadFilter::forUser($actor,$tenant,'tenders.archive','archive_',3);
        $s=$this->pdo->prepare('SELECT '.$filter['where']);$s->execute($filter['params']);
        if(!$s->fetchColumn())return false;
        try{(new TenantTenderWorkspace($this->pdo))->requireWrite($actor,$tenant);(new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);return true;}
        catch(DomainException){return false;}
    }

    /** Archive creation rights are deliberately not needed for later reading. */
    public function listing(int $actor,int $tenant,int $tender): array
    {
        (new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);
        $s=$this->pdo->prepare('SELECT a.id,a.result_id,a.file_name,a.size_bytes,a.sha256,a.created_at,r.outcome,r.external_reference,u.name AS created_by_name,w.withdrawn_at FROM tenant_tender_archives a JOIN tenant_tender_results r ON r.id=a.result_id AND r.tenant_id=a.tenant_id AND r.tender_id=a.tender_id LEFT JOIN tenant_tender_result_withdrawals w ON w.result_id=r.id AND w.tenant_id=r.tenant_id AND w.tender_id=r.tender_id LEFT JOIN users u ON u.id=a.created_by WHERE a.tenant_id=? AND a.tender_id=? ORDER BY a.id DESC');
        $s->execute([$tenant,$tender]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    public function create(int $actor,int $tenant,int $tender,int $resultId,string $expected,string $key): int
    {
        if($resultId<1||!preg_match('/^[a-f0-9]{64}$/D',$expected)||!preg_match('/^[a-f0-9]{32}$/D',$key))throw new InvalidArgumentException('Ungültiger Archivbezug.');
        $payload=hash('sha256',json_encode([$tender,$resultId,$expected],JSON_THROW_ON_ERROR));
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            if(!$this->allowed($actor,$tenant,$tender))throw new DomainException('Kein Recht, das Abschlussarchiv zu erstellen.');
            $workspace=new TenantTenderWorkspace($this->pdo);$parent=$workspace->find($actor,$tenant,$tender,true);
            $s=$this->pdo->prepare('SELECT id,payload_hash FROM tenant_tender_archives WHERE tenant_id=? AND created_by=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$actor,$key]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){if(!hash_equals($prior['payload_hash'],$payload))throw new PermissionConflict('Archivformular bereits anders verwendet.');$this->pdo->commit();return (int)$prior['id'];}
            if(!in_array($parent['status_code'],['won','lost'],true)||!hash_equals((new TenantTenderApproval($this->pdo,$this->root))->version($actor,$tenant,$tender),$expected))throw new PermissionConflict('Abschlussstand geändert. Bitte neu laden.');
            $s=$this->pdo->prepare('SELECT r.id,r.submission_id,r.recorded_by,r.outcome,r.external_reference,r.reason,r.note,r.decided_at,r.recorded_at,ru.name AS recorded_by_name,s.approval_id,s.submitted_by,s.channel,s.destination,s.external_reference AS submission_reference,s.note AS submission_note,s.submitted_at,s.recorded_at AS submission_recorded_at,s.package_sha256,su.name AS submitted_by_name FROM tenant_tender_results r JOIN tenant_tender_submissions s ON s.id=r.submission_id AND s.tenant_id=r.tenant_id AND s.tender_id=r.tender_id LEFT JOIN tenant_tender_result_withdrawals rw ON rw.result_id=r.id LEFT JOIN tenant_tender_submission_withdrawals sw ON sw.submission_id=s.id LEFT JOIN users ru ON ru.id=r.recorded_by LEFT JOIN users su ON su.id=s.submitted_by WHERE r.id=? AND r.tenant_id=? AND r.tender_id=? AND rw.id IS NULL AND sw.id IS NULL FOR UPDATE');
            $s->execute([$resultId,$tenant,$tender]);$result=$s->fetch(PDO::FETCH_ASSOC);
            if(!$result||(string)$result['outcome']!==(string)$parent['status_code'])throw new DomainException('Aktuelles Ausschreibungsergebnis nicht verfügbar.');
            $s=$this->pdo->prepare('SELECT id FROM tenant_tender_archives WHERE result_id=? FOR UPDATE');$s->execute([$resultId]);
            if($s->fetchColumn())throw new DomainException('Für dieses Ausschreibungsergebnis besteht bereits ein Abschlussarchiv.');
            $approvalId=(int)$result['approval_id'];$approvalService=new TenantTenderApproval($this->pdo,$this->root);
            $package=$approvalService->packageDownload($actor,$tenant,$tender,$approvalId);
            $s=$this->pdo->prepare('SELECT a.id,a.mode,a.status,a.requested_by,a.created_at,a.completed_at,u.name AS requested_by_name FROM tenant_tender_approvals a LEFT JOIN users u ON u.id=a.requested_by WHERE a.id=? AND a.tenant_id=? AND a.tender_id=?');$s->execute([$approvalId,$tenant,$tender]);$approval=$s->fetch(PDO::FETCH_ASSOC);
            if(!$approval||!in_array($approval['status'],['approved','prepared'],true))throw new DomainException('Freigabenachweis nicht verfügbar.');
            $s=$this->pdo->prepare('SELECT d.user_id,u.name,d.status,d.note,d.decided_at FROM tenant_tender_approval_decisions d LEFT JOIN users u ON u.id=d.user_id WHERE d.approval_id=? ORDER BY d.user_id');$s->execute([$approvalId]);$approval['decisions']=$s->fetchAll(PDO::FETCH_ASSOC);
            $history=(new TenantTenderCorrection($this->pdo,$this->root))->history($actor,$tenant,$tender);
            $created=new \DateTimeImmutable('now',new \DateTimeZone('Europe/Vienna'));
            $manifest=[
                'format'=>'weconnect-tender-closure/v1','created_at'=>$created->format(DATE_ATOM),
                'tenant'=>['id'=>$tenant],
                'tender'=>array_intersect_key($parent,array_flip(['id','tenant_id','customer_id','customer_contact_id','customer_contact_ids','title','description','status_code','priority_code','submission_deadline','updated_at'])),
                'approval'=>$approval,
                'submission'=>[
                    'id'=>(int)$result['submission_id'],'approval_id'=>$approvalId,'submitted_by'=>(int)$result['submitted_by'],'submitted_by_name'=>$result['submitted_by_name'],
                    'channel'=>$result['channel'],'destination'=>$result['destination'],'external_reference'=>$result['submission_reference'],'note'=>$result['submission_note'],
                    'submitted_at'=>$result['submitted_at'],'recorded_at'=>$result['submission_recorded_at'],'package_sha256'=>$result['package_sha256'],
                ],
                'result'=>[
                    'id'=>(int)$result['id'],'submission_id'=>(int)$result['submission_id'],'recorded_by'=>(int)$result['recorded_by'],'recorded_by_name'=>$result['recorded_by_name'],
                    'outcome'=>$result['outcome'],'external_reference'=>$result['external_reference'],'reason'=>$result['reason'],'note'=>$result['note'],
                    'decided_at'=>$result['decided_at'],'recorded_at'=>$result['recorded_at'],
                ],
                'correction_history'=>$history,
                'approved_package'=>['file_name'=>$package['name'],'size_bytes'=>strlen($package['bytes']),'sha256'=>hash('sha256',$package['bytes'])],
            ];
            $json=json_encode($manifest,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            $summary=$this->summary($manifest);$bytes=$this->zip($package['bytes'],$json,$summary,$approval['status']==='approved');
            $stored=$this->write($tender,$bytes);$name='ausschreibung-'.$tender.'-abschluss-'.$resultId.'.zip';
            $s=$this->pdo->prepare('INSERT INTO tenant_tender_archives(tenant_id,tender_id,approval_id,submission_id,result_id,created_by,request_key,payload_hash,storage_path,file_name,size_bytes,sha256,manifest_json,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $s->execute([$tenant,$tender,$approvalId,(int)$result['submission_id'],$resultId,$actor,$key,$payload,$stored['relative'],$name,strlen($bytes),hash('sha256',$bytes),$json,$created->format('Y-m-d H:i:s.u')]);
            $s=$this->pdo->prepare('SELECT id FROM tenant_tender_archives WHERE tenant_id=? AND created_by=? AND request_key=?');$s->execute([$tenant,$actor,$key]);$id=(int)$s->fetchColumn();
            $this->pdo->commit();$this->createdFiles=[];return $id;
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();$this->cleanup();throw $error;}
    }

    public function download(int $actor,int $tenant,int $tender,int $archive): array
    {
        if($archive<1)throw new InvalidArgumentException('Ungültiges Abschlussarchiv.');
        (new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);
        $s=$this->pdo->prepare('SELECT file_name,storage_path,size_bytes,sha256 FROM tenant_tender_archives WHERE id=? AND tenant_id=? AND tender_id=?');$s->execute([$archive,$tenant,$tender]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('Abschlussarchiv nicht verfügbar.');
        $path=$this->resolve((string)$row['storage_path']);$size=filesize($path);
        if($size===false||(int)$size!==(int)$row['size_bytes']||(int)$size<1||(int)$size>self::LIMIT)throw new PermissionConflict('Abschlussarchiv ist unvollständig oder verändert.');
        $bytes=file_get_contents($path,false,null,0,self::LIMIT+1);
        if($bytes===false||strlen($bytes)!==(int)$row['size_bytes']||!hash_equals((string)$row['sha256'],hash('sha256',$bytes))||!str_starts_with($bytes,'PK'))throw new PermissionConflict('Abschlussarchiv ist unvollständig oder verändert.');
        return ['name'=>\App\Services\UploadFilename::normalize((string)$row['file_name']),'bytes'=>$bytes];
    }

    private function zip(string $package,string $manifest,string $summary,bool $reviewed=true): string
    {
        if(!class_exists(\ZipArchive::class))throw new DomainException('ZIP-Archive sind auf diesem Server nicht verfügbar.');
        $temporary=tempnam(sys_get_temp_dir(),'tender-archive-');if($temporary===false)throw new \RuntimeException('ZIP-Zwischenspeicher nicht verfügbar.');chmod($temporary,0600);
        $zip=new \ZipArchive();$open=false;
        try{
            if($zip->open($temporary,\ZipArchive::OVERWRITE)!==true)throw new \RuntimeException('Abschlussarchiv konnte nicht angelegt werden.');$open=true;
            foreach([($reviewed?'freigegebene-unterlagen.zip':'ergebnisdokumente.zip')=>$package,'abschlussnachweis.json'=>$manifest,"abschlussnachweis.txt"=>$summary] as $name=>$bytes)if(!$zip->addFromString($name,$bytes))throw new \RuntimeException('Abschlussarchiv konnte nicht vervollständigt werden.');
            if(!$zip->close())throw new \RuntimeException('Abschlussarchiv konnte nicht abgeschlossen werden.');$open=false;
            $bytes=file_get_contents($temporary,false,null,0,self::LIMIT+1);if($bytes===false||strlen($bytes)>self::LIMIT||!str_starts_with($bytes,'PK'))throw new DomainException('Abschlussarchiv überschreitet die zulässige Größe.');return $bytes;
        }finally{if($open)$zip->close();if(is_file($temporary))unlink($temporary);}
    }

    private function summary(array $manifest): string
    {
        $result=$manifest['result'];$submission=$manifest['submission'];$approval=$manifest['approval'];$history=$manifest['correction_history'];
        $lines=['WeConnect Abschlussnachweis Ausschreibung','',
            'Ausschreibung: '.$manifest['tender']['title'].' (#'.$manifest['tender']['id'].')','Mandant-ID: '.$manifest['tenant']['id'],'Erstellt: '.$manifest['created_at'],'',
            'Freigabe: Runde #'.$approval['id'].' · '.($approval['mode']==='none'?'Keine Freigabe erforderlich':($approval['mode']==='any'?'1 von X · freigegeben':'X von X · freigegeben')),
            'Abgabe: #'.$submission['id'].' · '.$submission['channel'].' · '.$submission['destination'],'Abgabenachweis: '.$submission['external_reference'].' · '.$submission['submitted_at'],
            'Ergebnis: #'.$result['id'].' · '.($result['outcome']==='won'?'Gewonnen':'Verloren'),'Ergebnisnachweis: '.$result['external_reference'].' · '.$result['decided_at'],
            'Korrekturverlauf: '.count(array_filter($history['submissions'],static fn($row)=>!empty($row['withdrawn_at']))).' Abgaben und '.count(array_filter($history['results'],static fn($row)=>!empty($row['withdrawn_at']))).' Ergebnisse zurückgenommen.',
            'Ergebnispaket SHA-256: '.$manifest['approved_package']['sha256'],''];
        return implode("\n",$lines);
    }

    private function write(int $tender,string $bytes): array
    {
        $base=realpath($this->root);if($base===false)throw new DomainException('Archivverzeichnis nicht verfügbar.');
        $relative=date('Y/m').'/'.$tender.'/'.bin2hex(random_bytes(24)).'.zip';$path=$base;
        foreach(['storage','tender_archives',...explode('/',dirname($relative))] as $part){$path.='/'.$part;if(is_link($path))throw new DomainException('Archivverknüpfungen sind nicht zulässig.');if(!is_dir($path)&&!@mkdir($path,0700)&&!is_dir($path))throw new DomainException('Archivverzeichnis nicht verfügbar.');}
        $path.='/'.basename($relative);$handle=@fopen($path,'xb');if(!$handle)throw new DomainException('Archivdatei konnte nicht angelegt werden.');$this->createdFiles[$path]=$relative;
        try{$length=strlen($bytes);$written=0;while($written<$length){$count=fwrite($handle,substr($bytes,$written));if(!$count)throw new \RuntimeException('Archivdatei unvollständig.');$written+=$count;}if(!fflush($handle))throw new \RuntimeException('Archivdatei konnte nicht gesichert werden.');}finally{fclose($handle);}
        if(!chmod($path,0440))throw new \RuntimeException('Archivdatei konnte nicht geschützt werden.');return compact('relative','path');
    }

    private function resolve(string $relative): string
    {
        if(!preg_match('~^\d{4}/\d{2}/\d+/[a-f0-9]{48}\.zip$~D',$relative))throw new DomainException('Ungültiger Archivpfad.');
        $base=realpath($this->root.'/storage/tender_archives');if($base===false||is_link($base))throw new DomainException('Archivverzeichnis nicht verfügbar.');
        $path=$base;foreach(explode('/',$relative) as $part){$path.='/'.$part;if(is_link($path))throw new DomainException('Archivverknüpfungen sind nicht zulässig.');}
        $parent=realpath(dirname($path));if($parent===false||!str_starts_with($parent.'/',$base.'/')||!is_file($path))throw new DomainException('Archivdatei nicht verfügbar.');return $path;
    }

    private function cleanup(): void
    {
        foreach($this->createdFiles as $path=>$relative){try{$s=$this->pdo->prepare('SELECT COUNT(*) FROM tenant_tender_archives WHERE storage_path=?');$s->execute([$relative]);if(!(int)$s->fetchColumn()&&is_file($path))unlink($path);}catch(\Throwable){}}
        $this->createdFiles=[];
    }
}
