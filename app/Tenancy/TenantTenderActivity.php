<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use PDO;

/** Chronological projection of durable process evidence; never copies or rewrites history. */
final class TenantTenderActivity
{
    public function __construct(private PDO $pdo) {}

    private static function sortTime(string $time): string
    {
        return str_pad(str_contains($time,'.')?$time:$time.'.',26,'0');
    }

    public function listing(int $actor, int $tenant, int $tender): array
    {
        (new TenantTenderWorkspace($this->pdo))->find($actor,$tenant,$tender);
        $scope=TenantScopeReadFilter::forUser($actor,$tenant,'tenders','activity_');
        $params=[':tenant'=>$tenant,':tender'=>$tender]+$scope['params'];
        // Recheck live authority in every query, including global sysadmin/account state.
        $read=function(string $table,string $fields,string $actorColumn,string $time,string $joins='',string $condition='',bool $legacy=false)use($scope,$params):array{
            if(!DatabaseSchema::tableExists($this->pdo,$table))return [];
            $sql='SELECT '.$fields.',e.'.$time.' AS created_at,u.name AS user_name FROM '.$table.' e JOIN tenders t ON t.id=e.tender_id'.($legacy?'':' AND t.tenant_id=e.tenant_id').$joins.' LEFT JOIN users u ON u.id=e.'.$actorColumn.' WHERE t.tenant_id=:tenant AND t.id=:tender AND '.$scope['where'].$condition;
            $s=$this->pdo->prepare($sql);$s->execute($params);return $s->fetchAll(PDO::FETCH_ASSOC);
        };
        $events=[];$sequence=0;
        $add=function(array $row,string $type,string $message)use(&$events,&$sequence):void{
            if(empty($row['created_at']))return;
            $events[]=['event_type'=>$type,'message'=>$message,'created_at'=>$row['created_at'],'user_name'=>$row['user_name'],'sequence'=>++$sequence];
        };
        $json=static fn(mixed $value):array=>is_string($value)?(json_decode($value,true)?:[]):[];
        $reason=static fn(array $data):string=>isset($data['reason'])&&is_string($data['reason'])&&$data['reason']!==''?' · Grund: '.$data['reason']:'';
        $coveredUploads=[];
        foreach($read('tender_activity_log','e.id,e.event_type,e.message,e.metadata_json','actor_user_id','created_at','',' ORDER BY e.id',true) as $row){
            $add($row,$row['event_type'],$row['message']);
            if($row['event_type']==='documents.uploaded'){
                $meta=$json($row['metadata_json']);
                // Only exact tenant-bound batch evidence covers individual upload records.
                if((int)($meta['tenant']??0)===$tenant)foreach($meta['document_ids']??[] as $id)$coveredUploads[(int)$id]=true;
            }
        }
        $labels=(new TenantTenderWorkspace($this->pdo))->statuses(false);
        $statusKeys=[];
        foreach($read('tenant_tender_write_audit','e.id,e.operation,e.old_data,e.new_data,e.request_key,e.actor_id','actor_id','occurred_at','',' ORDER BY e.id') as $row){
            $before=$json($row['old_data']);$after=$json($row['new_data']);
            $message=match($row['operation']){
                'create'=>'Ausschreibung erfasst',
                'edit'=>'Erfassung der Ausschreibung bearbeitet',
                'status'=>'Status geändert: '.($labels[$before['status_code']??'']??($before['status_code']??'—')).' → '.($labels[$after['status_code']??'']??($after['status_code']??'—')),
                'reopen'=>'Freigabe zurückgenommen; zur Bearbeitung geöffnet',
                'no_review'=>'Keine Freigabe nötig bestätigt',
                'new_round'=>'Weitere Kundenrunde begonnen',
                'not_offer'=>'Status geändert: Nicht angeboten',
                'resume'=>'Teilnahme wieder aufgenommen: Entwurf',
                'reminder'=>'Reminder gespeichert',
                default=>'Ausschreibung bearbeitet ('.$row['operation'].')',
            };
            $type=in_array($row['operation'],['status','not_offer','resume'],true)?'status':'tender.'.$row['operation'];
            $add($row,$type,$message.$reason($after));
            if($row['operation']==='status')$statusKeys[$row['actor_id'].':'.$row['request_key']]=true;
        }
        foreach($read('tenant_tender_document_writes','e.document_id,d.document_group,d.version_no','actor_id','occurred_at',' JOIN tender_documents d ON d.id=e.document_id AND d.tender_id=t.id',' ORDER BY e.document_id') as $row){
            if(isset($coveredUploads[(int)$row['document_id']]))continue;
            $group=['original'=>'Originaldokument','working'=>'Bearbeitungsdokument','final'=>'Ergebnisdokument','reply'=>'Antwortdokument'][$row['document_group']]??'Dokument';
            $add($row,'document.uploaded',$group.' hochgeladen (Dokument #'.$row['document_id'].', Version '.$row['version_no'].')');
        }
        foreach($read('tenant_tender_document_removals','e.document_id','actor_id','occurred_at','',' ORDER BY e.document_id') as $row)$add($row,'document.removed','Dokument #'.$row['document_id'].' entfernt');
        foreach($read('tenant_tender_request_writes','e.request_id','actor_id','occurred_at','',' ORDER BY e.request_id') as $row)$add($row,'price_request.created','Preisanfrage #'.$row['request_id'].' erfasst');
        foreach($read('tenant_tender_request_changes','e.id,e.request_id,e.operation,JSON_UNQUOTE(JSON_EXTRACT(e.after_values,\'$.reason\')) AS reason','actor_id','occurred_at','',' ORDER BY e.id') as $row){
            $action=['edit'=>'bearbeitet','cancel'=>'storniert','activate'=>'aktiviert','withdraw'=>'zurückgenommen','reply'=>'Antwort gespeichert','accept_result'=>'Antwort als Ergebnis übernommen'][$row['operation']]??$row['operation'];
            $add($row,'price_request.'.$row['operation'],'Preisanfrage #'.$row['request_id'].': '.$action.$reason($row));
        }
        foreach($read('tenant_tender_approvals','e.id,e.mode','requested_by','created_at','',' AND e.mode<>\'none\' ORDER BY e.id') as $row)$add($row,'approval.requested','Freigabe #'.$row['id'].' angefordert ('.($row['mode']==='all'?'X von X':'1 von X').')');
        if(DatabaseSchema::tableExists($this->pdo,'tenant_tender_approval_decisions')&&DatabaseSchema::tableExists($this->pdo,'tenant_tender_approvals')){
            $s=$this->pdo->prepare('SELECT a.id,d.user_id,d.status,d.decided_at AS created_at,u.name AS user_name FROM tenant_tender_approval_decisions d JOIN tenant_tender_approvals a ON a.id=d.approval_id JOIN tenders t ON t.id=a.tender_id AND t.tenant_id=a.tenant_id LEFT JOIN users u ON u.id=d.user_id WHERE t.tenant_id=:tenant AND t.id=:tender AND '.$scope['where']." AND d.status IN ('approved','rejected') AND d.decided_at IS NOT NULL ORDER BY a.id,d.user_id");
            $s->execute($params);foreach($s->fetchAll(PDO::FETCH_ASSOC) as $row)$add($row,'approval.'.$row['status'],'Freigabe #'.$row['id'].': '.($row['status']==='approved'?'zugestimmt':'abgelehnt'));
        }
        foreach($read('tenant_tender_submissions','e.id,e.channel,e.submitted_at','submitted_by','recorded_at','',' ORDER BY e.id') as $row){
            $channel=['portal'=>'Kundenportal','email'=>'E-Mail','other'=>'Sonstiger Weg'][$row['channel']]??$row['channel'];
            $add($row,'submission.recorded','Abgabe #'.$row['id'].' dokumentiert: '.$channel.' · Abgegeben am '.date('d.m.Y H:i',strtotime($row['submitted_at'])));
        }
        foreach($read('tenant_tender_submission_withdrawals','e.id,e.submission_id,e.reason','withdrawn_by','withdrawn_at','',' ORDER BY e.id') as $row)$add($row,'submission.withdrawn','Abgabe #'.$row['submission_id'].' zurückgenommen'.$reason($row));
        foreach($read('tenant_tender_results','e.id,e.outcome,e.recorded_by,e.request_key','recorded_by','recorded_at','',' ORDER BY e.id') as $row){
            if(isset($statusKeys[$row['recorded_by'].':'.$row['request_key']]))continue;
            $add($row,'result.recorded','Ausschreibungsergebnis #'.$row['id'].' dokumentiert: '.($row['outcome']==='won'?'Gewonnen':'Verloren'));
        }
        foreach($read('tenant_tender_result_withdrawals','e.id,e.result_id,e.reason','withdrawn_by','withdrawn_at','',' ORDER BY e.id') as $row)$add($row,'result.withdrawn','Ausschreibungsergebnis #'.$row['result_id'].' zurückgenommen'.$reason($row));
        foreach($read('tenant_tender_archives','e.id','created_by','created_at','',' ORDER BY e.id') as $row)$add($row,'archive.created','Abschlussarchiv #'.$row['id'].' erstellt');
        foreach($read('tenant_tender_deliveries','e.id,e.status','actor_id','created_at','',' ORDER BY e.id') as $row)$add($row,'delivery.started','E-Mail-Versand #'.$row['id'].' gestartet'.(in_array($row['status'],['sending','uncertain'],true)?' · aktueller Versandstatus ungeklärt':''));
        foreach($read('tenant_tender_deliveries','e.id,e.status','actor_id','completed_at','',' AND e.completed_at IS NOT NULL AND e.reconciled_at IS NULL ORDER BY e.id') as $row)$add($row,'delivery.'.$row['status'],'E-Mail-Versand #'.$row['id'].': '.(['sent'=>'versendet','failed'=>'fehlgeschlagen','uncertain'=>'Versandstatus ungeklärt'][$row['status']]??$row['status']));
        foreach($read('tenant_tender_deliveries','e.id,e.reconciliation,e.reconciliation_reason AS reason','reconciled_by','reconciled_at','',' AND e.reconciled_at IS NOT NULL ORDER BY e.id') as $row)$add($row,'delivery.reconciled','E-Mail-Versand #'.$row['id'].' abgeglichen: '.($row['reconciliation']==='confirmed_sent'?'Versand bestätigt':'Nichtversand bestätigt').$reason($row));
        foreach($read('tenant_tender_public_links','e.id','created_by','created_at','',' ORDER BY e.id') as $row)$add($row,'customer_link.created','Kundenlink #'.$row['id'].' erstellt');
        foreach($read('tenant_tender_public_links','e.id,e.revoke_reason AS reason','revoked_by','revoked_at','',' AND e.revoked_at IS NOT NULL ORDER BY e.id') as $row)$add($row,'customer_link.revoked','Kundenlink #'.$row['id'].' widerrufen'.$reason($row));
        usort($events,static fn(array $a,array $b):int=>strcmp(self::sortTime($b['created_at']),self::sortTime($a['created_at']))?:$b['sequence']<=>$a['sequence']);
        foreach($events as &$event)unset($event['sequence']);unset($event);
        return $events;
    }
}
