<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\TenderSubmissionConfirmationPdfService;
use DomainException;
use InvalidArgumentException;
use PDO;

/**
 * Versandbestätigung je Abgabe (Nutzerauftrag 30.11.2026, alle Mandanten).
 * Quelle ist ein bestätigter WeConnect-Versand („delivery“) oder eine manuell erfasste Abgabe ohne WeConnect-Versand
 * („submission“). Nutzerentscheidung 30.11.2026: kein Archiv – das PDF entsteht bei jedem Download neu aus den gespeicherten
 * Versand-/Abgabedaten, dem Kundenpaket bzw. dem Dokumentmanifest der Freigaberunde.
 */
final class TenantTenderSubmissionConfirmation
{
    public function __construct(private PDO $pdo,private string $root) {}

    /** Quelle der Bestätigung zur angezeigten Abgabe: der letzte bestätigte Versand dieser Abgabe, sonst die manuelle Abgabe. */
    public function sourceForSubmission(int $tenant,int $submission): array
    {
        $s=$this->pdo->prepare("SELECT id FROM tenant_tender_deliveries WHERE tenant_id=? AND submission_id=? AND status='sent' ORDER BY id DESC LIMIT 1");
        $s->execute([$tenant,$submission]);$delivery=(int)$s->fetchColumn();
        if($delivery>0)return ['type'=>'delivery','source'=>$delivery];
        return $this->submissionHasDelivery($tenant,$submission)?[]:['type'=>'submission','source'=>$submission];
    }

    /** Ob die Abgabe aus einem WeConnect-Versand stammt (dann gilt die Versandbestätigung). */
    public function submissionHasDelivery(int $tenant,int $submission): bool
    {
        $s=$this->pdo->prepare('SELECT 1 FROM tenant_tender_deliveries WHERE tenant_id=? AND submission_id=? LIMIT 1');
        $s->execute([$tenant,$submission]);
        return (bool)$s->fetchColumn();
    }

    /** @return array{name:string,bytes:string} Frisch erzeugtes PDF; nichts wird gespeichert. */
    public function render(int $actor,int $tenant,int $tender,string $type,int $source): array
    {
        if(!in_array($type,['delivery','submission'],true)||$source<1)throw new InvalidArgumentException('Ungültiger Bestätigungsbezug.');
        $data=$this->capture($actor,$tenant,$tender,$type,$source);
        return ['name'=>$data['file_name'],'bytes'=>(new TenderSubmissionConfirmationPdfService())->create($data)];
    }

    /** Liest alle Angaben in einem konsistenten Lesestand. */
    private function capture(int $actor,int $tenant,int $tender,string $type,int $source): array
    {
        $ownsTransaction=!$this->pdo->inTransaction();
        if($ownsTransaction){$this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');$this->pdo->beginTransaction();}
        try{
            $parent=(new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);
            $s=$this->pdo->prepare('SELECT t.id,t.title,t.submission_deadline,c.name AS customer_name FROM tenders t JOIN customers c ON c.id=t.customer_id WHERE t.id=? AND t.tenant_id=?');
            $s->execute([$tender,$tenant]);$row=$s->fetch(PDO::FETCH_ASSOC);
            if(!$row)throw new DomainException('Ausschreibung nicht verfügbar.');
            $data=['tenant_id'=>$tenant,'tender'=>$row,
                'created_at'=>(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Vienna')))->format('Y-m-d H:i:s')]+$this->tenantContext($tenant,$tender);
            $data+=$type==='delivery'?$this->delivery($tenant,$tender,$source,null):$this->submission($actor,$tenant,$tender,$source,$parent);
            $data['file_name']='Versandbestaetigung-Ausschreibung-'.$tender.'-'.($type==='delivery'?'V':'A').$source.'.pdf';
            if($ownsTransaction)$this->pdo->commit();
            return $data;
        }catch(\Throwable $error){if($ownsTransaction&&$this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }

    private function delivery(int $tenant,int $tender,int $id,?string $sender): array
    {
        $s=$this->pdo->prepare("SELECT d.id,d.request_key,d.recipient,d.subject,d.package_sha256,d.created_at,d.completed_at,d.reconciliation,d.recipient_contact_id,u.name AS actor_name,u.email AS actor_email,TRIM(CONCAT_WS(' ',c.first_name,c.last_name)) AS contact_name FROM tenant_tender_deliveries d LEFT JOIN users u ON u.id=d.actor_id LEFT JOIN customer_contacts c ON c.id=d.recipient_contact_id WHERE d.id=? AND d.tenant_id=? AND d.tender_id=? AND d.status='sent'");
        $s->execute([$id,$tenant,$tender]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('Für diesen Versand liegt kein bestätigter Versand vor.');
        // Gespeichertes Absenderpostfach (ab Migration 571) hat Vorrang; sonst der beim Versand übergebene Wert.
        if(\App\Core\DatabaseSchema::cachedTableExists($this->pdo,'tenant_tender_delivery_senders')){
            $q=$this->pdo->prepare('SELECT sender FROM tenant_tender_delivery_senders WHERE delivery_id=? AND tenant_id=?');$q->execute([$id,$tenant]);
            $stored=$q->fetchColumn();if(is_string($stored)&&trim($stored)!=='')$sender=$stored;
        }
        $s=$this->pdo->prepare('SELECT storage_path,expires_at,revoked_at FROM tenant_tender_public_links WHERE tenant_id=? AND tender_id=? AND request_key=?');
        $s->execute([$tenant,$tender,TenantTenderPublicLink::deliveryKey((string)$row['request_key'])]);$link=$s->fetch(PDO::FETCH_ASSOC)?:null;
        $documents=$link?$this->packageDocuments($tender,(string)$link['storage_path']):[];
        $vienna=static fn(?string $utc):?string=>$utc?(new \DateTimeImmutable($utc,new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Europe/Vienna'))->format('Y-m-d H:i:s'):null;
        return ['kind'=>'delivery','reference'=>'WeConnect E-Mail-Versand #'.(int)$row['id'],
            'contact_name'=>trim((string)$row['contact_name']),'contact_email'=>(string)$row['recipient'],
            'actor_name'=>(string)($row['actor_name']??''),'actor_email'=>(string)($row['actor_email']??''),
            'sent_at'=>(string)($row['completed_at']?:$row['created_at']),'subject'=>(string)$row['subject'],
            'sender'=>$sender!==null&&trim($sender)!==''?trim($sender):null,'reconciled'=>$row['reconciliation']==='confirmed_sent',
            'package_sha256'=>(string)$row['package_sha256'],'documents'=>$documents,'has_package'=>(bool)$link,
            'link'=>$link?['expires_at'=>$vienna((string)$link['expires_at']),'revoked_at'=>$link['revoked_at']?(string)$link['revoked_at']:null]:null];
    }

    private function submission(int $actor,int $tenant,int $tender,int $id,array $parent): array
    {
        $s=$this->pdo->prepare('SELECT s.id,s.approval_id,s.channel,s.destination,s.external_reference,s.submitted_at,s.recorded_at,s.package_sha256,u.name AS actor_name,u.email AS actor_email,a.document_manifest FROM tenant_tender_submissions s LEFT JOIN users u ON u.id=s.submitted_by LEFT JOIN tenant_tender_approvals a ON a.id=s.approval_id AND a.tenant_id=s.tenant_id AND a.tender_id=s.tender_id WHERE s.id=? AND s.tenant_id=? AND s.tender_id=?');
        $s->execute([$id,$tenant,$tender]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('Abgabe nicht verfügbar.');
        if($this->submissionHasDelivery($tenant,$id))throw new DomainException('Diese Abgabe stammt aus einem WeConnect-Versand; dafür gilt die Versandbestätigung.');
        $manifest=json_decode((string)($row['document_manifest']??'[]'),true);
        $documents=[];
        if(is_array($manifest)&&$manifest){
            $ids=array_values(array_filter(array_map(static fn($item):int=>(int)($item['document_id']??0),$manifest)));
            $sizes=[];
            if($ids){$q=$this->pdo->prepare('SELECT id,size_bytes FROM tender_documents WHERE tender_id=? AND id IN ('.implode(',',array_fill(0,count($ids),'?')).')');$q->execute([$tender,...$ids]);$sizes=$q->fetchAll(PDO::FETCH_KEY_PAIR);}
            foreach($manifest as $item)if(is_array($item))$documents[]=['name'=>(string)($item['name']??''),'version'=>(int)($item['version']??0),'size'=>isset($sizes[(int)($item['document_id']??0)])?(int)$sizes[(int)$item['document_id']]:null,'sha256'=>(string)($item['sha256']??'')];
        }
        $contacts=(new TenantTenderContacts($this->pdo))->listing($actor,$tenant,$parent);
        $names=[];$emails=[];
        // Platzhalter für nicht mehr zuordenbare Ansprechpartner (ohne E-Mail-Feld) nicht als Namen ausgeben.
        foreach($contacts as $contact){if(!array_key_exists('email',$contact))continue;$names[]=trim((string)($contact['name']??''));if(!empty($contact['email']))$emails[]=(string)$contact['email'];}
        $destination=trim((string)$row['destination']);
        return ['kind'=>'submission','reference'=>trim((string)$row['external_reference']),
            'contact_name'=>implode(', ',array_filter($names)),'contact_email'=>$row['channel']==='email'&&$destination!==''?$destination:implode(', ',array_unique($emails)),
            'actor_name'=>(string)($row['actor_name']??''),'actor_email'=>(string)($row['actor_email']??''),
            'channel'=>(string)$row['channel'],'destination'=>$destination,'sent_at'=>(string)$row['submitted_at'],'recorded_at'=>(string)$row['recorded_at'],
            'package_sha256'=>(string)$row['package_sha256'],'documents'=>$documents,'has_package'=>true,'link'=>null,'sender'=>null,'subject'=>null,'reconciled'=>false];
    }

    /** Liest Namen, Größen und SHA-256 der tatsächlich bereitgestellten Dateien aus dem archivierten Kundenpaket. */
    private function packageDocuments(int $tender,string $relative): array
    {
        if(!preg_match('~^\d{4}/\d{2}/\d+/[a-f0-9]{48}\.zip$~D',$relative))throw new DomainException('Ungültiger Paketpfad.');
        $base=realpath($this->root.'/storage/tender_public_packages');
        $path=$base===false?false:realpath($base.'/'.$relative);
        if($path===false||!str_starts_with($path,$base.'/')||!is_file($path))throw new DomainException('Das archivierte Downloadpaket dieses Versands ist nicht mehr vorhanden.');
        $zip=new \ZipArchive();
        if($zip->open($path,\ZipArchive::RDONLY)!==true)throw new DomainException('Das archivierte Downloadpaket ist nicht lesbar.');
        $known=[];
        $s=$this->pdo->prepare('SELECT w.sha256,d.original_name,d.version_no FROM tender_documents d JOIN tenant_tender_document_writes w ON w.document_id=d.id AND w.tender_id=d.tender_id WHERE d.tender_id=?');
        $s->execute([$tender]);
        foreach($s->fetchAll(PDO::FETCH_ASSOC) as $row)$known[(string)$row['sha256']]??=$row;
        $documents=[];
        try{
            if($zip->numFiles>200)throw new DomainException('Das Downloadpaket enthält zu viele Dateien.');
            for($i=0;$i<$zip->numFiles;$i++){
                $stat=$zip->statIndex($i);if(!$stat||str_ends_with((string)$stat['name'],'/'))continue;
                $stream=$zip->getStream((string)$stat['name']);if(!$stream)throw new DomainException('Paketeintrag nicht lesbar.');
                $hash=hash_init('sha256');
                try{hash_update_stream($hash,$stream);}finally{fclose($stream);}
                $sha=hash_final($hash);$match=$known[$sha]??null;
                $documents[]=['name'=>$match?(string)$match['original_name']:basename((string)$stat['name']),'version'=>$match?(int)$match['version_no']:0,'size'=>(int)$stat['size'],'sha256'=>$sha];
            }
        }finally{$zip->close();}
        return $documents;
    }

    /** Mandantenname, Design (Farben/Schrift/Logo), Ränder, Briefpapier und Link zur Ausschreibung. */
    private function tenantContext(int $tenant,int $tender): array
    {
        $s=$this->pdo->prepare('SELECT name,entry_domain FROM app_tenants WHERE id=? AND access_enabled=1');
        $s->execute([$tenant]);$company=$s->fetch(PDO::FETCH_ASSOC);
        $domain=$company?TenantDomain::normalize((string)$company['entry_domain']):'';
        if(!$domain)throw new DomainException('Für den Mandanten fehlt eine gültige Einstiegsdomain.');
        $s=$this->pdo->prepare('SELECT p.values_json own_values,b.values_json base_values FROM tenant_design_profiles p JOIN tenant_design_profiles b ON b.scope_id=0 AND b.tenant_id IS NULL WHERE p.scope_id=? AND p.tenant_id=?');
        $s->execute([$tenant,$tenant]);$design=$s->fetch(PDO::FETCH_ASSOC);
        if(!$design)throw new DomainException('Das Mandantendesign oder Grunddesign ist nicht eingerichtet.');
        $base=TenantDesignCatalog::validate(json_decode($design['base_values'],true,512,JSON_THROW_ON_ERROR),true);
        $own=TenantDesignCatalog::validate(json_decode($design['own_values'],true,512,JSON_THROW_ON_ERROR));
        $design=TenantDesignCatalog::validate(array_replace($base,$own),true);
        // Briefpapier (Nutzerentscheidung 30.11.2026): Kundendokument-Briefpapier (Seite 1) und Kundendokument-Folgeseite aus dem
        // Mandanten-Design (Grundwert/Eigener Wert); Ränder wie bei Briefen aus dem Design. Fehlt Seite 1, ohne Briefpapier.
        $letterhead=null;$following=null;$margins=null;
        $values=TenantDesignParameters::enabled()?TenantDesignParameters::effectiveValues($this->pdo,$tenant):null;
        $read=function(string $key)use($values,$tenant):?string{
            $sha=is_array($values)?($values['asset:'.$key]??null):null;
            if(!is_string($sha)||!preg_match('/^[a-f0-9]{64}$/D',$sha))return null;
            $asset=(new TenantDesignParameterAssets($this->pdo,$tenant))->read($sha);
            if($asset['mime_type']!=='application/pdf'||!str_starts_with($asset['contents'],'%PDF-')||strlen($asset['contents'])>20*1024*1024)throw new DomainException('Ungültiges Briefpapier im Mandanten-Design.');
            return $asset['contents'];
        };
        $letterhead=$read('customer_document_letterhead_pdf');
        if($letterhead!==null){
            $following=$read('customer_document_following_letterhead_pdf');
            $number=static function(string $key,float $default)use($values):float{$value=str_replace(',','.',trim((string)($values[$key]??'')));return is_numeric($value)&&(float)$value>=0&&(float)$value<=250?(float)$value:$default;};
            // Seite 1 beginnt auf Höhe des Folgeseiten-Rands (Variante B), Titel/QR stehen links neben dem Absenderblock.
            $margins=['first'=>['left'=>$number('customer_document_first_margin_left_mm',15.0),'right'=>$number('customer_document_first_margin_right_mm',15.0),
                    'top'=>$number('customer_document_following_margin_top_mm',20.0),'bottom'=>$number('customer_document_first_margin_bottom_mm',20.0)],
                'following'=>['left'=>$number('customer_document_following_margin_left_mm',15.0),'right'=>$number('customer_document_following_margin_right_mm',15.0),
                    'top'=>$number('customer_document_following_margin_top_mm',20.0),'bottom'=>$number('customer_document_following_margin_bottom_mm',20.0)]];
        }
        return ['tenant_name'=>(string)$company['name'],'design'=>$design,'letterhead'=>$letterhead,'following_letterhead'=>$following,'margins'=>$margins,
            'url'=>'https://'.$domain.'/system/tenders/show?'.http_build_query(['tenant'=>$tenant,'id'=>$tender])];
    }
}
