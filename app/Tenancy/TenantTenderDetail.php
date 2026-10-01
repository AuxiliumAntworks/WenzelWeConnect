<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use App\Services\{TenderDocumentService,TenderRepository};
use PDO;
use DomainException;

/** Read-only adapter for the original detail workspace. Never loads credentials or public tokens. */
final class TenantTenderDetail
{
    public function __construct(private PDO $pdo) {}

    public function page(int $actor,int $tenant,int $id,bool $salesPotential=false): array
    {
        $workspace=new TenantTenderWorkspace($this->pdo);
        $workspace->find($actor,$tenant,$id);
        $scope=TenantScopeReadFilter::forUser($actor,$tenant,'tenders','detail_');
        $params=[':id'=>$id,':tenant'=>$tenant]+$scope['params'];
        $where=' WHERE t.id=:id AND t.tenant_id=:tenant AND '.$scope['where'];
        $fields='t.id,t.customer_id,t.title,t.description,t.status_code,t.priority_code,t.submission_deadline,t.created_at,t.category_code,t.tender_link,t.portal_username,t.price_request_mail_text,
            (COALESCE(t.portal_password_encrypted,\'\')<>\'\') AS has_portal_password,c.name AS customer_name,
            TRIM(CONCAT_WS(\' \',cc.first_name,cc.last_name)) AS customer_contact_name,pc.name AS processor_name,sc.name AS sales_name';
        if($salesPotential)$fields.=',t.expected_revenue,t.expected_revenue_period,t.closing_probability';
        $s=$this->pdo->prepare('SELECT '.$fields.' FROM tenders t JOIN customers c ON c.id=t.customer_id LEFT JOIN customer_contacts cc ON cc.id=t.customer_contact_id AND cc.customer_id=t.customer_id LEFT JOIN wenzel_contacts pc ON pc.id=t.processor_contact_id LEFT JOIN wenzel_contacts sc ON sc.id=t.sales_contact_id'.$where);
        $s->execute($params);$t=$s->fetch(PDO::FETCH_ASSOC)?:throw new DomainException('Ausschreibung nicht verfügbar.');
        $contactParent=$workspace->find($actor,$tenant,$id);
        $t['customer_contact_name']=implode(' · ',array_column((new TenantTenderContacts($this->pdo))->listing($actor,$tenant,$contactParent),'name'));
        if(!preg_match('~^https?://~i',(string)$t['tender_link']))$t['tender_link']='';
        $canDocuments=false;$documents=[];
        try{$documents=(new TenantTenderDocuments($this->pdo,dirname(__DIR__,2)))->listing($actor,$tenant,$id);$canDocuments=true;}catch(DomainException){}
        // The optional legacy history tables are read only; this page never repairs schemas or synchronizes files.
        $read=function(string $table,string $fields,string $joins='',string $order='')use($where,$params):array{
            if(!DatabaseSchema::tableExists($this->pdo,$table))return [];
            $s=$this->pdo->prepare('SELECT '.$fields.' FROM '.$table.' d JOIN tenders t ON t.id=d.tender_id '.$joins.$where.$order);
            $s->execute($params);return $s->fetchAll(PDO::FETCH_ASSOC);
        };
        $requests=$read('tender_price_requests','d.id,d.request_type,d.reference_text,d.description,d.status_code,d.internal_due_at,d.created_at,u.name AS creator_name,COALESCE(recipient.name,wc.name) AS contact_name,
            EXISTS(SELECT 1 FROM tenant_tender_request_writes rw WHERE rw.request_id=d.id AND rw.tender_id=t.id AND rw.tenant_id=t.tenant_id) AS tenant_request',
            'LEFT JOIN users u ON u.id=d.created_by LEFT JOIN users recipient ON recipient.id=d.assigned_user_id LEFT JOIN wenzel_contacts wc ON wc.id=d.assigned_contact_id',' ORDER BY d.created_at DESC,d.id DESC');
        $messages=[];$requestDocuments=[];$messageAttachments=[];$requestAttachments=[];
        // Parent tenant/scope and both request/document associations are checked in each projection.
        $s=$this->pdo->prepare('SELECT m.id,m.request_id,m.sender_user_id,m.sender_name,m.message_text,m.is_result,m.created_at FROM tender_price_request_messages m JOIN tender_price_requests r ON r.id=m.request_id JOIN tenders t ON t.id=r.tender_id'.$where.' ORDER BY m.created_at,m.id');
        $s->execute($params);foreach($s->fetchAll(PDO::FETCH_ASSOC) as $m)$messages[(int)$m['request_id']][]=$m;
        $visibleDocuments=array_column($documents,null,'id');
        if($canDocuments){
            $s=$this->pdo->prepare('SELECT rd.request_id,rd.document_id FROM tender_price_request_documents rd JOIN tender_price_requests r ON r.id=rd.request_id JOIN tenders t ON t.id=r.tender_id JOIN tender_documents d ON d.id=rd.document_id AND d.tender_id=t.id'.$where);
            $s->execute($params);foreach($s->fetchAll(PDO::FETCH_ASSOC) as $link)if(isset($visibleDocuments[$link['document_id']]))$requestDocuments[(int)$link['request_id']][]=$visibleDocuments[$link['document_id']];
            if(DatabaseSchema::tableExists($this->pdo,'tenant_tender_reply_documents')){
                $s=$this->pdo->prepare('SELECT a.message_id,a.request_id,a.document_id FROM tenant_tender_reply_documents a JOIN tender_price_request_messages m ON m.id=a.message_id AND m.request_id=a.request_id JOIN tender_price_requests r ON r.id=m.request_id JOIN tenders t ON t.id=r.tender_id AND t.id=a.tender_id AND t.tenant_id=a.tenant_id JOIN tender_documents d ON d.id=a.document_id AND d.tender_id=t.id'.$where);
                $s->execute($params);foreach($s->fetchAll(PDO::FETCH_ASSOC) as $link)if(isset($visibleDocuments[$link['document_id']])){$doc=$visibleDocuments[$link['document_id']];$messageAttachments[(int)$link['message_id']][]=$doc;$requestAttachments[(int)$link['request_id']][]=$doc;}
            }
            if(DatabaseSchema::tableExists($this->pdo,'tender_price_request_message_attachments')){
                $s=$this->pdo->prepare('SELECT a.message_id,a.request_id,a.tender_document_id FROM tender_price_request_message_attachments a JOIN tender_price_request_messages m ON m.id=a.message_id AND m.request_id=a.request_id JOIN tender_price_requests r ON r.id=m.request_id JOIN tenders t ON t.id=r.tender_id JOIN tender_documents d ON d.id=a.tender_document_id AND d.tender_id=t.id'.$where);
                $s->execute($params);foreach($s->fetchAll(PDO::FETCH_ASSOC) as $link)if(isset($visibleDocuments[$link['tender_document_id']])){$doc=$visibleDocuments[$link['tender_document_id']];$messageAttachments[(int)$link['message_id']][]=$doc;$requestAttachments[(int)$link['request_id']][]=$doc;}
            }
        }
        foreach($requests as &$r){$r['message_count']=count($messages[(int)$r['id']]??[]);}unset($r);
        $tenderNotes=$read('tender_notes','d.id,d.body_html,d.status_code,d.created_at,d.updated_at,u.name AS user_name,(SELECT GROUP_CONCAT(ni.id ORDER BY ni.id) FROM tender_note_images ni WHERE ni.note_id=d.id AND ni.tender_id=d.tender_id) AS image_ids','LEFT JOIN users u ON u.id=d.created_by',' ORDER BY d.created_at DESC,d.id DESC');
        // Preserve document references only when the separate document right grants access.
        if($canDocuments&&$tenderNotes){$links=$read('tender_notes','d.id,d.document_id');$links=array_column($links,'document_id','id');foreach($tenderNotes as &$note){$doc=$visibleDocuments[$links[$note['id']]??0]??null;$note['document_id']=$doc['id']??null;$note['document_name']=$doc['original_name']??null;}unset($note);}
        $reminderRules=$read('tender_general_reminders','d.id,d.reminder_kind,d.title,d.offset_value,d.offset_unit,d.recipient_mode,d.status_code,d.last_sent_at,d.sent_count','', ' ORDER BY d.status_code,d.reminder_kind,d.offset_unit,d.offset_value,d.id');
        $activity=$read('tender_activity_log','d.event_type,d.message,d.created_at,u.name AS user_name','LEFT JOIN users u ON u.id=d.actor_user_id',' ORDER BY d.created_at DESC,d.id DESC LIMIT 30');
        $counts=['docs'=>count($documents),'requests'=>count($requests),'open_requests'=>0,'accepted_requests'=>0,'messages'=>array_sum(array_map('count',$messages))];
        foreach($requests as $r){if(!in_array($r['status_code'],['accepted','declined','done','not_usable','cancelled','withdrawn'],true))$counts['open_requests']++;if($r['status_code']==='accepted')$counts['accepted_requests']++;}
        [$ampel,$ampelText]=TenderRepository::ampel($t,$counts);$progress=TenderRepository::progress($t,$counts);
        $documentsByGroup=TenderDocumentService::documentsByGroup($documents);
        $tenantDetail=true;$canViewTenderSalesPotential=$salesPotential;$canEditTenderSalesPotential=false;
        return compact('tenantDetail','tenant','id','t','counts','ampel','ampelText','progress','documents','documentsByGroup','requests','messages','requestDocuments','messageAttachments','requestAttachments','tenderNotes','reminderRules','activity','canDocuments','canViewTenderSalesPotential','canEditTenderSalesPotential');
    }
}
