<?php

namespace App\Http\Controller;

use App\Admin\Ui;
use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Services\NewsletterService;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

final class LeadController extends AbstractController
{
    public function index(): void
    {
        $this->dispatch('/system/leads');
    }

    public function calendar(): void
    {
        $this->dispatch('/system/leads/calendar');
    }

    public function create(): void
    {
        $this->dispatch('/system/leads/create');
    }

    public function edit(): void
    {
        $this->dispatch('/system/leads/edit');
    }

    public function show(): void
    {
        $this->dispatch('/system/leads/show');
    }

    public function entryCreate(): void
    {
        $this->dispatch('/system/leads/entry-create');
    }

    public function delete(): void
    {
        $this->dispatch('/system/leads/delete');
    }

    private function dispatch(string $path): void
    {
            require_login();
            try {
            $pdo=Database::pdo();
            $leadSchemaReady = \App\Services\LeadSchemaService::ensure($pdo);
            \App\Services\LeadCalendarSchemaService::ensure($pdo);
            $leadAccess = \App\Tenancy\LeadRequestContext::access($pdo);
            $leadUrl=static fn(string $url):string=>\App\Tenancy\LeadRequestContext::urlFor($url,$leadAccess);
            $leadScope = $leadAccess?->filter(false,true) ?? ['where'=>'1=1','params'=>[]];
            $leadOfferJoin = $leadAccess?->offerJoin() ?? ['sql'=>'','params'=>[]];
            $isEdit=in_array($path,['/system/leads/create','/system/leads/edit','/system/leads/entry-create','/system/leads/delete'],true);
            Auth::requirePermission($isEdit ? 'customers.edit' : 'customers.view');
            if (!$leadSchemaReady) {
                page_start('Leads – Installation erforderlich','Das Lead-Datenmodell ist auf diesem Server noch nicht vollständig installiert.');
                echo '<div class="uk-alert-danger" uk-alert><h3>Lead-Datenbankstruktur fehlt</h3><p>Bitte die mitgelieferte Migration <code>_database/migrations/095_lead_001_004.sql und 096_lead_entries.sql</code> in der produktiven Datenbank ausführen.</p><p>Der Bereich wurde abgefangen, damit kein HTTP-500-Fehler mehr entsteht.</p></div>';
                page_end(); exit;
            }
            if ($path === '/system/leads/delete') {
                csrf_check();
                $deleteLeadId=(int)($_POST['id'] ?? $_POST['lead_id'] ?? 0);
                if($deleteLeadId<1){ http_response_code(400); exit('Lead-ID fehlt.'); }
                $leadAccess?->requireRecord($deleteLeadId,false,true);
                $deleteReason=trim((string)($_POST['delete_reason'] ?? ''));
                $uid=(int)(current_user_id() ?: 0);
                $lookup=$pdo->prepare('SELECT id,subject,deleted_at FROM leads WHERE id=:id LIMIT 1');
                $lookup->execute([':id'=>$deleteLeadId]);
                $deleteLead=$lookup->fetch();
                if(!$deleteLead){ http_response_code(404); exit('Lead nicht gefunden.'); }
                if(!empty($deleteLead['deleted_at'])){ redirect(\App\Tenancy\LeadRequestContext::url('/system/leads?deleted=1&already_deleted=1')); }
                $pdo->beginTransaction();
                try{
                    $leadAccess?->requireRecord($deleteLeadId,true,true);
                    $pdo->prepare('UPDATE leads SET deleted_at=NOW(),deleted_by=:deleted_by,delete_reason=:delete_reason,updated_by=:updated_by,updated_at=NOW() WHERE id=:id AND deleted_at IS NULL')->execute([
                        ':deleted_by'=>$uid?:null,
                        ':delete_reason'=>$deleteReason!==''?$deleteReason:null,
                        ':updated_by'=>$uid?:null,
                        ':id'=>$deleteLeadId,
                    ]);
                    $entryText='Lead wurde gelöscht.'.($deleteReason!==''?"
        Grund: ".$deleteReason:'');
                    $pdo->prepare('INSERT INTO lead_entries (lead_id,user_id,entry_text,result_code,follow_up_at,created_at,updated_at) VALUES (:lead_id,:user_id,:entry_text,NULL,NULL,NOW(),NOW())')->execute([
                        ':lead_id'=>$deleteLeadId,
                        ':user_id'=>$uid?:null,
                        ':entry_text'=>$entryText,
                    ]);
                    Audit::log('lead.deleted',$uid?:null,'lead',(string)$deleteLeadId,['subject'=>(string)$deleteLead['subject'],'reason'=>$deleteReason]);
                    if($pdo->inTransaction()){$pdo->commit();}
                }catch(Throwable $e){
                    if($pdo->inTransaction())$pdo->rollBack();
                    \App\Core\ServerErrorMonitor::capture($e);http_response_code(500); exit('Lead konnte nicht gelöscht werden: '.$e->getMessage());
                }
                \App\Services\LeadFollowUpCalendarService::sync(\current_user_id(), $_SERVER, $pdo,$deleteLeadId,false);
                redirect(\App\Tenancy\LeadRequestContext::url('/system/leads?deleted=1'));
            }
            if ($path === '/system/leads/calendar') {
                $tz=new DateTimeZone('Europe/Vienna');
                $monthRaw=trim((string)($_GET['month'] ?? date('Y-m')));
                if(!preg_match('/^\d{4}-\d{2}$/',$monthRaw)) $monthRaw=date('Y-m');
                try{$monthStart=new DateTimeImmutable($monthRaw.'-01 00:00:00',$tz);}catch(Throwable $e){$monthStart=new DateTimeImmutable(date('Y-m-01').' 00:00:00',$tz);}
                $monthEnd=$monthStart->modify('first day of next month');
                $gridStart=$monthStart->modify('monday this week');
                if((int)$monthStart->format('N')===1)$gridStart=$monthStart;
                $lastDay=$monthEnd->modify('-1 day');
                $gridEnd=$lastDay->modify('sunday this week')->modify('+1 day');
                $type=trim((string)($_GET['type'] ?? ''));
                $status=trim((string)($_GET['status'] ?? ''));
                $responsible=(int)($_GET['responsible_user_id'] ?? 0);
                $where=['((l.start_at >= :from_start AND l.start_at < :to_start) OR (l.follow_up_at >= :from_follow AND l.follow_up_at < :to_follow) OR (l.start_at IS NULL AND l.follow_up_at IS NULL AND l.created_at >= :from_created AND l.created_at < :to_created))'];
                $params=[':from_start'=>$gridStart->format('Y-m-d H:i:s'),':to_start'=>$gridEnd->format('Y-m-d H:i:s'),':from_follow'=>$gridStart->format('Y-m-d H:i:s'),':to_follow'=>$gridEnd->format('Y-m-d H:i:s'),':from_created'=>$gridStart->format('Y-m-d H:i:s'),':to_created'=>$gridEnd->format('Y-m-d H:i:s')];
                if(\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'leads','deleted_at')){ $where[]='l.deleted_at IS NULL'; }
                if($type==='offer_sent'){
                    $where[]='l.source="offer_mail"';
                }elseif($type==='mail'){
                    $where[]='l.lead_type_code="mail" AND COALESCE(l.source,"")<>"offer_mail"';
                }elseif($type!==''){
                    $where[]='l.lead_type_code=:type';$params[':type']=$type;
                }
                if($status!==''){$where[]='l.status_code=:status';$params[':status']=$status;}
                if($responsible>0){$where[]='l.responsible_user_id=:responsible';$params[':responsible']=$responsible;}
                $where[]=$leadScope['where'];$params+=$leadScope['params']+$leadOfferJoin['params'];
                $sql='SELECT l.*,c.name customer_name,o.offer_number,u.name user_name FROM leads l JOIN customers c ON c.id=l.customer_id LEFT JOIN offers o ON o.id=l.offer_id'.$leadOfferJoin['sql'].' LEFT JOIN users u ON u.id=l.responsible_user_id WHERE '.implode(' AND ',$where).' ORDER BY COALESCE(l.start_at,l.follow_up_at,l.created_at) ASC,l.id ASC';
                $st=$pdo->prepare($sql);$st->execute($params);$calendarRows=$st->fetchAll();if($leadAccess)$calendarRows=array_map($leadAccess->protect(...),$calendarRows);
                $users=$pdo->query('SELECT id,name,'.\App\Services\PersonNameQueryService::columns($pdo,'users').' FROM users WHERE status="active" ORDER BY name ASC')->fetchAll();
                // Responsible filter only lists users with lead access in the request tenant (same rule as the Outlook inbox).
                if($leadAccess){$calendarAllowed=\App\Tenancy\TenantScopeReadFilter::userIds($pdo,$leadAccess->tenant,'leads');$users=array_values(array_filter($users,static fn(array $user):bool=>isset($calendarAllowed[(int)$user['id']])));}
                $byDay=[];$upcoming=[];
                foreach($calendarRows as $row){
                    $eventDates=[];
                    if(!empty($row['start_at']))$eventDates[]=['at'=>(string)$row['start_at'],'kind'=>'lead'];
                    elseif(empty($row['follow_up_at']))$eventDates[]=['at'=>(string)$row['created_at'],'kind'=>'lead'];
                    if(!empty($row['follow_up_at']) && (empty($row['start_at']) || substr((string)$row['follow_up_at'],0,16)!==substr((string)$row['start_at'],0,16)))$eventDates[]=['at'=>(string)$row['follow_up_at'],'kind'=>'followup'];
                    foreach($eventDates as $eventDate){$ts=strtotime($eventDate['at']);if($ts<=$gridStart->getTimestamp()||$ts>=$gridEnd->getTimestamp())continue;$event=$row;$event['calendar_at']=$eventDate['at'];$event['calendar_kind']=$eventDate['kind'];$event['calendar_type_code']=(string)$event['lead_type_code'];$event['calendar_type_label']=\App\Services\LeadCatalogService::typeLabel((string)$event['lead_type_code']);$event['calendar_href']='/system/leads/show?id='.(int)$event['id'];if((string)($event['source']??'')==='offer_mail'){$event['calendar_type_code']='offer_sent';$event['calendar_type_label']='Angebot gesendet';$event['subject']='Angebot '.trim((string)($event['offer_number']??'')).' gesendet';$event['calendar_href']=!empty($event['offer_id'])?'/system/offers/show?id='.(int)$event['offer_id']:'/system/leads/show?id='.(int)$event['id'];}elseif($eventDate['kind']==='followup'){$event['subject']='Wiedervorlage: '.$event['subject'];}$key=date('Y-m-d',$ts);$byDay[$key][]=$event;if($ts>=time())$upcoming[]=$event;}
                }
                $inboxParams=[':inbox_from'=>$gridStart->format('Y-m-d H:i:s'),':inbox_to'=>$gridEnd->format('Y-m-d H:i:s')];$inboxSql='SELECT i.*,u.name user_name FROM lead_outlook_inbox i LEFT JOIN users u ON u.id=i.user_id WHERE i.status="pending" AND i.start_at>=:inbox_from AND i.start_at<:inbox_to';if($responsible>0){$inboxSql.=' AND i.user_id=:inbox_user';$inboxParams[':inbox_user']=$responsible;}if($leadAccess){$inboxSql.=' AND i.tenant_id=:inbox_tenant AND i.binding_id>0 AND i.user_id=:inbox_actor';$inboxParams[':inbox_tenant']=$leadAccess->tenant;$inboxParams[':inbox_actor']=$leadAccess->actor;}$inboxSt=$pdo->prepare($inboxSql);$inboxSt->execute($inboxParams);foreach($inboxSt->fetchAll() as $ir){if($type!==''&&$type!=='outlook_pending')continue;$event=$ir;$event['calendar_at']=$ir['start_at'];$event['calendar_kind']='outlook_pending';$event['calendar_type_code']='outlook_pending';$event['calendar_type_label']='Outlook: zu bearbeiten';$event['calendar_href']='/system/leads/outlook-inbox/edit?id='.(int)$ir['id'];$event['status_code']='open';$key=date('Y-m-d',strtotime($ir['start_at']));$byDay[$key][]=$event;if(strtotime($ir['start_at'])>=time())$upcoming[]=$event;}
                foreach($byDay as &$dayEvents){usort($dayEvents,static fn($a,$b)=>strcmp((string)$a['calendar_at'],(string)$b['calendar_at']));}unset($dayEvents);
                usort($upcoming,static fn($a,$b)=>strcmp((string)$a['calendar_at'],(string)$b['calendar_at']));
                $prev=$monthStart->modify('-1 month')->format('Y-m');$next=$monthStart->modify('+1 month')->format('Y-m');
                $keep='&type='.rawurlencode($type).'&status='.rawurlencode($status).'&responsible_user_id='.$responsible;
                echo $this->render('leads/calendar', [
                    'leadAccess'=>$leadAccess, 'monthStart'=>$monthStart, 'monthRaw'=>$monthRaw,
                    'prev'=>$prev, 'next'=>$next, 'keep'=>$keep, 'type'=>$type, 'status'=>$status,
                    'responsible'=>$responsible, 'users'=>$users, 'gridStart'=>$gridStart,
                    'gridEnd'=>$gridEnd, 'byDay'=>$byDay, 'upcoming'=>$upcoming,
                    'calendarStatusOptions'=>\App\Services\LeadCatalogService::statuses($pdo),
                    'calendarStatusLabels'=>\App\Services\LeadCatalogService::statuses($pdo,false),
                ]);
                exit;
            }

            if ($path === '/system/leads') {
                $q=trim((string)($_GET['q'] ?? '')); $type=trim((string)($_GET['type'] ?? '')); $status=trim((string)($_GET['status'] ?? '')); $completion=trim((string)($_GET['completion'] ?? 'active')); $customerId=(int)($_GET['customer_id'] ?? 0); $offerId=(int)($_GET['offer_id'] ?? 0); $scope=trim((string)($_GET['scope'] ?? '')); $responsibleUserFilter=trim((string)($_GET['responsible_user_id'] ?? ''));
                if(!in_array($completion,['active','all','closed'],true)){$completion='active';}
                $leadSoftDeleteEnabled=\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'leads','deleted_at');
                $showDeleted=$leadSoftDeleteEnabled && $status==='deleted';
                if($status!=='' && $status!=='deleted'){$completion=\App\Services\LeadCatalogService::isClosed(\App\Core\Database::pdo(), $status)?'closed':'active';}
                $where=['1=1']; $params=[];
                if($leadSoftDeleteEnabled){ $where[]=$showDeleted?'l.deleted_at IS NOT NULL':'l.deleted_at IS NULL'; }
                if($scope==='mine'){ $where[]='(l.responsible_user_id=:scope_responsible_user_id OR l.created_by=:scope_created_user_id OR l.updated_by=:scope_updated_user_id)'; $scopeUid=current_user_id(); $params[':scope_responsible_user_id']=$scopeUid; $params[':scope_created_user_id']=$scopeUid; $params[':scope_updated_user_id']=$scopeUid; }
                if($q!==''){ $like='%'.$q.'%'; $leadContactSearchSql=\App\Services\LeadContactService::searchCondition($pdo,'l',':q_more_contact',':q_more_contact_email'); $where[]='(l.subject LIKE :q_subject OR l.description LIKE :q_description OR c.name LIKE :q_customer OR o.offer_number LIKE :q_offer OR CONCAT_WS(" ",cc.first_name,cc.last_name) LIKE :q_contact OR cc.email LIKE :q_contact_email'.($leadContactSearchSql!==''?' OR '.$leadContactSearchSql:'').')'; $params[':q_subject']=$like; $params[':q_description']=$like; $params[':q_customer']=$like; $params[':q_offer']=$like; $params[':q_contact']=$like; $params[':q_contact_email']=$like; if($leadContactSearchSql!==''){$params[':q_more_contact']=$like;$params[':q_more_contact_email']=$like;} }
                if($type!==''){ $where[]='l.lead_type_code=:type'; $params[':type']=$type; }
                if($responsibleUserFilter==='unassigned'){
                    $where[]='COALESCE(l.responsible_user_id,0)=0';
                }elseif(ctype_digit($responsibleUserFilter) && (int)$responsibleUserFilter>0){
                    $where[]='l.responsible_user_id=:responsible_user_id';
                    $params[':responsible_user_id']=(int)$responsibleUserFilter;
                }else{
                    $responsibleUserFilter='';
                }
                if($status!=='' && $status!=='deleted'){ $where[]='l.status_code=:status'; $params[':status']=$status; }
                elseif(!$showDeleted && $completion!=='all'){
                    $closedStatusCodes=[];
                    foreach(array_keys(\App\Services\LeadCatalogService::statuses(\App\Core\Database::pdo(), false)) as $statusCode){if(\App\Services\LeadCatalogService::isClosed(\App\Core\Database::pdo(), (string)$statusCode)){$closedStatusCodes[]=(string)$statusCode;}}
                    if($closedStatusCodes){
                        $closedStatusPlaceholders=[];
                        foreach($closedStatusCodes as $index=>$closedStatusCode){$placeholder=':closed_status_'.$index;$closedStatusPlaceholders[]=$placeholder;$params[$placeholder]=$closedStatusCode;}
                        $where[]='COALESCE(l.status_code,"") '.($completion==='closed'?'IN':'NOT IN').' ('.implode(',',$closedStatusPlaceholders).')';
                    }elseif($completion==='closed'){$where[]='1=0';}
                }
                if($customerId>0){ $where[]='l.customer_id=:customer_id'; $params[':customer_id']=$customerId; }
                if($offerId>0){ $where[]=($leadAccess?'o.id':'l.offer_id').'= :offer_id'; $params[':offer_id']=$offerId; }
                $where[]=$leadScope['where'];$params+=$leadScope['params']+$leadOfferJoin['params'];
                $countSql='SELECT COUNT(*) FROM leads l JOIN customers c ON c.id=l.customer_id LEFT JOIN offers o ON o.id=l.offer_id'.$leadOfferJoin['sql'].' LEFT JOIN users u ON u.id=l.responsible_user_id LEFT JOIN customer_contacts cc ON cc.id=l.customer_contact_id WHERE '.implode(' AND ',$where);
                $countSt=$pdo->prepare($countSql); $countSt->execute($params); $leadTotal=(int)($countSt->fetchColumn() ?: 0);
                $pagination=\App\Services\PaginationService::state($_GET, $leadTotal,25);
                $entryFollowUpJoin=' LEFT JOIN (SELECT lead_id,MIN(follow_up_at) entry_follow_up_at,COUNT(*) entry_follow_up_count FROM lead_entries WHERE follow_up_at IS NOT NULL GROUP BY lead_id) lfu ON lfu.lead_id=l.id';
                $effectiveFollowUpSql='CASE WHEN l.follow_up_at IS NULL THEN lfu.entry_follow_up_at WHEN lfu.entry_follow_up_at IS NULL THEN l.follow_up_at ELSE LEAST(l.follow_up_at,lfu.entry_follow_up_at) END';
                $listDateSql='COALESCE('.$effectiveFollowUpSql.',l.start_at,l.created_at)';
                $sql='SELECT l.*,c.name customer_name,o.offer_number,u.name user_name,CONCAT_WS(" ",cc.first_name,cc.last_name) contact_name,'.$effectiveFollowUpSql.' list_follow_up_at,(COALESCE(lfu.entry_follow_up_count,0)+CASE WHEN l.follow_up_at IS NULL THEN 0 ELSE 1 END) follow_up_count,'.$listDateSql.' list_display_at,CASE WHEN '.$effectiveFollowUpSql.' IS NOT NULL THEN "follow_up" ELSE "activity" END list_date_kind FROM leads l JOIN customers c ON c.id=l.customer_id LEFT JOIN offers o ON o.id=l.offer_id'.$leadOfferJoin['sql'].' LEFT JOIN users u ON u.id=l.responsible_user_id LEFT JOIN customer_contacts cc ON cc.id=l.customer_contact_id'.$entryFollowUpJoin.' WHERE '.implode(' AND ',$where).' ORDER BY list_display_at DESC,l.id DESC LIMIT '.(int)$pagination['per_page'].' OFFSET '.(int)$pagination['offset'];
                $st=$pdo->prepare($sql); $st->execute($params); $rows=$st->fetchAll();if($leadAccess)$rows=array_map($leadAccess->protect(...),$rows);
                $leadAdditionalContactNames=\App\Services\LeadContactService::namesForLeads($pdo,array_column($rows,'id'));
                foreach($rows as &$leadListRow){$leadListRow['additional_contact_names']=$leadAdditionalContactNames[(int)$leadListRow['id']]??[];}unset($leadListRow);
                $leadFilterFirstNameSelect=\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'users','first_name')?'first_name':'NULL AS first_name';
                $leadFilterLastNameSelect=\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'users','last_name')?'last_name':'NULL AS last_name';
                $leadFilterUsers=$pdo->query('SELECT id,name,'.$leadFilterFirstNameSelect.','.$leadFilterLastNameSelect.' FROM users')->fetchAll() ?: [];
                if($leadAccess){
                    // Fachbereich Leads (25.11.2026): only users with lead access in this tenant or responsible for one of its leads.
                    $leadFilterAllowed=\App\Tenancy\TenantScopeReadFilter::userIds($pdo,$leadAccess->tenant,'leads');
                    $leadFilterResponsible=$pdo->prepare('SELECT DISTINCT responsible_user_id FROM leads WHERE tenant_id=:tenant AND responsible_user_id IS NOT NULL');$leadFilterResponsible->execute([':tenant'=>$leadAccess->tenant]);
                    $leadFilterAllowed+=array_fill_keys(array_map('intval',$leadFilterResponsible->fetchAll(\PDO::FETCH_COLUMN)),true);
                    $leadFilterUsers=array_values(array_filter($leadFilterUsers,static fn(array $u):bool=>isset($leadFilterAllowed[(int)$u['id']])));
                }
                foreach($leadFilterUsers as &$leadFilterUser){$leadFilterUser['display_name']=wenzel_user_last_first_label($leadFilterUser);}unset($leadFilterUser);
                usort($leadFilterUsers,static fn(array $a,array $b):int=>strnatcasecmp((string)$a['display_name'],(string)$b['display_name']));
                echo $this->render('leads/index', [
                    'leadAccess' => $leadAccess,
                    'pageTitle' => $scope === 'mine' ? 'Meine Leads' : 'Alle Leads',
                    'pageSubtitle' => $scope === 'mine'
                        ? 'Auf den angemeldeten Benutzer gefilterte Leads.'
                        : 'Kundenbezogene Telefonate, Termine und Mails zentral erfassen.',
                    'query' => $q,
                    'type' => $type,
                    'status' => $status,
                    'completion' => $completion,
                    'responsibleUserFilter' => $responsibleUserFilter,
                    'leadFilterUsers' => $leadFilterUsers,
                    'scope' => $scope,
                    'offerId' => $offerId,
                    'leadTotal' => $leadTotal,
                    'softDeleteEnabled' => $leadSoftDeleteEnabled,
                    'showDeleted' => $showDeleted,
                    'pagination' => $pagination,
                    'rows' => $rows,
                    'leadStatusOptions' => \App\Services\LeadCatalogService::statuses($pdo),
                    'leadStatusLabels' => \App\Services\LeadCatalogService::statuses($pdo, false),
                ]);
                exit;
            }
            $leadId=(int)($_GET['id'] ?? $_POST['id'] ?? 0);
            $leadReturnTo=$leadUrl(\App\Services\AdminFilterMemoryService::returnUrl($_SESSION, $_POST['return_to'] ?? $_GET['return_to'] ?? '', ['/system/leads'], '/system/leads'));
            $lead=null; if($leadId){
                $leadAddressJoinEnabled=\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'leads','customer_address_id')&&\App\Core\DatabaseSchema::cachedTableExists($pdo,'customer_addresses');
                $leadAddressSelect=$leadAddressJoinEnabled?',ca.label lead_address_label,ca.name lead_address_name,ca.street lead_address_street,ca.zip lead_address_zip,ca.city lead_address_city,ca.country_code lead_address_country_code':'';
                $leadAddressJoin=$leadAddressJoinEnabled?' LEFT JOIN customer_addresses ca ON ca.id=l.customer_address_id AND ca.customer_id=l.customer_id':'';
                $leadTenderColumnEnabled=\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'leads','tender_id')&&\App\Core\DatabaseSchema::cachedTableExists($pdo,'tenders');
                $leadTenderSelect=$leadTenderColumnEnabled?',t.title tender_title,t.status_code tender_status_code,t.submission_deadline tender_submission_deadline':',NULL tender_title,NULL tender_status_code,NULL tender_submission_deadline';
                $leadTenderJoin=$leadTenderColumnEnabled?' LEFT JOIN tenders t ON t.id=l.tender_id':'';
                $st=$pdo->prepare('SELECT l.*,COALESCE(c.name,"Öffentliche Anfrage / Kunde fehlt") customer_name,c.main_customer_number,c.street customer_street,c.zip customer_zip,c.city customer_city,c.country_code customer_country_code,c.email customer_email,c.phone customer_phone,o.offer_number'.$leadTenderSelect.',u.name user_name,u.email user_email,cc.id contact_id,cc.salutation contact_salutation,cc.title contact_title,cc.first_name contact_first_name,cc.last_name contact_last_name,cc.position contact_position,cc.department contact_department,TRIM(CONCAT_WS(" ",NULLIF(cc.title,""),NULLIF(cc.first_name,""),NULLIF(cc.last_name,""))) contact_name,cc.email contact_email,cc.phone contact_phone,cc.mobile contact_mobile'.$leadAddressSelect.' FROM leads l LEFT JOIN customers c ON c.id=l.customer_id LEFT JOIN offers o ON o.id=l.offer_id'.$leadOfferJoin['sql'].''.$leadTenderJoin.' LEFT JOIN users u ON u.id=l.responsible_user_id LEFT JOIN customer_contacts cc ON cc.id=l.customer_contact_id'.$leadAddressJoin.' WHERE l.id=:id AND '.$leadScope['where'].' LIMIT 1');$st->execute([':id'=>$leadId]+$leadScope['params']+$leadOfferJoin['params']);$lead=$st->fetch();if($lead&&$leadAccess)$lead=$leadAccess->protect($lead); if(!$lead){
                // Reparatur für alte Outlook-Übernahmen: Durch lastInsertId()/Audit-Wrapper konnte converted_lead_id auf eine Nicht-Lead-ID zeigen.
                try{
                    if(\App\Core\DatabaseSchema::cachedTableExists($pdo,'lead_outlook_inbox')){
                        $actualLeadId=\App\Services\LeadOutlookLegacyLinkRepairService::resolve($pdo,$leadId,$leadAccess);
                        if($actualLeadId>0)redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$actualLeadId.'&saved=1&link_fixed=1'));
                    }
                }catch(Throwable $ignored){}
                http_response_code(404);exit('Lead nicht gefunden.');}}
            // v589: Verlaufseinträge werden bevorzugt direkt über die bestehende
            // Lead-Detailroute gespeichert. Dadurch kann kein Webserver-Rewrite einen
            // POST auf einen separaten Endpunkt umleiten oder verwerfen.
            $notificationBefore = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $leadId > 0)
                ? \App\Services\LeadChangeSnapshotService::snapshot($pdo, $leadId) : null;
            $postedLeadAction=(string)($_POST['lead_action'] ?? '');
            $isMasterDataUpdateRequest =
                (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') &&
                $path === '/system/leads/show' &&
                $postedLeadAction === 'update_master_data';
            if($isMasterDataUpdateRequest){
                Auth::requirePermission('customers.edit');
                csrf_check();
                if($leadId<1 || !$lead){http_response_code(404);exit('Lead nicht gefunden.');}
                if(!empty($lead['deleted_at']) || (string)($lead['source']??'')==='offer_mail'){http_response_code(403);exit('Diese Lead-Stammdaten dürfen nicht bearbeitet werden.');}
                $failMaster=static function(string $message) use($leadId):void{redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&master_error='.urlencode($message).'#lead-tab-details'));};
                try { $salesPotentialValues=\App\Services\LeadSalesPotentialService::fromPost($pdo,$_POST); $reportOptions=\App\Services\LeadReportOptionsService::fromPost($pdo,$_POST); }
                catch(\DomainException $error){http_response_code(422);echo $this->render('leads/sales-potential-error',['message'=>$error->getMessage()]);return;}

                $dt=static function($value):?string{$value=trim((string)$value);if($value==='')return null;$normalized=str_replace('T',' ',$value);return $normalized.(strlen($normalized)===16?':00':'');};
                $customerId=max(0,(int)($_POST['customer_id']??0));$customerAddressColumnEnabled=\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'leads','customer_address_id');$customerAddressId=$customerAddressColumnEnabled?max(0,(int)($_POST['customer_address_id']??0)):0;$contactId=max(0,(int)($_POST['customer_contact_id']??0));$offerId=max(0,(int)($_POST['offer_id']??0));$tenderId=$leadTenderColumnEnabled?max(0,(int)($_POST['tender_id']??0)):0;$responsibleUserId=max(0,(int)($_POST['responsible_user_id']??0));
                $type=trim((string)($_POST['lead_type_code']??'phone'));$status=trim((string)($_POST['status_code']??'open'));$subject=trim((string)($_POST['subject']??''));$description=trim((string)($_POST['description']??''));$resultText=trim((string)($_POST['result_text']??''));
                $startAt=$dt($_POST['start_at']??'');$endAt=$dt($_POST['end_at']??'');$followUpAt=$dt($_POST['follow_up_at']??'');$isTeamsMeeting=($type==='appointment'&&!empty($_POST['is_teams_meeting']))?1:0;$location=trim((string)($_POST['location']??''));if($isTeamsMeeting)$location='Microsoft Teams';
                $masterContactsPosted=\App\Services\LeadContactService::posted($_POST);$masterAdditionalContactIds=[];
                if($masterContactsPosted){
                    try{[$contactId,$masterAdditionalContactIds]=\App\Services\LeadContactService::normalize($contactId,\App\Services\LeadContactService::postedIds($_POST));}
                    catch(\DomainException $contactError){$failMaster($contactError->getMessage());}
                    try{\App\Services\LeadContactService::validate($pdo,$customerId,$masterAdditionalContactIds);}
                    catch(\DomainException $contactError){$failMaster($contactError->getMessage());}
                }
                if($customerId<1)$failMaster('Bitte ein Unternehmen auswählen.');
                if($subject==='')$failMaster('Bitte einen Betreff eintragen.');
                if(!array_key_exists($type,\App\Services\LeadCatalogService::types()))$failMaster('Die ausgewählte Leadart ist ungültig.');
                if(!array_key_exists($status,\App\Services\LeadCatalogService::statuses(\App\Core\Database::pdo())))$failMaster('Der ausgewählte Status ist ungültig.');
                if($type==='appointment'&&!$isTeamsMeeting&&$location==='')$failMaster('Bitte für den Termin einen Ort auswählen oder Microsoft Teams aktivieren.');
                if($startAt!==null&&$endAt!==null&&strtotime($endAt)<strtotime($startAt))$failMaster('Das Terminende darf nicht vor dem Beginn liegen.');
                if($resultText==='Neuen Termin vereinbaren'&&$followUpAt===null)$failMaster('Bei „Neuen Termin vereinbaren“ ist eine Wiedervorlage erforderlich.');
                if(\App\Services\LeadCatalogService::isClosed(\App\Core\Database::pdo(), $status))$followUpAt=null;
                $customerCheck=$pdo->prepare('SELECT id FROM customers WHERE id=:id LIMIT 1');$customerCheck->execute([':id'=>$customerId]);if(!$customerCheck->fetchColumn())$failMaster('Das ausgewählte Unternehmen wurde nicht gefunden.');
                if($customerAddressId>0){$addressStmt=$pdo->prepare('SELECT id FROM customer_addresses WHERE id=:id AND customer_id=:customer_id LIMIT 1');$addressStmt->execute([':id'=>$customerAddressId,':customer_id'=>$customerId]);if(!$addressStmt->fetchColumn())$failMaster('Die ausgewählte Adresse gehört nicht zum Unternehmen.');}
                $oldCustomerId=(int)($lead['customer_id']??0);
                if($customerId!==$oldCustomerId&&\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'leads','parent_lead_id')){
                    $chainStmt=$pdo->prepare('SELECT (CASE WHEN parent_lead_id IS NOT NULL THEN 1 ELSE 0 END)+(SELECT COUNT(*) FROM leads child WHERE child.parent_lead_id=leads.id) FROM leads WHERE id=:id');$chainStmt->execute([':id'=>$leadId]);
                    if((int)($chainStmt->fetchColumn()?:0)>0)$failMaster('Das Unternehmen kann bei einem verknüpften Lead nicht geändert werden. Bitte zuerst die Lead-Kette lösen.');
                }
                if($contactId>0){$contactStmt=$pdo->prepare('SELECT customer_id FROM customer_contacts WHERE id=:id LIMIT 1');$contactStmt->execute([':id'=>$contactId]);if((int)($contactStmt->fetchColumn()?:0)!==$customerId)$failMaster('Der ausgewählte Ansprechpartner gehört nicht zum Unternehmen.');}
                // Tenant mode: offer/tender checks only via validateReferences (no unscoped probing by id).
                if($offerId>0&&!$leadAccess){$offerStmt=$pdo->prepare('SELECT customer_id FROM offers WHERE id=:id LIMIT 1');$offerStmt->execute([':id'=>$offerId]);if((int)($offerStmt->fetchColumn()?:0)!==$customerId)$failMaster('Das ausgewählte Angebot gehört nicht zum Unternehmen.');}
                if($tenderId>0&&!$leadAccess){$tenderStmt=$pdo->prepare('SELECT customer_id FROM tenders WHERE id=:id LIMIT 1');$tenderStmt->execute([':id'=>$tenderId]);if((int)($tenderStmt->fetchColumn()?:0)!==$customerId)$failMaster('Die ausgewählte Ausschreibung gehört nicht zum Unternehmen.');}
                if($responsibleUserId<1)$responsibleUserId=(int)(current_user_id()?:0);
                if($responsibleUserId>0){$userStmt=$pdo->prepare('SELECT id FROM users WHERE id=:id AND status="active" LIMIT 1');$userStmt->execute([':id'=>$responsibleUserId]);if(!$userStmt->fetchColumn())$failMaster('Der verantwortliche Benutzer ist nicht aktiv.');}
                $currentUid=(int)(current_user_id()?:0);$snapshotBefore=\App\Services\LeadAppointmentSnapshotService::snapshot($pdo,$leadId);
                $before=['customer_id'=>$oldCustomerId,'customer_address_id'=>(int)($lead['customer_address_id']??0),'contact_id'=>(int)($lead['customer_contact_id']??0),'offer_id'=>(int)($lead['offer_id']??0),'tender_id'=>(int)($lead['tender_id']??0),'responsible_user_id'=>(int)($lead['responsible_user_id']??0),'lead_type_code'=>(string)($lead['lead_type_code']??''),'status_code'=>(string)($lead['status_code']??''),'subject'=>(string)($lead['subject']??''),'start_at'=>$lead['start_at']??null,'end_at'=>$lead['end_at']??null,'follow_up_at'=>$lead['follow_up_at']??null,'location'=>(string)($lead['location']??'')];
                $after=['customer_id'=>$customerId,'customer_address_id'=>$customerAddressId,'contact_id'=>$contactId,'offer_id'=>$offerId,'tender_id'=>$tenderId,'responsible_user_id'=>$responsibleUserId,'lead_type_code'=>$type,'status_code'=>$status,'subject'=>$subject,'start_at'=>$startAt,'end_at'=>$endAt,'follow_up_at'=>$followUpAt,'location'=>$location];
                \App\Services\LeadCalendarSchemaService::ensure($pdo);
                try{
                    $pdo->beginTransaction();
                    if($leadAccess){
                        $leadBeforeWrite=$leadAccess->requireRecord($leadId,true);
                        [$offerId,$tenderId]=$leadAccess->retainProtectedReferences($leadBeforeWrite,$customerId,$offerId,$tenderId);
                        $leadAccess->validateReferences($customerId,$contactId,$customerAddressId,$offerId,$tenderId,$leadBeforeWrite);
                        $leadAccess->requireResponsible($responsibleUserId,(int)($leadBeforeWrite['responsible_user_id']??0));
                    }
                    $masterAddressUpdateSql=$customerAddressColumnEnabled?',customer_address_id=:customer_address_id':'';
                    $masterTenderUpdateSql=$leadTenderColumnEnabled?',tender_id=:tender_id':'';
                    $masterUpdateData=[
                        ':customer_id'=>$customerId,':contact_id'=>$contactId?:null,':offer_id'=>$offerId?:null,':responsible_user_id'=>$responsibleUserId?:null,':lead_type_code'=>$type,':status_code'=>$status,':subject'=>$subject,':description'=>$description,':result_text'=>$resultText,':start_at'=>$startAt,':end_at'=>$endAt,':follow_up_at'=>$followUpAt,':completed_at'=>\App\Services\LeadCatalogService::isClosed(\App\Core\Database::pdo(), $status)?date('Y-m-d H:i:s'):null,':location'=>$location,':is_teams_meeting'=>$isTeamsMeeting,':keep_teams_url'=>$isTeamsMeeting,':keep_teams_id'=>$isTeamsMeeting,':updated_by'=>$currentUid?:null,':id'=>$leadId,
                    ];
                    if($customerAddressColumnEnabled){$masterUpdateData[':customer_address_id']=$customerAddressId?:null;}
                    if($leadTenderColumnEnabled){$masterUpdateData[':tender_id']=$tenderId?:null;}
                    $pdo->prepare('UPDATE leads SET customer_id=:customer_id'.$masterAddressUpdateSql.',customer_contact_id=:contact_id,offer_id=:offer_id'.$masterTenderUpdateSql.',responsible_user_id=:responsible_user_id,lead_type_code=:lead_type_code,status_code=:status_code,subject=:subject,description=:description,result_text=:result_text,start_at=:start_at,end_at=:end_at,follow_up_at=:follow_up_at,completed_at=:completed_at,location=:location,is_teams_meeting=:is_teams_meeting,teams_join_url=CASE WHEN :keep_teams_url=1 THEN teams_join_url ELSE NULL END,teams_online_meeting_id=CASE WHEN :keep_teams_id=1 THEN teams_online_meeting_id ELSE NULL END,updated_by=:updated_by,updated_at=NOW() WHERE id=:id')->execute($masterUpdateData);
                    if($masterContactsPosted){
                        \App\Services\LeadContactService::validate($pdo,$customerId,$masterAdditionalContactIds);
                        \App\Services\LeadContactService::replace($pdo,$leadId,$contactId,$masterAdditionalContactIds,$currentUid?:null);
                    }elseif($customerId!==$oldCustomerId){
                        \App\Services\LeadContactService::replace($pdo,$leadId,$contactId,[],$currentUid?:null);
                    }
                    \App\Services\LeadSalesPotentialService::save($pdo,$leadId,$salesPotentialValues);
                    \App\Services\LeadReportOptionsService::save($pdo,$leadId,$reportOptions);
                    \App\Services\LeadAttendeeService::save(\current_user_id(), $pdo,$leadId,$_POST);
                    Audit::log('lead.master_data.updated',$currentUid?:null,'lead',(string)$leadId,['before'=>$before,'after'=>$after,'report_options'=>$reportOptions,'sales_potential'=>$salesPotentialValues]);
                    $pdo->commit();
                }catch(Throwable $masterSaveError){
                    if($pdo->inTransaction()){$pdo->rollBack();}
                    $failMaster(mb_substr($masterSaveError->getMessage(),0,400));
                }
                $snapshotAfter=\App\Services\LeadAppointmentSnapshotService::snapshot($pdo,$leadId);$appointmentRelevant=($type==='appointment'||(($snapshotBefore['lead_type_code']??'')==='appointment'));$appointmentChanged=$appointmentRelevant&&!hash_equals(\App\Services\LeadAppointmentSnapshotService::hash($snapshotBefore),\App\Services\LeadAppointmentSnapshotService::hash($snapshotAfter));
                try{\App\Services\LeadCalendarSyncService::sync(\current_user_id(), $_SERVER, $pdo,$leadId,false,$appointmentChanged);}catch(Throwable $calendarError){Audit::log('lead.master_data.outlook_sync_failed',$currentUid?:null,'lead',(string)$leadId,['error'=>$calendarError->getMessage()]);}
                try{\App\Services\LeadFollowUpCalendarService::sync(\current_user_id(), $_SERVER, $pdo,$leadId,$followUpAt!==null);}catch(Throwable $followupError){Audit::log('lead.master_data.followup_sync_failed',$currentUid?:null,'lead',(string)$leadId,['error'=>$followupError->getMessage()]);}
                \App\Services\LeadResponsibleNotificationService::notify($pdo,$leadId,$currentUid,'Lead-Stammdaten wurden aktualisiert.', before:$notificationBefore);
                redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&master_saved=1#lead-tab-details'));
            }

            $isStatusUpdateRequest =
                (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') &&
                $path === '/system/leads/show' &&
                $postedLeadAction === 'update_status';
            if($isStatusUpdateRequest){
                Auth::requirePermission('customers.edit');
                csrf_check();
                if($leadId<1 || !$lead){ http_response_code(404); exit('Lead nicht gefunden.'); }
                $newStatus=trim((string)($_POST['status_code'] ?? 'open'));
                if(!array_key_exists($newStatus,\App\Services\LeadCatalogService::statuses(\App\Core\Database::pdo()))){$newStatus='open';}
                $followUpRaw=trim((string)($_POST['follow_up_at'] ?? ''));
                $newFollowUp=$followUpRaw!==''?str_replace('T',' ',$followUpRaw).(strlen($followUpRaw)===16?':00':''):null;
                if(\App\Services\LeadCatalogService::isClosed(\App\Core\Database::pdo(), $newStatus)){$newFollowUp=null;}
                $completedAt=\App\Services\LeadCatalogService::isClosed(\App\Core\Database::pdo(), $newStatus)?date('Y-m-d H:i:s'):null;
                $currentUid=(int)(current_user_id()?:0);
                $statusBefore=\App\Services\LeadStatusService::save($pdo,$leadId,$currentUid,$newStatus,$newFollowUp,$completedAt,$leadAccess);
                $oldStatus=(string)($statusBefore['status_code']??'open');
                $oldFollowUp=$statusBefore['follow_up_at']??null;
                Audit::log('lead.status.updated',$currentUid?:null,'lead',(string)$leadId,[
                    'before'=>['status_code'=>$oldStatus,'follow_up_at'=>$oldFollowUp],
                    'after'=>['status_code'=>$newStatus,'follow_up_at'=>$newFollowUp],
                ]);
                \App\Services\LeadResponsibleNotificationService::notify($pdo,$leadId,$currentUid,'Status geändert: '.\App\Services\LeadCatalogService::statusLabel(\App\Core\Database::pdo(), $newStatus).($newFollowUp!==null?' · Wiedervorlage '.date('d.m.Y H:i',strtotime($newFollowUp)):''), before:$notificationBefore);
                $calendarQuery='';
                try{
                    if($newStatus==='cancelled'){
                        \App\Services\LeadCalendarSyncService::sync(\current_user_id(), $_SERVER, $pdo,$leadId,true,false);
                        $calendarQuery='&calendar_cancelled=1';
                    }else{
                        \App\Services\LeadFollowUpCalendarService::sync(\current_user_id(), $_SERVER, $pdo,$leadId,$newFollowUp!==null);
                        if($newFollowUp!==null){$calendarQuery='&followup_calendar_synced=1';}
                    }
                }catch(Throwable $calendarError){
                    Audit::log('lead.outlook.status_update_sync_failed',$currentUid?:null,'lead',(string)$leadId,['status'=>$newStatus,'error'=>$calendarError->getMessage()]);
                    $calendarQuery='&followup_calendar_error='.urlencode(mb_substr($calendarError->getMessage(),0,500));
                }
                redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&status_saved=1'.$calendarQuery));
            }
            $isLeadRelationRequest =
                (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') &&
                $path === '/system/leads/show' &&
                in_array($postedLeadAction, ['set_parent_lead','set_child_lead','unlink_parent_lead','unlink_child_lead'], true);
            if ($isLeadRelationRequest) {
                Auth::requirePermission('customers.edit');
                csrf_check();
                if ($leadId < 1 || !$lead) { http_response_code(404); exit('Lead nicht gefunden.'); }
                if (!\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'leads', 'parent_lead_id')) {
                    redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&lead_link_error='.urlencode('Die Lead-Verknüpfung ist auf diesem System noch nicht installiert.').'#lead-chain'));
                }
                $currentUid = (int)(current_user_id() ?: 0);
                $relatedLeadId = (int)($_POST['related_lead_id'] ?? 0);
                $activeLeadSql = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'leads', 'deleted_at') ? ' AND deleted_at IS NULL' : '';
                $loadLinkLead = static function(int $id) use ($pdo, $activeLeadSql, $leadAccess): ?array {
                    if ($id < 1) { return null; }
                    $leadAccess?->requireRecord($id);
                    $stmt = $pdo->prepare('SELECT id,customer_id,parent_lead_id,subject,lead_type_code,status_code,responsible_user_id FROM leads WHERE id=:id'.$activeLeadSql.' LIMIT 1');
                    $stmt->execute([':id' => $id]);
                    $row = $stmt->fetch();
                    return $row ?: null;
                };
                $wouldCreateCycle = static function(int $childId, int $newParentId) use ($pdo, $leadAccess): bool {
                    if ($childId < 1 || $newParentId < 1 || $childId === $newParentId) { return true; }
                    $cursor = $newParentId;
                    $seen = [];
                    $guard = 0;
                    $stmt = $pdo->prepare('SELECT parent_lead_id FROM leads WHERE id=:id LIMIT 1');
                    while ($cursor > 0 && $guard++ < 500) {
                        if ($cursor === $childId) { return true; }
                        if (isset($seen[$cursor])) { return true; }
                        $seen[$cursor] = true;
                        $leadAccess?->requireRecord($cursor);
                        $stmt->execute([':id' => $cursor]);
                        $cursor = (int)($stmt->fetchColumn() ?: 0);
                    }
                    return $guard >= 500;
                };
                try {
                    $currentLinkLead = $loadLinkLead($leadId);
                    if (!$currentLinkLead) { throw new RuntimeException('Der aktuelle Lead ist nicht mehr verfügbar.'); }
                    $childLeadId = 0;
                    $newParentLeadId = 0;
                    if ($postedLeadAction === 'set_parent_lead') {
                        if ($relatedLeadId < 1) { throw new InvalidArgumentException('Bitte einen vorigen Lead auswählen.'); }
                        $childLeadId = $leadId;
                        $newParentLeadId = $relatedLeadId;
                    } elseif ($postedLeadAction === 'set_child_lead') {
                        if ($relatedLeadId < 1) { throw new InvalidArgumentException('Bitte einen bestehenden Folgelead auswählen.'); }
                        $childLeadId = $relatedLeadId;
                        $newParentLeadId = $leadId;
                    } elseif ($postedLeadAction === 'unlink_parent_lead') {
                        $childLeadId = $leadId;
                        $newParentLeadId = 0;
                    } else {
                        if ($relatedLeadId < 1) { throw new InvalidArgumentException('Der zu lösende Folgelead fehlt.'); }
                        $childLeadId = $relatedLeadId;
                        $newParentLeadId = 0;
                    }

                    $childLead = $loadLinkLead($childLeadId);
                    if (!$childLead) { throw new RuntimeException('Der ausgewählte Lead wurde nicht gefunden oder ist gelöscht.'); }
                    $oldParentLeadId = (int)($childLead['parent_lead_id'] ?? 0);
                    if ($postedLeadAction === 'unlink_child_lead' && $oldParentLeadId !== $leadId) {
                        throw new RuntimeException('Dieser Lead ist nicht mehr mit dem aktuellen Lead verknüpft.');
                    }
                    $newParentLead = null;
                    if ($newParentLeadId > 0) {
                        $newParentLead = $loadLinkLead($newParentLeadId);
                        if (!$newParentLead) { throw new RuntimeException('Der ausgewählte Bezugslead wurde nicht gefunden oder ist gelöscht.'); }
                        $childCustomerId = (int)($childLead['customer_id'] ?? 0);
                        $parentCustomerId = (int)($newParentLead['customer_id'] ?? 0);
                        if ($childCustomerId < 1 || $parentCustomerId < 1 || $childCustomerId !== $parentCustomerId) {
                            throw new RuntimeException('Ausgangslead und Folgelead müssen demselben Unternehmen zugeordnet sein.');
                        }
                        if ($wouldCreateCycle($childLeadId, $newParentLeadId)) {
                            throw new RuntimeException('Diese Zuordnung würde eine Kreisverknüpfung in der Lead-Kette erzeugen und wurde blockiert.');
                        }
                    }
                    if ($oldParentLeadId === $newParentLeadId) {
                        redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&lead_link_saved=unchanged#lead-chain'));
                    }
                    $oldParentLead = $oldParentLeadId > 0 ? $loadLinkLead($oldParentLeadId) : null;
                    $childSubject = trim((string)($childLead['subject'] ?? '')) ?: ('Lead #'.$childLeadId);
                    $newParentSubject = trim((string)($newParentLead['subject'] ?? '')) ?: ($newParentLeadId > 0 ? 'Lead #'.$newParentLeadId : '');
                    $oldParentSubject = trim((string)($oldParentLead['subject'] ?? '')) ?: ($oldParentLeadId > 0 ? 'Lead #'.$oldParentLeadId : '');

                    $pdo->beginTransaction();
                    foreach(array_unique([$leadId,$childLeadId,$oldParentLeadId,$newParentLeadId]) as $relatedId){if($relatedId>0)$leadAccess?->requireRecord($relatedId,true);}
                    $pdo->prepare('UPDATE leads SET parent_lead_id=:parent_lead_id,updated_by=:updated_by,updated_at=NOW() WHERE id=:lead_id')->execute([
                        ':parent_lead_id' => $newParentLeadId > 0 ? $newParentLeadId : null,
                        ':updated_by' => $currentUid ?: null,
                        ':lead_id' => $childLeadId,
                    ]);
                    $entryInsert = $pdo->prepare('INSERT INTO lead_entries (lead_id,user_id,entry_text,result_code,follow_up_at,created_at,updated_at) VALUES (:lead_id,:user_id,:entry_text,NULL,NULL,NOW(),NOW())');
                    if ($oldParentLeadId > 0) {
                        $oldParentMessage = $newParentLeadId > 0
                            ? 'Lead-Verknüpfung geändert: „'.$childSubject.'“ (Lead #'.$childLeadId.') wurde einem anderen vorigen Lead zugeordnet.'
                            : 'Lead-Verknüpfung gelöst: „'.$childSubject.'“ (Lead #'.$childLeadId.') ist nicht mehr als Folgelead zugeordnet.';
                        $entryInsert->execute([':lead_id' => $oldParentLeadId, ':user_id' => $currentUid ?: null, ':entry_text' => $oldParentMessage]);
                        $pdo->prepare('UPDATE leads SET updated_by=:updated_by,updated_at=NOW() WHERE id=:lead_id')->execute([':updated_by' => $currentUid ?: null, ':lead_id' => $oldParentLeadId]);
                    }
                    if ($newParentLeadId > 0) {
                        $entryInsert->execute([
                            ':lead_id' => $newParentLeadId,
                            ':user_id' => $currentUid ?: null,
                            ':entry_text' => 'Bestehender Folgelead verknüpft: „'.$childSubject.'“ · Lead #'.$childLeadId.'.',
                        ]);
                        $pdo->prepare('UPDATE leads SET updated_by=:updated_by,updated_at=NOW() WHERE id=:lead_id')->execute([':updated_by' => $currentUid ?: null, ':lead_id' => $newParentLeadId]);
                        $childMessage = 'Nachträglich als Folgelead verknüpft mit Lead #'.$newParentLeadId.' „'.$newParentSubject.'“.';
                        if ($oldParentLeadId > 0) { $childMessage .= ' Vorige Zuordnung: Lead #'.$oldParentLeadId.' „'.$oldParentSubject.'“.'; }
                    } else {
                        $childMessage = 'Verknüpfung zum vorigen Lead #'.$oldParentLeadId.' „'.$oldParentSubject.'“ wurde gelöst.';
                    }
                    $entryInsert->execute([':lead_id' => $childLeadId, ':user_id' => $currentUid ?: null, ':entry_text' => $childMessage]);
                    $pdo->commit();

                    Audit::log('lead.relation.updated', $currentUid ?: null, 'lead', (string)$childLeadId, [
                        'trigger_lead_id' => $leadId,
                        'before_parent_lead_id' => $oldParentLeadId ?: null,
                        'after_parent_lead_id' => $newParentLeadId ?: null,
                        'action' => $postedLeadAction,
                    ]);
                    try {
                        \App\Services\LeadResponsibleNotificationService::notify($pdo, $childLeadId, $currentUid, $newParentLeadId > 0 ? 'Lead-Verknüpfung aktualisiert: voriger Lead #'.$newParentLeadId.'.' : 'Lead-Verknüpfung zum vorigen Lead gelöst.');
                    } catch (Throwable $ignored) {}
                    $savedCode = $newParentLeadId > 0
                        ? ($childLeadId === $leadId ? 'parent_set' : 'child_set')
                        : ($childLeadId === $leadId ? 'parent_removed' : 'child_removed');
                    redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&lead_link_saved='.$savedCode.'#lead-chain'));
                } catch (Throwable $relationError) {
                    if ($pdo->inTransaction()) { $pdo->rollBack(); }
                    Audit::log('lead.relation.update_failed', $currentUid ?: null, 'lead', (string)$leadId, [
                        'action' => $postedLeadAction,
                        'related_lead_id' => $relatedLeadId ?: null,
                        'error' => $relationError->getMessage(),
                    ]);
                    redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&lead_link_error='.urlencode(mb_substr($relationError->getMessage(), 0, 500)).'#lead-chain'));
                }
            }
            $isFollowupAppointmentCreateRequest =
                (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') &&
                $path === '/system/leads/show' &&
                $postedLeadAction === 'create_followup_appointment';
            if($isFollowupAppointmentCreateRequest){
                Auth::requirePermission('customers.edit');
                csrf_check();
                if($leadId<1 || !$lead){ http_response_code(404); exit('Lead nicht gefunden.'); }
                $entryId=(int)($_POST['entry_id'] ?? 0);
                $entryLookup=$pdo->prepare('SELECT id,entry_text,created_at FROM lead_entries WHERE id=:entry_id AND lead_id=:lead_id LIMIT 1');
                $entryLookup->execute([':entry_id'=>$entryId,':lead_id'=>$leadId]);
                $sourceEntry=$entryLookup->fetch();
                if(!$sourceEntry){ http_response_code(404); exit('Verlaufseintrag nicht gefunden.'); }
                $subject=trim((string)($_POST['appointment_subject'] ?? ''));
                $startRaw=trim((string)($_POST['appointment_start_at'] ?? ''));
                $endRaw=trim((string)($_POST['appointment_end_at'] ?? ''));
                $location=trim((string)($_POST['appointment_location'] ?? ''));
                $note=trim((string)($_POST['appointment_note'] ?? ''));
                $responsibleUserId=(int)($_POST['appointment_responsible_user_id'] ?? 0);
                if($responsibleUserId<1){$responsibleUserId=(int)($lead['responsible_user_id'] ?? current_user_id());}
                $dt=static function(string $value): ?string { $value=trim($value); return $value!==''?str_replace('T',' ',$value).(strlen($value)===16?':00':''):null; };
                $startAt=$dt($startRaw);$endAt=$dt($endRaw);
                if($subject==='' || $startAt===null || $endAt===null || $location==='' || strtotime($endAt)<=strtotime($startAt)){
                    redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&followup_appointment_error=validation#lead-entry-'.$entryId));
                }
                $currentUid=(int)(current_user_id() ?: 0);
                $sourceReference='lead_followup:'.$leadId.':entry:'.$entryId.':'.bin2hex(random_bytes(8));
                $metadata=[
                    'source_lead_id'=>$leadId,
                    'source_entry_id'=>$entryId,
                    'source_lead_subject'=>(string)($lead['subject'] ?? ''),
                    'source_entry_created_at'=>(string)($sourceEntry['created_at'] ?? ''),
                ];
                \App\Services\LeadCalendarSchemaService::ensure($pdo);
                $pdo->beginTransaction();
                try{
                    $followupTenderColumn=$leadTenderColumnEnabled?',tender_id':'';
                    $followupTenderValue=$leadTenderColumnEnabled?',:tender_id':'';
                    $leadAccess?->requireRecord($leadId,true);
                    $leadAccess?->requireResponsible($responsibleUserId,(int)($lead['responsible_user_id']??0));
                    $leadTenantInsert = \App\Tenancy\LeadCreationTenant::parts($pdo, 'lead', $leadId);
                    $insert=$pdo->prepare('INSERT INTO leads (customer_id'.$leadTenantInsert['column'].',customer_contact_id,offer_id'.$followupTenderColumn.',responsible_user_id,created_by,updated_by,lead_type_code,status_code,subject,location,is_teams_meeting,description,result_text,start_at,end_at,follow_up_at,completed_at,source,source_reference,metadata_json,parent_lead_id,source_entry_id,created_at,updated_at) VALUES (:customer_id'.$leadTenantInsert['value'].',:contact_id,:offer_id'.$followupTenderValue.',:responsible_user_id,:created_by,:updated_by,"appointment","planned",:subject,:location,0,:description,NULL,:start_at,:end_at,NULL,NULL,"lead_followup",:source_reference,:metadata_json,:parent_lead_id,:source_entry_id,NOW(),NOW())');
                    $followupData=[
                        ':customer_id'=>(int)$lead['customer_id'],
                        ':contact_id'=>(int)($lead['customer_contact_id']??0)?:null,
                        ':offer_id'=>(int)($lead['offer_id']??0)?:null,
                        ':responsible_user_id'=>$responsibleUserId,
                        ':created_by'=>$currentUid?:null,
                        ':updated_by'=>$currentUid?:null,
                        ':subject'=>$subject,
                        ':location'=>$location,
                        ':description'=>$note,
                        ':start_at'=>$startAt,
                        ':end_at'=>$endAt,
                        ':source_reference'=>$sourceReference,
                        ':metadata_json'=>json_encode($metadata,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                        ':parent_lead_id'=>$leadId,
                        ':source_entry_id'=>$entryId,
                    ];
                    if($leadTenderColumnEnabled){$followupData[':tender_id']=(int)($lead['tender_id']??0)?:null;}
                    $insert->execute($followupData);
                    $resolve=$pdo->prepare('SELECT id FROM leads WHERE source="lead_followup" AND source_reference=:source_reference LIMIT 1');
                    $resolve->execute([':source_reference'=>$sourceReference]);
                    $newLeadId=(int)($resolve->fetchColumn() ?: 0);
                    if($newLeadId<1){throw new RuntimeException('Der Folgetermin wurde gespeichert, konnte aber nicht eindeutig ermittelt werden.');}
                    \App\Services\LeadAttendeeService::save(\current_user_id(), $pdo,$newLeadId,$_POST);
                    \App\Services\LeadContactService::copy($pdo,$leadId,$newLeadId,$currentUid?:null);
                    $oldLeadEntryText='Folgetermin erstellt: '.$subject.' · '.date('d.m.Y H:i',strtotime($startAt)).'–'.date('H:i',strtotime($endAt)).' · '.$location;
                    $pdo->prepare('INSERT INTO lead_entries (lead_id,user_id,entry_text,result_code,follow_up_at,created_at,updated_at) VALUES (:lead_id,:user_id,:entry_text,NULL,NULL,NOW(),NOW())')->execute([
                        ':lead_id'=>$leadId,':user_id'=>$currentUid?:null,':entry_text'=>$oldLeadEntryText,
                    ]);
                    $newLeadEntryText='Entstanden aus Lead „'.(string)($lead['subject']??'').'“ und Verlaufseintrag vom '.date('d.m.Y H:i',strtotime((string)$sourceEntry['created_at'])).'.';
                    $pdo->prepare('INSERT INTO lead_entries (lead_id,user_id,entry_text,result_code,follow_up_at,created_at,updated_at) VALUES (:lead_id,:user_id,:entry_text,NULL,NULL,NOW(),NOW())')->execute([
                        ':lead_id'=>$newLeadId,':user_id'=>$currentUid?:null,':entry_text'=>$newLeadEntryText,
                    ]);
                    $pdo->prepare('UPDATE leads SET updated_by=:updated_by,updated_at=NOW() WHERE id=:lead_id')->execute([':updated_by'=>$currentUid?:null,':lead_id'=>$leadId]);
                    $pdo->commit();
                }catch(Throwable $e){
                    if($pdo->inTransaction()){$pdo->rollBack();}
                    Audit::log('lead.followup_appointment.failed',$currentUid?:null,'lead',(string)$leadId,['entry_id'=>$entryId,'error'=>$e->getMessage()]);
                    redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&followup_appointment_error='.urlencode(mb_substr($e->getMessage(),0,400)).'#lead-entry-'.$entryId));
                }
                Audit::log('lead.followup_appointment.created',$currentUid?:null,'lead',(string)$newLeadId,['source_lead_id'=>$leadId,'source_entry_id'=>$entryId,'start_at'=>$startAt,'end_at'=>$endAt]);
                try{\App\Services\LeadCalendarSyncService::sync(\current_user_id(), $_SERVER, $pdo,$newLeadId,false,true);}catch(Throwable $calendarError){Audit::log('lead.followup_appointment.calendar_failed',$currentUid?:null,'lead',(string)$newLeadId,['error'=>$calendarError->getMessage()]);}
                \App\Services\LeadResponsibleNotificationService::notify($pdo,$newLeadId,$currentUid,'Folgetermin aus Lead „'.(string)($lead['subject']??'').'“ angelegt.', created:true);
                redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$newLeadId.'&followup_appointment_created=1'));
            }

            $isEntryCreateRequest =
                (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') &&
                in_array($path, ['/system/leads/entry-create', '/system/leads/show'], true) &&
                (
                    $postedLeadAction === 'create_entry' ||
                    ($postedLeadAction === '' && array_key_exists('entry_text', $_POST))
                );
            if($isEntryCreateRequest){
                Auth::requirePermission('customers.edit');
                csrf_check();
                if($leadId<1 || !$lead){ http_response_code(404); exit('Lead nicht gefunden.'); }
                $entryUserId=current_user_id();
                try {
                    $entryData=\App\Services\LeadHistoryService::create($pdo,$leadId,$_POST,$entryUserId);
                } catch (\DomainException $error) {
                    redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&entry_error='.urlencode($error->getMessage()).'#lead-entry-form'));
                }
                $entryText=$entryData['entryText'];
                $entryFollowUpAt=$entryData['entryFollowUpAt'];
                $entrySummary=\App\Services\MailEditorService::plain($entryText);
                \App\Services\LeadResponsibleNotificationService::notify($pdo,$leadId,$entryUserId,'Neuer Verlaufseintrag: '.mb_substr($entrySummary,0,450));
                $calendarQuery='';
                if($entryFollowUpAt!==null){
                    try{
                        \App\Services\LeadFollowUpCalendarService::sync(\current_user_id(), $_SERVER, $pdo,$leadId,true);
                        $calendarQuery='&followup_calendar_synced=1';
                    }catch(Throwable $calendarError){
                        Audit::log('lead.outlook.follow_up_history_create_failed',$entryUserId?:null,'lead',(string)$leadId,['error'=>$calendarError->getMessage()]);
                        $calendarQuery='&followup_calendar_error='.urlencode(mb_substr($calendarError->getMessage(),0,500));
                    }
                }else{
                    \App\Services\LeadFollowUpCalendarService::sync(\current_user_id(), $_SERVER, $pdo,$leadId,false);
                }
                redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&entry_saved=1'.$calendarQuery.'#lead-history'));
            }
            $isEntryCommentRequest =
                (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') &&
                $path === '/system/leads/show' &&
                (string)($_POST['lead_action'] ?? '') === 'add_entry_comment';
            if($isEntryCommentRequest){
                Auth::requirePermission('customers.edit');
                csrf_check();
                if($leadId<1 || !$lead){ http_response_code(404); exit('Lead nicht gefunden.'); }
                $entryId=(int)($_POST['entry_id'] ?? 0);
                $currentUid=(int)(current_user_id() ?: 0);
                try {
                    $commentText=\App\Services\LeadHistoryService::comment($pdo,$leadId,$entryId,(string)($_POST['comment_text']??''),$currentUid);
                } catch (\DomainException $error) {
                    if($error->getCode()===404){http_response_code(404);exit($error->getMessage());}
                    redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&comment_error=empty#lead-entry-'.$entryId));
                }
                \App\Services\LeadResponsibleNotificationService::notify($pdo,$leadId,$currentUid,'Kommentar ergänzt: '.mb_substr(\App\Services\MailEditorService::plain($commentText),0,450));
                redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&comment_saved=1#lead-entry-'.$entryId));
            }
            $isEntryUpdateRequest =
                (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') &&
                $path === '/system/leads/show' &&
                (string)($_POST['lead_action'] ?? '') === 'update_entry';
            if($isEntryUpdateRequest){
                csrf_check();
                if($leadId<1 || !$lead){ http_response_code(404); exit('Lead nicht gefunden.'); }
                $entryId=(int)($_POST['entry_id'] ?? 0);
                $currentUid=(int)(current_user_id() ?: 0);
                try {
                    $entryData=\App\Services\LeadHistoryService::update($pdo,$leadId,$entryId,$_POST,$currentUid,current_user_is_admin());
                } catch (\DomainException $error) {
                    if(in_array($error->getCode(),[403,404],true)){http_response_code($error->getCode());exit($error->getMessage());}
                    $code=$error->getMessage()==='empty'?'validation':$error->getMessage();
                    redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&entry_edit_error='.urlencode($code).'#lead-entry-'.$entryId));
                }
                $existingEntry=$entryData['existingEntry'];
                $entryFollowUpAt=$entryData['entryFollowUpAt'];
                \App\Services\LeadResponsibleNotificationService::notify($pdo,$leadId,$currentUid,'Verlaufseintrag bearbeitet.', before:$notificationBefore);
                $calendarQuery='';
                $followUpChanged=(string)($existingEntry['follow_up_at']??'')!==(string)($entryFollowUpAt??'');
                if($followUpChanged){
                    try{
                        \App\Services\LeadFollowUpCalendarService::sync(\current_user_id(), $_SERVER, $pdo,$leadId,true);
                        $calendarQuery='&followup_calendar_synced=1';
                    }catch(Throwable $calendarError){
                        Audit::log('lead.outlook.follow_up_history_update_failed',$currentUid?:null,'lead',(string)$leadId,['entry_id'=>$entryId,'error'=>$calendarError->getMessage()]);
                        $calendarQuery='&followup_calendar_error='.urlencode(mb_substr($calendarError->getMessage(),0,500));
                    }
                }else{
                    \App\Services\LeadFollowUpCalendarService::sync(\current_user_id(), $_SERVER, $pdo,$leadId,false);
                }
                redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&entry_updated=1'.$calendarQuery.'#lead-entry-'.$entryId));
            }
            $isEntryDeleteRequest =
                (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') &&
                $path === '/system/leads/show' &&
                (string)($_POST['lead_action'] ?? '') === 'delete_entry';
            if($isEntryDeleteRequest){
                csrf_check();
                if($leadId<1 || !$lead){ http_response_code(404); exit('Lead nicht gefunden.'); }
                if(!current_user_is_admin()){ http_response_code(403); exit('Nur Administratoren dürfen Verlaufseinträge löschen.'); }
                $entryId=(int)($_POST['entry_id'] ?? 0);
                $currentUid=(int)(current_user_id() ?: 0);
                try {
                    \App\Services\LeadHistoryService::delete($pdo,$leadId,$entryId,$currentUid,current_user_is_admin());
                } catch (\DomainException $error) {
                    http_response_code($error->getCode());exit($error->getMessage());
                }
                \App\Services\LeadResponsibleNotificationService::notify($pdo,$leadId,$currentUid,'Verlaufseintrag gelöscht.');
                \App\Services\LeadFollowUpCalendarService::sync(\current_user_id(), $_SERVER, $pdo,$leadId,false);
                redirect(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId.'&entry_deleted=1#lead-history'));
            }
            if($path==='/system/leads/show'){
                $leadEntries=\App\Services\LeadDataService::entries($pdo,$leadId,true);
                $leadImportedMails=\App\Services\LeadImportedMailService::forEntries($pdo,$leadId,$leadEntries);
                $leadSourceMail=\App\Services\LeadImportedMailService::sourceMail($lead,$leadImportedMails);
                $leadEntryComments=\App\Services\LeadDataService::comments($pdo,$leadId);
                \App\Services\LeadSchemaService::ensureDocuments($pdo);
                $leadDocuments=\App\Services\LeadDocumentStorageService::rows($pdo,$leadId);
                $leadAddressMapData=(new \App\Services\LeadAddressMapService())->pageData($pdo,$lead,\App\Auth\Auth::can('customers.edit'));
                $leadSalesPotential=\App\Services\LeadSalesPotentialService::formData($pdo,$lead);
                $leadReportOptions=\App\Services\LeadReportOptionsService::formData($pdo,$lead);
                $followupUsers=$pdo->query('SELECT id,name,email,'.\App\Services\PersonNameQueryService::columns($pdo,'users').' FROM users WHERE status="active" ORDER BY name')->fetchAll() ?: [];
                if($leadAccess){$followupAllowed=\App\Tenancy\TenantScopeReadFilter::userIds($pdo,$leadAccess->tenant,'leads');$followupAllowed[(int)($lead['responsible_user_id']??0)]=true;$followupUsers=array_values(array_filter($followupUsers,static fn(array $u):bool=>isset($followupAllowed[(int)$u['id']])));}
                $followupAddressGroups=[];
                $followupAddressOptions=[];
                $customerAddressOptions=\App\Services\LeadAddressOptionsService::forCustomer($pdo,['id'=>(int)($lead['customer_id']??0),'name'=>(string)($lead['customer_name']??''),'street'=>(string)($lead['customer_street']??''),'zip'=>(string)($lead['customer_zip']??''),'city'=>(string)($lead['customer_city']??''),'country_code'=>(string)($lead['customer_country_code']??'')]);
                $leadEditCustomerAddresses=$customerAddressOptions;
                $followupAddressGroups[]=['label'=>'Kundenadressen','items'=>$customerAddressOptions];
                $followupAddressOptions=$customerAddressOptions;
                $wenzelCustomer=null;
                // Wenzel's own addresses are offered only for leads of the legacy owner (Fachbereich Leads, 25.11.2026).
                if(\App\Core\DatabaseSchema::cachedTableExists($pdo,'customers') && (!$leadAccess || $leadAccess->tenant===(new \App\Tenancy\LeadTenantOwnership($pdo))->legacyTenant())){
                    $wenzelStmt=$pdo->prepare('SELECT id,name,street,zip,city,country_code FROM customers WHERE id=:id LIMIT 1');
                    $wenzelStmt->execute([':id'=>1424]);
                    $wenzelCustomer=$wenzelStmt->fetch() ?: null;
                }
                if($wenzelCustomer){
                    $wenzelAddressOptions=\App\Services\LeadAddressOptionsService::forCustomer($pdo,$wenzelCustomer);
                    if($wenzelAddressOptions){
                        $followupAddressGroups[]=['label'=>'Wenzel-Adressen (Kundennummer 1424)','items'=>$wenzelAddressOptions];
                        $followupAddressOptions=array_merge($followupAddressOptions,$wenzelAddressOptions);
                    }
                }
                $leadParent=null;
                $leadChildren=[];
                if(\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'leads','parent_lead_id')){
                    $parentLeadId=(int)($lead['parent_lead_id'] ?? 0);
                    if($parentLeadId>0){
                        $parentStmt=$pdo->prepare('SELECT l.id,l.subject,l.lead_type_code,l.status_code,l.start_at,l.created_at,c.name customer_name,u.name user_name FROM leads l LEFT JOIN customers c ON c.id=l.customer_id LEFT JOIN users u ON u.id=l.responsible_user_id WHERE l.id=:parent_id AND '.$leadScope['where'].' LIMIT 1');
                        $parentStmt->execute([':parent_id'=>$parentLeadId]+$leadScope['params']);
                        $leadParent=$parentStmt->fetch() ?: null;
                    }
                    $childWhere='l.parent_lead_id=:lead_id AND '.$leadScope['where'];
                    if(\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'leads','deleted_at')){$childWhere.=' AND l.deleted_at IS NULL';}
                    $childStmt=$pdo->prepare('SELECT l.id,l.subject,l.lead_type_code,l.status_code,l.start_at,l.created_at,c.name customer_name,u.name user_name FROM leads l LEFT JOIN customers c ON c.id=l.customer_id LEFT JOIN users u ON u.id=l.responsible_user_id WHERE '.$childWhere.' ORDER BY COALESCE(l.start_at,l.created_at) ASC,l.id ASC');
                    $childStmt->execute([':lead_id'=>$leadId]+$leadScope['params']);
                    $leadChildren=$childStmt->fetchAll() ?: [];
                }
                $leadEditUsers=$followupUsers;
                $leadEditContacts=[];
                if(\App\Core\DatabaseSchema::cachedTableExists($pdo,'customer_contacts')){
                    try{
                        $contactCols=\App\Core\DatabaseSchema::cachedColumns($pdo,'customer_contacts');
                        $contactStatusSql=isset($contactCols['status'])?' WHERE (status IS NULL OR status="" OR status="active")':' WHERE 1=1';
                        // Termin-Teilnehmer: keine Funktionspostfächer (Nutzerauftrag 19.11.2026).
                        $contactStatusSql.=\App\Services\CustomerContactFunctionMailbox::selectionFilterSql($pdo,'');
                        $leadEditContactStmt=$pdo->query('SELECT id,customer_id,first_name,last_name,email FROM customer_contacts'.$contactStatusSql.' ORDER BY last_name,first_name,email LIMIT 1000');
                        $leadEditContacts=$leadEditContactStmt?$leadEditContactStmt->fetchAll():[];
                    }catch(Throwable $e){
                        $leadEditContacts=[];
                    }
                }
                $leadEditOffers=[];
                if((int)($lead['customer_id']??0)>0 && \App\Core\DatabaseSchema::cachedTableExists($pdo,'offers')){
                    $offerColumns=\App\Core\DatabaseSchema::cachedColumns($pdo,'offers',true);
                    $offerNumberExpr=isset($offerColumns['offer_number'])?'offer_number':"'' AS offer_number";
                    $offerTitleExpr=isset($offerColumns['title'])?'title':"'' AS title";
                    $offerOrder=isset($offerColumns['created_at'])?'created_at DESC':'id DESC';
                    if($leadAccess){$leadEditOffers=$leadAccess->offerOptions((int)$lead['customer_id']);}else{
                    $leadEditOfferStmt=$pdo->prepare('SELECT id,'.$offerNumberExpr.','.$offerTitleExpr.' FROM offers WHERE customer_id=:customer_id ORDER BY '.$offerOrder.' LIMIT 100');
                    $leadEditOfferStmt->execute([':customer_id'=>(int)$lead['customer_id']]);
                    $leadEditOffers=$leadEditOfferStmt->fetchAll()?:[];}
                }
                $leadEditTenders=[];
                if((int)($lead['customer_id']??0)>0 && $leadTenderColumnEnabled){
                    if($leadAccess){$leadEditTenders=$leadAccess->tenderOptions((int)$lead['customer_id']);}else{
                    $leadEditTenderStmt=$pdo->prepare('SELECT id,title,status_code,submission_deadline FROM tenders WHERE customer_id=:customer_id ORDER BY COALESCE(submission_deadline,created_at) DESC,id DESC LIMIT 100');
                    $leadEditTenderStmt->execute([':customer_id'=>(int)$lead['customer_id']]);
                    $leadEditTenders=$leadEditTenderStmt->fetchAll()?:[];}
                }
                $leadEditAddresses=$followupAddressOptions;
                $leadEditAddressGroups=$followupAddressGroups;
                $leadChainLocked=(bool)$leadParent || !empty($leadChildren);
                $leadCompanyPresentationCampaign=null;
                // Nutzerentscheidung 26.11.2026: nur abfragen, wenn der Newsletter im aktuellen Mandanten verfügbar ist; ohne
                // Newsletter-Mandantenmodus lädt die Detailseite weiterer Mandanten sonst nicht (Versandbereich nicht freigegeben).
                if(\App\Core\DatabaseSchema::cachedTableExists($pdo,'newsletter_campaigns') && \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'newsletter_campaigns','system_lead_id')
                    && \App\Tenancy\NewsletterTenantScope::menuTypes()!==[]){
                    $leadCompanyPresentationCampaign=(new NewsletterService($pdo))->campaignForSystemLead($leadId);
                }
                page_back_action($leadUrl('/system/leads'),'Zur Übersicht');
                \App\Admin\Layout::pageStart($lead['subject'], 'Lead-Detail', Auth::user(), trim((string)($lead['customer_name'] ?? '')) ?: 'Leads');
                $leadStatusOptions = \App\Services\LeadCatalogService::statuses($pdo);
                $leadStatusLabels = \App\Services\LeadCatalogService::statuses($pdo, false);
                $detailAttendees = \App\Services\LeadAttendeeService::load($pdo, (int)$leadId);
                $leadContactsEnabled = \App\Services\LeadContactService::enabled($pdo);
                $leadAdditionalContacts = \App\Services\LeadContactService::additionalContacts($pdo, (int)$leadId, (int)($lead['customer_id'] ?? 0));
                $leadCalendarEligible = \App\Services\LeadCalendarSettingsService::enabled($pdo) && \App\Services\LeadCalendarSettingsService::typeEnabled($pdo, (string)($lead['lead_type_code'] ?? ''));
                require dirname(__DIR__, 2).'/Admin/lead_detail_view.php';
                page_end();
                exit;
            }
            if($_SERVER['REQUEST_METHOD']==='POST'){
                csrf_check();
                try { $salesPotentialValues=\App\Services\LeadSalesPotentialService::fromPost($pdo,$_POST); $reportOptions=\App\Services\LeadReportOptionsService::fromPost($pdo,$_POST); }
                catch(\DomainException $error){http_response_code(422);echo $this->render('leads/sales-potential-error',['message'=>$error->getMessage()]);return;}
                $customer=(int)($_POST['customer_id']??0);
                $contactId=(int)($_POST['customer_contact_id']??0);
                // v1194: Livesuche kann optisch einen Ansprechpartner enthalten, ohne dass
                // der versteckte Select-Wert gesetzt ist (z. B. Enter/Tab statt Klick).
                // Deshalb serverseitig aus dem Suchtext eine eindeutige Kontakt-ID auflösen.
                $contactLookup=trim((string)($_POST['customer_contact_lookup'] ?? ''));
                if($contactId<1 && $contactLookup!=='' && \App\Core\DatabaseSchema::cachedTableExists($pdo,'customer_contacts')){
                    try{
                        $contactColsForLookup=\App\Core\DatabaseSchema::cachedColumns($pdo,'customer_contacts');
                        $whereLookup=[];$paramsLookup=[];
                        $lookupNeedle=trim(preg_split('/\s+·\s+/u',$contactLookup)[0] ?? $contactLookup);
                        $emailNeedle='';
                        if(preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i',$contactLookup,$m)){ $emailNeedle=$m[0]; }
                        if(isset($contactColsForLookup['email']) && $emailNeedle!==''){
                            $whereLookup[]='LOWER(email)=LOWER(:lookup_email)';
                            $paramsLookup[':lookup_email']=$emailNeedle;
                        }
                        if(isset($contactColsForLookup['first_name']) && isset($contactColsForLookup['last_name']) && $lookupNeedle!==''){
                            $whereLookup[]="LOWER(TRIM(CONCAT_WS(' ',first_name,last_name)))=LOWER(:lookup_name)";
                            $paramsLookup[':lookup_name']=$lookupNeedle;
                        }
                        if($whereLookup){
                            $sqlLookup='SELECT id,customer_id FROM customer_contacts WHERE ('.implode(' OR ',$whereLookup).')';
                            if($customer>0){ $sqlLookup.=' AND customer_id=:lookup_customer_id'; $paramsLookup[':lookup_customer_id']=$customer; }
                            if(isset($contactColsForLookup['status'])){ $sqlLookup.=" AND status='active'"; }
                            $sqlLookup.=' ORDER BY id DESC LIMIT 2';
                            $stmtLookup=$pdo->prepare($sqlLookup);
                            $stmtLookup->execute($paramsLookup);
                            $lookupRows=$stmtLookup->fetchAll();
                            if(count($lookupRows)===1){
                                $contactId=(int)$lookupRows[0]['id'];
                                if((int)$lookupRows[0]['customer_id']>0){ $customer=(int)$lookupRows[0]['customer_id']; }
                            }
                        }
                    }catch(Throwable $ignored){}
                }
                // Ein eingetippter Kontaktname ist noch keine belastbare Zuordnung. Ohne
                // eindeutige ID darf der Create-Pfad den Ansprechpartner nicht still verlieren.
                if($contactLookup!=='' && $contactId<1){
                    redirect(\App\Tenancy\LeadRequestContext::url(\App\Services\AdminFilterMemoryService::withQuery($leadId?'/system/leads/edit?id='.$leadId:'/system/leads/create',['error'=>'contact_selection','return_to'=>$leadReturnTo])));
                }
                // 16.11.2026: Weitere Ansprechpartner; der erste gewählte bleibt Hauptansprechpartner.
                $leadContactsPosted=\App\Services\LeadContactService::posted($_POST);$additionalContactIds=[];
                if($leadContactsPosted){
                    try{[$contactId,$additionalContactIds]=\App\Services\LeadContactService::normalize($contactId,\App\Services\LeadContactService::postedIds($_POST));}
                    catch(\DomainException){redirect(\App\Tenancy\LeadRequestContext::url(\App\Services\AdminFilterMemoryService::withQuery($leadId?'/system/leads/edit?id='.$leadId:'/system/leads/create',['error'=>'contact_selection','return_to'=>$leadReturnTo])));}
                }
                // v588: Ein direkt gewählter Ansprechpartner bestimmt sein Unternehmen verbindlich.
                // Dadurch kann die Beziehung Unternehmen ↔ Ansprechpartner weder durch fehlendes
                // JavaScript noch durch widersprüchliche POST-Daten aufgelöst werden.
                if($contactId>0 && \App\Core\DatabaseSchema::cachedTableExists($pdo,'customer_contacts')){
                    $contactCustomerStmt=$pdo->prepare('SELECT customer_id FROM customer_contacts WHERE id=:lead_contact_id LIMIT 1');
                    $contactCustomerStmt->execute([':lead_contact_id'=>$contactId]);
                    $contactCustomerId=(int)($contactCustomerStmt->fetchColumn() ?: 0);
                    if($contactCustomerId>0){ $customer=$contactCustomerId; }
                    else { $contactId=0; }
                }
                $parentLeadId=(int)($_POST['parent_lead_id'] ?? 0);
                if($leadId>0 && $parentLeadId===$leadId){$parentLeadId=0;}
                $parentLead=null;
                if($parentLeadId>0 && \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'leads','parent_lead_id')){
                    $leadAccess?->requireRecord($parentLeadId);
                    $parentStmt=$pdo->prepare('SELECT id,customer_id,customer_contact_id,offer_id,responsible_user_id,subject,status_code,follow_up_at FROM leads WHERE id=:parent_id LIMIT 1');
                    $parentStmt->execute([':parent_id'=>$parentLeadId]);
                    $parentLead=$parentStmt->fetch() ?: null;
                    if(!$parentLead){
                        $parentLeadId=0;
                    }else{
                        // Ein Folgelead bleibt verbindlich beim Unternehmen des Ausgangsleads.
                        $parentCustomerId=(int)($parentLead['customer_id'] ?? 0);
                        if($parentCustomerId>0){
                            $customer=$parentCustomerId;
                            if($contactId>0){
                                $contactCheck=$pdo->prepare('SELECT customer_id FROM customer_contacts WHERE id=:contact_id LIMIT 1');
                                $contactCheck->execute([':contact_id'=>$contactId]);
                                if((int)($contactCheck->fetchColumn() ?: 0)!==$parentCustomerId){$contactId=0;}
                            }
                        }
                    }
                }
                if($leadContactsPosted){
                    try{\App\Services\LeadContactService::validate($pdo,$customer,$additionalContactIds);}
                    catch(\DomainException){redirect(\App\Tenancy\LeadRequestContext::url(\App\Services\AdminFilterMemoryService::withQuery($leadId?'/system/leads/edit?id='.$leadId:'/system/leads/create',['error'=>'contact_customer','return_to'=>$leadReturnTo])));}
                }
                $completeParentLead=$leadId<1 && $parentLeadId>0 && (string)($_POST['complete_parent_lead'] ?? '0')==='1';
                $leadAddressColumnEnabled=\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'leads','customer_address_id');
                $customerAddressId=$leadAddressColumnEnabled ? max(0,(int)($_POST['customer_address_id']??0)) : 0;
                if($customerAddressId>0){
                    $leadAddressCheck=$pdo->prepare('SELECT id FROM customer_addresses WHERE id=:address_id AND customer_id=:customer_id LIMIT 1');
                    $leadAddressCheck->execute([':address_id'=>$customerAddressId,':customer_id'=>$customer]);
                    if(!$leadAddressCheck->fetchColumn()){
                        redirect(\App\Tenancy\LeadRequestContext::url(\App\Services\AdminFilterMemoryService::withQuery($leadId?'/system/leads/edit?id='.$leadId:'/system/leads/create',['error'=>'address_selection','return_to'=>$leadReturnTo])));
                    }
                }
                $type=trim((string)($_POST['lead_type_code']??'phone')); $statusCode=trim((string)($_POST['status_code']??'open')); if(!array_key_exists($statusCode,\App\Services\LeadCatalogService::statuses(\App\Core\Database::pdo()))){$statusCode='open';} $subject=trim((string)($_POST['subject']??''));
                $postedTeamsMeeting=($type==='appointment' && !empty($_POST['is_teams_meeting']));
                if($customer<1||$subject===''||($type==='appointment' && !$postedTeamsMeeting && trim((string)($_POST['location']??''))==='')){ redirect(\App\Tenancy\LeadRequestContext::url(\App\Services\AdminFilterMemoryService::withQuery($leadId?'/system/leads/edit?id='.$leadId:'/system/leads/create',['error'=>'validation','return_to'=>$leadReturnTo]))); }
                $dt=function($value): ?string {
                    $value=trim((string)$value);
                    if($value===''){ return null; }
                    $timezone=new \DateTimeZone(defined('WENZEL_APP_TIMEZONE') ? (string)WENZEL_APP_TIMEZONE : 'Europe/Vienna');
                    foreach(['!Y-m-d\\TH:i','!Y-m-d\\TH:i:s'] as $format){
                        $parsed=\DateTimeImmutable::createFromFormat($format,$value,$timezone);
                        $errors=\DateTimeImmutable::getLastErrors();
                        if($parsed!==false && ($errors===false || ((int)$errors['warning_count']===0 && (int)$errors['error_count']===0))){
                            return $parsed->format('Y-m-d H:i:s');
                        }
                    }
                    return null;
                };
                $isTeamsMeeting=($type==='appointment' && !empty($_POST['is_teams_meeting'])) ? 1 : 0;
                $location=trim((string)($_POST['location']??''));
                if($isTeamsMeeting){ $location='Microsoft Teams'; }
                $data=[':customer_id'=>$customer,':contact_id'=>$contactId?:null,':offer_id'=>(int)($_POST['offer_id']??0)?:null,':user_id'=>(int)($_POST['responsible_user_id']??0)?:current_user_id(),':type'=>$type,':status'=>$statusCode,':subject'=>$subject,':location'=>$location,':is_teams_meeting'=>$isTeamsMeeting,':description'=>trim((string)($_POST['description']??'')),':result'=>trim((string)($_POST['result_text']??'')),':start_at'=>$dt($_POST['start_at']??''),':end_at'=>$dt($_POST['end_at']??''),':follow_up_at'=>$dt($_POST['follow_up_at']??''),':completed_at'=>\App\Services\LeadCatalogService::isClosed(\App\Core\Database::pdo(), $statusCode)?date('Y-m-d H:i:s'):null];
                if($leadAddressColumnEnabled){$data[':customer_address_id']=$customerAddressId?:null;}
                $startWasEntered=trim((string)($_POST['start_at']??''))!=='';
                $endWasEntered=trim((string)($_POST['end_at']??''))!=='';
                if(($startWasEntered && $data[':start_at']===null) || ($endWasEntered && $data[':end_at']===null) || ($data[':start_at']!==null && $data[':end_at']!==null && $data[':end_at']<=$data[':start_at'])){
                    redirect(\App\Tenancy\LeadRequestContext::url(\App\Services\AdminFilterMemoryService::withQuery($leadId?'/system/leads/edit?id='.$leadId:'/system/leads/create',['error'=>'appointment_time','return_to'=>$leadReturnTo])));
                }
                if(\App\Services\LeadCatalogService::isClosed(\App\Core\Database::pdo(), $statusCode)){$data[':follow_up_at']=null;}
                // v618: Ergebnis ist ein definiertes Auswahlfeld. Bei 'Neuen Termin vereinbaren'
                // ist eine Wiedervorlage fachlich erforderlich, damit der nächste Schritt nicht verloren geht.
                if($data[':result']==='Neuen Termin vereinbaren' && empty($data[':follow_up_at'])){
                    redirect(\App\Tenancy\LeadRequestContext::url(\App\Services\AdminFilterMemoryService::withQuery($leadId?'/system/leads/edit?id='.$leadId:'/system/leads/create',['error'=>'followup_required','return_to'=>$leadReturnTo])));
                }
                $wasExistingLead = $leadId > 0;
                $appointmentSnapshotBefore=$wasExistingLead?\App\Services\LeadAppointmentSnapshotService::snapshot($pdo,$leadId):[];
                try {
                $pdo->beginTransaction();
                if($leadAccess){
                    $leadBeforeWrite=$leadId?$leadAccess->requireRecord($leadId,true):null;
                    $leadAccess->requireCreate();
                    if($parentLeadId>0)$leadAccess->requireRecord($parentLeadId,true);
                    if($leadBeforeWrite){[$retainedOffer]=$leadAccess->retainProtectedReferences($leadBeforeWrite,(int)$data[':customer_id'],(int)($data[':offer_id']??0),0);$data[':offer_id']=$retainedOffer?:null;}
                    $leadAccess->validateReferences((int)$data[':customer_id'],(int)($data[':contact_id']??0),(int)($data[':customer_address_id']??0),(int)($data[':offer_id']??0),0,$leadBeforeWrite);
                    $leadAccess->requireResponsible((int)$data[':user_id'],$leadBeforeWrite?(int)($leadBeforeWrite['responsible_user_id']??0):null);
                }
                if($leadId){
                    $updateData=$data;
                    $updateData[':uid']=current_user_id();
                    $updateData[':id']=$leadId;
                    $updateData[':is_teams_meeting_keep_url']=$isTeamsMeeting;
                    $updateData[':is_teams_meeting_keep_id']=$isTeamsMeeting;
                    $leadAddressUpdateSql=$leadAddressColumnEnabled?',customer_address_id=:customer_address_id':'';
                    $pdo->prepare('UPDATE leads SET customer_id=:customer_id'.$leadAddressUpdateSql.',customer_contact_id=:contact_id,offer_id=:offer_id,responsible_user_id=:user_id,updated_by=:uid,lead_type_code=:type,status_code=:status,subject=:subject,location=:location,is_teams_meeting=:is_teams_meeting,teams_join_url=CASE WHEN :is_teams_meeting_keep_url=1 THEN teams_join_url ELSE NULL END,teams_online_meeting_id=CASE WHEN :is_teams_meeting_keep_id=1 THEN teams_online_meeting_id ELSE NULL END,description=:description,result_text=:result,start_at=:start_at,end_at=:end_at,follow_up_at=:follow_up_at,completed_at=:completed_at,updated_at=NOW() WHERE id=:id')->execute($updateData);
                }else{
                    $creatorId=current_user_id();
                    $insertData=$data;
                    $insertData[':created_by']=$creatorId;
                    $insertData[':updated_by']=$creatorId;
                    $newLeadSource=$parentLeadId>0?'lead_followup':'manual';
                    $newLeadSourceReference=$parentLeadId>0?'lead_followup:'.$parentLeadId.':'.bin2hex(random_bytes(8)):null;
                    $insertData[':source']=$newLeadSource;
                    $insertData[':source_reference']=$newLeadSourceReference;
                    $insertData[':parent_lead_id']=$parentLeadId?:null;
                    $leadAddressInsertColumn=$leadAddressColumnEnabled?',customer_address_id':'';
                    $leadAddressInsertValue=$leadAddressColumnEnabled?',:customer_address_id':'';
                    $leadTenantInsert = \App\Tenancy\LeadCreationTenant::parts($pdo, $parentLeadId > 0 ? 'lead' : 'manual', $parentLeadId);
                    $pdo->prepare('INSERT INTO leads (customer_id'.$leadTenantInsert['column'].''.$leadAddressInsertColumn.',customer_contact_id,offer_id,responsible_user_id,created_by,updated_by,lead_type_code,status_code,subject,location,is_teams_meeting,description,result_text,start_at,end_at,follow_up_at,completed_at,source,source_reference,parent_lead_id,created_at,updated_at) VALUES (:customer_id'.$leadTenantInsert['value'].''.$leadAddressInsertValue.',:contact_id,:offer_id,:user_id,:created_by,:updated_by,:type,:status,:subject,:location,:is_teams_meeting,:description,:result,:start_at,:end_at,:follow_up_at,:completed_at,:source,:source_reference,:parent_lead_id,NOW(),NOW())')->execute($insertData);

                    // v585: AuditedPDOStatement schreibt nach dem Lead-INSERT einen Audit-Datensatz.
                    // Dadurch kann PDO::lastInsertId() bereits die Audit-ID statt der Lead-ID liefern.
                    // Den gerade erzeugten Lead deshalb anhand seiner eindeutigen Insert-Signatur
                    // verifizieren und erst danach auf die Detailseite weiterleiten.
                    $candidateId=(int)$pdo->lastInsertId();
                    if($candidateId>0){
                        $verify=$pdo->prepare('SELECT id FROM leads WHERE id=:candidate_id AND customer_id=:candidate_customer AND created_by=:candidate_creator LIMIT 1');
                        $verify->execute([':candidate_id'=>$candidateId,':candidate_customer'=>$customer,':candidate_creator'=>$creatorId]);
                        $verified=$verify->fetchColumn();
                        $leadId=$verified!==false?(int)$verified:0;
                    }
                    if($leadId<1 && $newLeadSourceReference!==null){
                        $resolve=$pdo->prepare('SELECT id FROM leads WHERE source=:resolve_source AND source_reference=:resolve_reference LIMIT 1');
                        $resolve->execute([':resolve_source'=>$newLeadSource,':resolve_reference'=>$newLeadSourceReference]);
                        $leadId=(int)($resolve->fetchColumn() ?: 0);
                    }
                    if($leadId<1){
                        $resolve=$pdo->prepare('SELECT id FROM leads WHERE customer_id=:resolve_customer AND created_by=:resolve_creator AND lead_type_code=:resolve_type AND status_code=:resolve_status AND subject=:resolve_subject AND source=:resolve_source AND created_at >= (NOW() - INTERVAL 2 MINUTE) ORDER BY id DESC LIMIT 1');
                        $resolve->execute([
                            ':resolve_customer'=>$customer,
                            ':resolve_creator'=>$creatorId,
                            ':resolve_type'=>$type,
                            ':resolve_status'=>$statusCode,
                            ':resolve_subject'=>$subject,
                            ':resolve_source'=>$newLeadSource,
                        ]);
                        $leadId=(int)($resolve->fetchColumn() ?: 0);
                    }
                    if($leadId<1){
                        throw new RuntimeException('Der Lead wurde gespeichert, seine Datensatz-ID konnte jedoch nicht verifiziert werden.');
                    }
                }
                if($leadContactsPosted){
                    \App\Services\LeadContactService::validate($pdo,(int)$data[':customer_id'],$additionalContactIds);
                    \App\Services\LeadContactService::replace($pdo,$leadId,(int)($data[':contact_id']??0),$additionalContactIds,(int)(current_user_id()?:0));
                }
                \App\Services\LeadSalesPotentialService::save($pdo,$leadId,$salesPotentialValues);
                \App\Services\LeadReportOptionsService::save($pdo,$leadId,$reportOptions);
                $pdo->commit();
                } catch(Throwable $salesSaveError) {
                    if($pdo->inTransaction())$pdo->rollBack();
                    error_log('Lead master data and sales potential save failed: '.$salesSaveError->getMessage());
                    http_response_code(422);echo $this->render('leads/sales-potential-error',['message'=>'Der Lead konnte nicht gespeichert werden. Bitte erneut versuchen.']);return;
                }
                if(!$wasExistingLead && $parentLeadId>0 && $parentLead){
                    $currentUid=(int)(current_user_id() ?: 0);
                    $typeLabel=\App\Services\LeadCatalogService::typeLabel($type);
                    $parentLeadCompleted=false;
                    try{
                        $pdo->beginTransaction();
                        $leadAccess?->requireRecord($leadId,true);$leadAccess?->requireRecord($parentLeadId,true);
                        $pdo->prepare('INSERT INTO lead_entries (lead_id,user_id,entry_text,result_code,follow_up_at,created_at,updated_at) VALUES (:lead_id,:user_id,:entry_text,NULL,NULL,NOW(),NOW())')->execute([
                            ':lead_id'=>$parentLeadId,
                            ':user_id'=>$currentUid?:null,
                            ':entry_text'=>'Folgelead erstellt: '.$typeLabel.' · '.$subject.' · Lead #'.$leadId,
                        ]);
                        $pdo->prepare('INSERT INTO lead_entries (lead_id,user_id,entry_text,result_code,follow_up_at,created_at,updated_at) VALUES (:lead_id,:user_id,:entry_text,NULL,NULL,NOW(),NOW())')->execute([
                            ':lead_id'=>$leadId,
                            ':user_id'=>$currentUid?:null,
                            ':entry_text'=>'Entstanden aus Lead #'.$parentLeadId.' „'.(string)($parentLead['subject'] ?? '').'“.',
                        ]);
                        if($completeParentLead){
                            $pdo->prepare('UPDATE leads SET status_code=:status_code,follow_up_at=NULL,completed_at=NOW(),updated_by=:updated_by,updated_at=NOW() WHERE id=:lead_id')->execute([
                                ':status_code'=>'completed',
                                ':updated_by'=>$currentUid?:null,
                                ':lead_id'=>$parentLeadId,
                            ]);
                            $pdo->prepare('INSERT INTO lead_entries (lead_id,user_id,entry_text,result_code,follow_up_at,created_at,updated_at) VALUES (:lead_id,:user_id,:entry_text,NULL,NULL,NOW(),NOW())')->execute([
                                ':lead_id'=>$parentLeadId,
                                ':user_id'=>$currentUid?:null,
                                ':entry_text'=>'Beim Erstellen von Folgelead #'.$leadId.' auf „Erledigt“ gesetzt.',
                            ]);
                        }else{
                            $pdo->prepare('UPDATE leads SET updated_by=:updated_by,updated_at=NOW() WHERE id=:lead_id')->execute([':updated_by'=>$currentUid?:null,':lead_id'=>$parentLeadId]);
                        }
                        $pdo->commit();
                        $parentLeadCompleted=$completeParentLead;
                    }catch(Throwable $relationError){
                        if($pdo->inTransaction()){$pdo->rollBack();}
                        Audit::log('lead.followup.link_history_failed',$currentUid?:null,'lead',(string)$leadId,['parent_lead_id'=>$parentLeadId,'error'=>$relationError->getMessage()]);
                    }
                    Audit::log('lead.followup.created',$currentUid?:null,'lead',(string)$leadId,['parent_lead_id'=>$parentLeadId,'type'=>$type,'customer_id'=>$customer]);
                    if($parentLeadCompleted){
                        Audit::log('lead.followup.parent_completed',$currentUid?:null,'lead',(string)$parentLeadId,[
                            'followup_lead_id'=>$leadId,
                            'before'=>['status_code'=>(string)($parentLead['status_code'] ?? ''),'follow_up_at'=>$parentLead['follow_up_at'] ?? null],
                            'after'=>['status_code'=>'completed','follow_up_at'=>null],
                        ]);
                        try{
                            \App\Services\LeadFollowUpCalendarService::sync(\current_user_id(), $_SERVER, $pdo,$parentLeadId,false);
                        }catch(Throwable $followupCalendarError){
                            Audit::log('lead.followup.parent_calendar_sync_failed',$currentUid?:null,'lead',(string)$parentLeadId,['followup_lead_id'=>$leadId,'error'=>$followupCalendarError->getMessage()]);
                        }
                    }
                }
                $createUploadResult=\App\Services\LeadDocumentStorageService::upload($pdo,$leadId,$_FILES['documents']??null,current_user_id());
                if($createUploadResult['count']>0 || $createUploadResult['errors']){
                    Audit::log('lead.documents.uploaded',current_user_id(),'lead',(string)$leadId,['count'=>$createUploadResult['count'],'errors'=>$createUploadResult['errors'],'source'=>$leadId?'lead_form':'lead_create']);
                }
                \App\Services\LeadAttendeeService::save(\current_user_id(), $pdo,$leadId,$_POST);
                $appointmentSnapshotAfter=\App\Services\LeadAppointmentSnapshotService::snapshot($pdo,$leadId);
                $appointmentRelevant=($type==='appointment'||(($appointmentSnapshotBefore['lead_type_code']??'')==='appointment'));
                $appointmentChanged=!$wasExistingLead || ($appointmentRelevant && !hash_equals(
                    \App\Services\LeadAppointmentSnapshotService::hash($appointmentSnapshotBefore),
                    \App\Services\LeadAppointmentSnapshotService::hash($appointmentSnapshotAfter)
                ));
                \App\Services\LeadCalendarSyncService::sync(\current_user_id(), $_SERVER, $pdo,$leadId,false,$appointmentChanged);
                Audit::log('lead.saved',current_user_id(),'lead',(string)$leadId,['customer_id'=>$customer,'customer_address_id'=>$customerAddressId?:null,'type'=>$type,'status'=>$statusCode,'parent_lead_id'=>$parentLeadId?:null,'report_options'=>$reportOptions,'sales_potential'=>$salesPotentialValues]);
                \App\Services\LeadResponsibleNotificationService::notify($pdo,$leadId,current_user_id(),($wasExistingLead ? 'Lead-Stammdaten gespeichert bzw. aktualisiert.' : ($parentLeadId>0?'Folgelead angelegt und zugewiesen.':'Lead angelegt und zugewiesen.')), created:!$wasExistingLead, before:$notificationBefore);
                if((string)($_POST['save_action']??'save')==='save_close'){
                    redirect(\App\Tenancy\LeadRequestContext::url(\App\Services\AdminFilterMemoryService::withQuery($leadReturnTo,['saved'=>'1']).'#lead-'.$leadId));
                }
                $redirectUrl='/system/leads/show?id='.$leadId.'&saved=1'.(!$wasExistingLead && $parentLeadId>0?'&followup_lead_created=1':'').(!empty($parentLeadCompleted)?'&parent_lead_completed=1':'');
                if($createUploadResult['count']>0)$redirectUrl.='&documents_uploaded='.(int)$createUploadResult['count'];
                if($createUploadResult['errors'])$redirectUrl.='&document_error='.urlencode(implode(' | ',$createUploadResult['errors']));
                redirect(\App\Tenancy\LeadRequestContext::url($redirectUrl));
            }
            // v580: Formular-Daten schema-tolerant laden. Installationen mit älteren
            // Tabellenständen dürfen nicht durch optionale Filter-/Anzeigespalten mit HTTP 500 abbrechen.
            // v581: \App\Core\DatabaseSchema::cachedColumns() liefert ein assoziatives Set [spaltenname => true].
            // Deshalb immer isset() verwenden. in_array() führte dazu, dass vorhandene
            // Spalten als fehlend galten und ungültige Fallback-SQLs erzeugt wurden.
            $leadFormErrors=[];
            $safeFetchAll=function(string $sql, string $context) use ($pdo, &$leadFormErrors): array {
                try {
                    $stmt=$pdo->query($sql);
                    return $stmt ? $stmt->fetchAll() : [];
                } catch (Throwable $e) {
                    $leadFormErrors[]=$context.': '.$e->getMessage();
                    error_log('Lead create '.$context.' failed: '.$e->getMessage());
                    return [];
                }
            };

            $customerCols=\App\Core\DatabaseSchema::cachedColumns($pdo,'customers');
            $customerNumberExpr=isset($customerCols['main_customer_number'])?'`main_customer_number`':'NULL AS `main_customer_number`';
            $customerStreetExpr=isset($customerCols['street'])?'`street`':'NULL AS `street`';
            $customerZipExpr=isset($customerCols['zip'])?'`zip`':'NULL AS `zip`';
            $customerCityExpr=isset($customerCols['city'])?'`city`':'NULL AS `city`';
            $customerCountryExpr=isset($customerCols['country_code'])?'`country_code`':'NULL AS `country_code`';
            $customerWhere=isset($customerCols['status'])?" WHERE `status`<>'archived'":'';
            $customerOrder=isset($customerCols['name'])?'`name` ASC':'`id` ASC';
            $customers=[];

            $offerCols=\App\Core\DatabaseSchema::cachedColumns($pdo,'offers');
            $offerTitleExpr=isset($offerCols['title'])?'`title`':'NULL AS `title`';
            $offerNumberExpr=isset($offerCols['offer_number'])?'`offer_number`':'NULL AS `offer_number`';
            $offerOrder=isset($offerCols['created_at'])?'`created_at` DESC':'`id` DESC';
            $offers=$leadAccess?$leadAccess->offerOptions(null,1000):$safeFetchAll('SELECT `id`,`customer_id`,'.$offerNumberExpr.','.$offerTitleExpr.' FROM `offers` ORDER BY '.$offerOrder.' LIMIT 1000','Angebote laden');

            $userCols=\App\Core\DatabaseSchema::cachedColumns($pdo,'users');
            $userNameExpr=isset($userCols['name'])?'`name`':(isset($userCols['username'])?'`username` AS `name`':"CONCAT('User #',`id`) AS `name`");
            $userEmailExpr=isset($userCols['email'])?'`email`':'NULL AS `email`';
            $userWhere=isset($userCols['status'])?" WHERE `status`='active'":'';
            $users=$safeFetchAll('SELECT `id`,'.$userNameExpr.','.$userEmailExpr.','.\App\Services\PersonNameQueryService::columns($pdo,'users').' FROM `users`'.$userWhere.' ORDER BY `name` ASC','Benutzer laden');
            if($leadAccess){$formAllowed=\App\Tenancy\TenantScopeReadFilter::userIds($pdo,$leadAccess->tenant,'leads');$formAllowed[(int)($lead['responsible_user_id']??0)]=true;$users=array_values(array_filter($users,static fn(array $u):bool=>isset($formAllowed[(int)$u['id']])));}

            $contacts=[];
            if(\App\Core\DatabaseSchema::cachedTableExists($pdo,'customer_contacts')){
                $contactCols=\App\Core\DatabaseSchema::cachedColumns($pdo,'customer_contacts');
                $contactFirst=isset($contactCols['first_name'])?'`first_name`':'NULL AS `first_name`';
                $contactLast=isset($contactCols['last_name'])?'`last_name`':'NULL AS `last_name`';
                $contactEmail=isset($contactCols['email'])?'`email`':'NULL AS `email`';
                $contactPosition=isset($contactCols['position'])?'`position`':'NULL AS `position`';
                $contactPhone=isset($contactCols['phone'])?'`phone`':'NULL AS `phone`';
                $contactMobile=isset($contactCols['mobile'])?'`mobile`':'NULL AS `mobile`';
                $contactWhere=isset($contactCols['status'])?" WHERE `status`='active'":'';
                $contactOrder=isset($contactCols['last_name'])?'`last_name`,`first_name`':'`id`';
                $contacts=[];
            }
            $customerAddresses=[];
            if(\App\Core\DatabaseSchema::cachedTableExists($pdo,'customer_addresses')){
                $addressCols=\App\Core\DatabaseSchema::cachedColumns($pdo,'customer_addresses');
                $addressLabel=isset($addressCols['label'])?'`label`':'NULL AS `label`';
                $addressName=isset($addressCols['name'])?'`name`':'NULL AS `name`';
                $addressStreet=isset($addressCols['street'])?'`street`':'NULL AS `street`';
                $addressZip=isset($addressCols['zip'])?'`zip`':'NULL AS `zip`';
                $addressCity=isset($addressCols['city'])?'`city`':'NULL AS `city`';
                $addressCountry=isset($addressCols['country_code'])?'`country_code`':'NULL AS `country_code`';
                $addressType=isset($addressCols['address_type'])?'`address_type`':'NULL AS `address_type`';
                $addressDefault=isset($addressCols['is_default'])?'`is_default`':'0 AS `is_default`';
                $addressWhere=isset($addressCols['status'])?" WHERE `status`<>'archived'":'';
                $customerAddresses=[];
            }
            $leadAddressTypeLabels=\App\Services\CustomerAddressService::typeLabels();
            $buildLeadAddressPayload=static function(array $customerRows,array $addressRows) use($leadAddressTypeLabels):array{
                $payload=[];
                // Die Hauptadresse liegt direkt in customers; NULL bleibt die
                // persistierte Kennzeichnung für diese Adresse.
                foreach($customerRows as $customerRow){
                    $parts=array_values(array_filter([
                        trim((string)($customerRow['name']??'')),
                        trim((string)($customerRow['street']??'')),
                        trim((string)($customerRow['zip']??'').' '.(string)($customerRow['city']??'')),
                        trim((string)($customerRow['country_code']??'')),
                    ],static fn(string $value):bool=>$value!==''));
                    $formatted=implode(', ',$parts);
                    if($formatted!==''){$payload[]=['id'=>'main-'.(int)($customerRow['id']??0),'customer_address_id'=>null,'customer_id'=>(int)($customerRow['id']??0),'label'=>'Hauptadresse','type'=>'main','formatted'=>$formatted,'value'=>$formatted,'is_default'=>true];}
                }
                foreach($addressRows as $addr){
                    $parts=array_values(array_filter([
                        trim((string)($addr['name']??'')),
                        trim((string)($addr['street']??'')),
                        trim((string)($addr['zip']??'').' '.(string)($addr['city']??'')),
                        trim((string)($addr['country_code']??'')),
                    ],static fn(string $value):bool=>$value!==''));
                    $formatted=implode(', ',$parts);
                    if($formatted==='')continue;
                    $addressTypeCode=trim((string)($addr['address_type']??''));
                    $typeLabel=$leadAddressTypeLabels[$addressTypeCode]??($addressTypeCode!==''?$addressTypeCode:'Adresse');
                    $customLabel=trim((string)($addr['label']??''));
                    $label=$customLabel!==''?$typeLabel.' · '.$customLabel:$typeLabel;
                    $payload[]=['id'=>(int)($addr['id']??0),'customer_address_id'=>(int)($addr['id']??0),'customer_id'=>(int)($addr['customer_id']??0),'label'=>$label,'type'=>$addressTypeCode,'formatted'=>$formatted,'value'=>$formatted,'is_default'=>!empty($addr['is_default'])];
                }
                return $payload;
            };
            $formParentLead=null;
            $formParentLeadId=0;
            if(!$leadId && \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'leads','parent_lead_id')){
                $formParentLeadId=(int)($_GET['parent_lead_id'] ?? 0);
                if($formParentLeadId>0){
                    $formParentAddressSelect=\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'leads','customer_address_id')?',l.customer_address_id':'';
                    $leadAccess?->requireRecord($formParentLeadId);
                    $formParentStmt=$pdo->prepare('SELECT l.id,l.customer_id'.$formParentAddressSelect.',l.customer_contact_id,l.offer_id,l.responsible_user_id,l.subject,l.lead_type_code,l.status_code,c.name customer_name FROM leads l LEFT JOIN customers c ON c.id=l.customer_id WHERE l.id=:parent_id LIMIT 1');
                    $formParentStmt->execute([':parent_id'=>$formParentLeadId]);
                    $formParentLead=$formParentStmt->fetch() ?: null;
                    if(!$formParentLead){$formParentLeadId=0;}
                }
            }
            $defaultLeadType=(string)($_GET['type'] ?? ($formParentLeadId>0?'appointment':'phone'));
            if(!array_key_exists($defaultLeadType,\App\Services\LeadCatalogService::types())){$defaultLeadType='phone';}
            $r=$lead?:[
                'customer_id'=>$formParentLead?(int)$formParentLead['customer_id']:(int)($_GET['customer_id']??0),
                'customer_address_id'=>$formParentLead?(int)($formParentLead['customer_address_id']??0):(int)($_GET['customer_address_id']??0),
                'customer_contact_id'=>$formParentLead?(int)($formParentLead['customer_contact_id']??0):(int)($_GET['customer_contact_id']??0),
                'offer_id'=>$formParentLead?(int)($formParentLead['offer_id']??0):(int)($_GET['offer_id']??0),
                'responsible_user_id'=>$formParentLead?(int)($formParentLead['responsible_user_id']??0):current_user_id(),
                'lead_type_code'=>$defaultLeadType,
                'status_code'=>$defaultLeadType==='appointment'?'planned':'open',
                'subject'=>$formParentLead?('Folgeaktivität zu: '.(string)$formParentLead['subject']):'',
                'location'=>'','is_teams_meeting'=>0,'teams_join_url'=>null,'description'=>'',
                'start_at'=>$formParentLeadId>0 && $defaultLeadType==='appointment'?date('Y-m-d 09:00:00',strtotime('+1 day')):date('Y-m-d H:i:s'),
                'end_at'=>$formParentLeadId>0 && $defaultLeadType==='appointment'?date('Y-m-d 10:00:00',strtotime('+1 day')):'',
                'follow_up_at'=>'',
            ];
            $initialCustomerIds=array_values(array_unique(array_filter([(int)($r['customer_id']??0)], static fn(int $id): bool => $id>0)));
            if($initialCustomerIds){
                $customers=$safeFetchAll('SELECT `id`,`name`,'.$customerNumberExpr.','.$customerStreetExpr.','.$customerZipExpr.','.$customerCityExpr.','.$customerCountryExpr.' FROM `customers` WHERE `id` IN ('.implode(',',array_map('intval',$initialCustomerIds)).') ORDER BY '.$customerOrder,'Ausgewählten Kunden laden');
            }
            $leadFormContactsEnabled=\App\Services\LeadContactService::enabled($pdo);
            $leadFormAdditionalContactIds=$leadFormContactsEnabled?\App\Services\LeadContactService::additionalIds($pdo,$leadId?:(int)($formParentLead['id']??0)):[];
            if(\App\Core\DatabaseSchema::cachedTableExists($pdo,'customer_contacts')){
                $initialContactWhere=[];
                $initialContactIds=array_values(array_unique(array_filter([(int)($r['customer_contact_id']??0),...$leadFormAdditionalContactIds], static fn(int $id): bool => $id>0)));
                if($initialContactIds){$initialContactWhere[]='`id` IN ('.implode(',',array_map('intval',$initialContactIds)).')';}
                if((int)($r['customer_id']??0)>0){$initialContactWhere[]='`customer_id`='.(int)$r['customer_id'];}
                if($initialContactWhere){
                    // Funktionspostfächer weder als Ansprechpartner noch als Termin-Teilnehmer anbieten (Nutzerauftrag 19.11.2026);
                    // bereits gespeicherte Zuordnungen bleiben sichtbar.
                    $functionMailboxSql=\App\Services\CustomerContactFunctionMailbox::selectionFilterSql($pdo,'');
                    if($functionMailboxSql!==''){$functionMailboxSql=' AND (COALESCE(`is_function_mailbox`,0)=0'.($initialContactIds?' OR `id` IN ('.implode(',',array_map('intval',$initialContactIds)).')':'').')';}
                    $contacts=$safeFetchAll('SELECT `id`,`customer_id`,'.$contactFirst.','.$contactLast.','.$contactEmail.','.$contactPosition.','.$contactPhone.','.$contactMobile.' FROM `customer_contacts` WHERE ('.implode(' OR ',$initialContactWhere).')'.$functionMailboxSql.' ORDER BY '.$contactOrder.' LIMIT 200','Ausgewählte Ansprechpartner laden');
                }
            }
            if(\App\Core\DatabaseSchema::cachedTableExists($pdo,'customer_addresses') && (int)($r['customer_id']??0)>0){
                $customerAddresses=$safeFetchAll('SELECT `id`,`customer_id`,'.$addressLabel.','.$addressName.','.$addressStreet.','.$addressZip.','.$addressCity.','.$addressCountry.','.$addressType.','.$addressDefault.' FROM `customer_addresses` WHERE `customer_id`='.(int)$r['customer_id'].' ORDER BY `customer_id`, `is_default` DESC, `address_type`, `city`, `label`','Kundenadressen laden');
            }
            $leadAddressPayload=$buildLeadAddressPayload($customers,$customerAddresses);
            $leadAttendees=$leadId?\App\Services\LeadAttendeeService::load($pdo,$leadId):[];
            $selectedAttendeeUsers=[];$selectedAttendeeContacts=[];$externalAttendeeLines=[];
            foreach($leadAttendees as $att){$attType=(string)($att['attendee_type']??'external');if($attType==='internal_user'&&!empty($att['reference_id']))$selectedAttendeeUsers[]=(int)$att['reference_id'];elseif($attType==='customer_contact'&&!empty($att['reference_id']))$selectedAttendeeContacts[]=(int)$att['reference_id'];else{$line=trim((string)($att['display_name']??''));$email=trim((string)($att['email']??''));$externalAttendeeLines[]=$line!==''?$line.' <'.$email.'>':$email;}}
            page_start($leadId?'Lead bearbeiten':($formParentLeadId>0?'Folgelead erstellen':'Neuer Lead'),$formParentLeadId>0?'Kunde, Ansprechpartner und Bezug aus dem Ausgangslead werden übernommen.':'Telefonat, Termin oder Mail kundenbezogen erfassen.');
            if(($_GET['error'] ?? '')==='followup_required'){ echo Ui::alert('Bitte eine Wiedervorlage eintragen, wenn als Ergebnis „Neuen Termin vereinbaren“ gewählt wurde.', 'danger', 'Eingabe prüfen'); }
            elseif(($_GET['error'] ?? '')==='contact_selection'){ echo Ui::alert('Bitte den Ansprechpartner aus der Trefferliste auswählen oder das Suchfeld leeren.', 'danger', 'Eingabe prüfen'); }
            elseif(($_GET['error'] ?? '')==='contact_customer'){ echo Ui::alert('Alle Ansprechpartner müssen zum ausgewählten Unternehmen gehören.', 'danger', 'Eingabe prüfen'); }
            elseif(($_GET['error'] ?? '')==='address_selection'){ echo Ui::alert('Bitte eine Adresse des ausgewählten Unternehmens verwenden.', 'danger', 'Eingabe prüfen'); }
            elseif(($_GET['error'] ?? '')==='appointment_time'){ echo Ui::alert('Bitte gültige Uhrzeiten eingeben. Das Ende muss nach dem Beginn liegen.', 'danger', 'Eingabe prüfen'); }
            elseif(($_GET['error'] ?? '')==='validation'){ echo Ui::alert('Bitte mindestens Unternehmen und Betreff ausfüllen.', 'danger', 'Eingabe prüfen'); }
            if($leadFormErrors){
                echo Ui::alert(implode(' | ',$leadFormErrors), 'danger', 'Einige Formulardaten konnten nicht geladen werden');
            }
            if($formParentLead){
                echo '<div class="wc-alert wc-alert--info" role="status"><span aria-hidden="true" uk-icon="link"></span><div class="w-lead-parent-banner"><div><strong>Folgelead zu Lead #'.(int)$formParentLead['id'].'</strong><div class="w-small">'.e((string)$formParentLead['subject']).' · '.e((string)($formParentLead['customer_name']??'')).'</div></div>'.Ui::button('Ausgangslead öffnen', $leadUrl('/system/leads/show?id='.(int)$formParentLead['id']), 'secondary', 'arrow-right', ['class'=>'wc-button--small','target'=>'_blank']).'</div></div>';
            }
            echo '<link rel="stylesheet" href="/assets/admin/leads.css?v=11">';
            $leadAddressJson=json_encode($leadAddressPayload, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            if(!is_string($leadAddressJson))$leadAddressJson='[]';
            $leadAddressJson=str_replace(['</script','</SCRIPT'],['<\/script','<\/SCRIPT'],$leadAddressJson);
            echo '<script type="application/json" id="leadCustomerAddressData">'.$leadAddressJson.'</script>';

            $leadCustomerNameMap=[];
            foreach($customers as $customerRow){$leadCustomerNameMap[(int)($customerRow['id']??0)]=(string)($customerRow['name']??'');}
            $leadTypeIconMap=['phone'=>'receiver','appointment'=>'calendar','mail'=>'mail','request'=>'file-text','comment'=>'comments','introduction'=>'users','offer_sent'=>'forward'];
            $leadTypeHelpMap=['phone'=>'Gespräch dokumentieren','appointment'=>'Termin planen','mail'=>'Korrespondenz erfassen','request'=>'Anfrage bearbeiten','comment'=>'Kommentar festhalten','introduction'=>'Vorstellung dokumentieren','offer_sent'=>'Versand protokollieren'];

            echo '<form method="post" enctype="multipart/form-data" class="w-form-panel w-lead-create-shell" id="leadEditorForm" autocomplete="off">'.csrf_field().\App\Tenancy\LeadRequestContext::formFields($pdo).'<input type="hidden" name="id" value="'.(int)$leadId.'"><input type="hidden" name="parent_lead_id" value="'.(int)$formParentLeadId.'">'.($formParentLeadId>0?'<input type="hidden" name="complete_parent_lead" id="completeParentLead" value="" data-confirm-message="'.e('Soll der Ausgangslead #'.$formParentLeadId.' nach dem Erstellen dieses Folgeleads auf „Erledigt“ gesetzt werden?').'">':'').'<input type="hidden" name="return_to" value="'.e($leadReturnTo).'">';
            $mailInboxUrl = '/system/leads/mail-inbox';
            if ((int)($r['customer_id'] ?? 0) > 0) {
                $mailInboxUrl .= '?customer_id='.(int)$r['customer_id'];
            }
            $mailInboxAction = (!$leadId && $formParentLeadId < 1)
                ? Ui::button('Mail aus Usermailbox einlesen', $leadUrl($mailInboxUrl), 'secondary', 'mail', ['class'=>'wc-button--small'])
                : '';
            echo '<div class="wc-actionbar w-lead-editor-toolbar"><div class="w-lead-editor-toolbar__copy"><h2>'.($leadId?'Lead bearbeiten':($formParentLeadId>0?'Folgelead erstellen':'Lead erfassen')).'</h2><p>'.($formParentLeadId>0?'Bezug und Stammdaten des Ausgangsleads sind vorbelegt.':'Kunde, Aktivität und nächsten Schritt erfassen.').'</p></div><div class="w-lead-editor-toolbar__actions">'.$mailInboxAction.Ui::button('Lead-Liste', $leadReturnTo, 'secondary', 'list', ['class'=>'wc-button--small']).Ui::button('Kalender', $leadUrl('/system/leads/calendar'), 'secondary', 'calendar', ['class'=>'wc-button--small']).'</div></div>';
            echo '<div class="w-lead-validation" id="leadFormValidation" role="alert" aria-live="assertive"></div>';
            echo '<div class="w-lead-editor-layout"><main class="w-lead-editor-main"><nav class="w-lead-flow" aria-label="Schritte der Lead-Erfassung"><div class="w-lead-flow__item is-active" data-flow-step="customer"><span class="w-lead-flow__number">1</span><div><strong>Kunde & Kontakt</strong><span>Geschäftsbeziehung zuordnen</span></div></div><div class="w-lead-flow__item" data-flow-step="activity"><span class="w-lead-flow__number">2</span><div><strong>Aktivität</strong><span>Inhalt und Leadart erfassen</span></div></div><div class="w-lead-flow__item" data-flow-step="planning"><span class="w-lead-flow__number">3</span><div><strong>Nächster Schritt</strong><span>Zeit und Status festlegen</span></div></div></nav>';

            echo '<section class="wc-section w-lead-stage" data-stage="customer" aria-labelledby="leadCustomerSectionTitle"><header class="wc-section__header"><span class="wc-section__icon" aria-hidden="true" uk-icon="users"></span><div class="wc-section__heading"><h3 class="wc-section__title" id="leadCustomerSectionTitle">Kunde und Ansprechpartner</h3><p class="wc-section__subtitle">Die Auswahl steuert Angebote, Adressen und die spätere Kundenhistorie. Beide Felder arbeiten als Livesuche.</p></div></header><div class="wc-section__body"><div class="w-lead-entity-grid">';
            echo '<div class="w-lead-entity-field" id="leadCustomerPicker"><div class="w-lead-field-label"><label for="leadCustomerFilter">Unternehmen *</label><span class="w-lead-live-badge"><span uk-icon="icon: search; ratio: .65"></span> Livesuche</span></div><div class="w-lead-search-control"><span class="w-lead-search-control__icon" uk-icon="search"></span><input class="uk-input" type="search" id="leadCustomerFilter" autocomplete="off" placeholder="Firmenname, Kundennummer oder Ort …" aria-autocomplete="list" aria-controls="leadCustomerResults" aria-required="true"'.($formParentLead?' readonly aria-readonly="true"':'').'><button class="w-lead-search-clear" type="button" id="leadCustomerClear" aria-label="Unternehmen entfernen"'.($formParentLead?' disabled':'').'><span uk-icon="close"></span></button></div><div class="w-lead-live-results" id="leadCustomerResults" role="listbox"></div><div class="w-lead-selected-value" id="leadCustomerSelected" aria-live="polite"></div><select class="w-lead-hidden-select" name="customer_id" id="leadCustomer" aria-hidden="true" tabindex="-1"><option value="">Bitte wählen</option>';
            foreach($customers as $x){
                $customerName=trim((string)($x['name']??''));$customerNumber=trim((string)($x['main_customer_number']??''));$customerCity=trim((string)($x['city']??''));$customerStreet=trim((string)($x['street']??''));$customerZip=trim((string)($x['zip']??''));$customerCountry=trim((string)($x['country_code']??''));
                $customerLabel=$customerName.($customerNumber!==''?' · '.$customerNumber:'');$customerAddress=trim($customerStreet.' · '.trim($customerZip.' '.$customerCity),' ·');$customerSearch=mb_strtolower(implode(' ',array_filter([$customerName,$customerNumber,$customerStreet,$customerZip,$customerCity,$customerCountry])),'UTF-8');
                echo '<option value="'.(int)$x['id'].'" data-search="'.e($customerSearch).'" data-name="'.e($customerName).'" data-number="'.e($customerNumber).'" data-city="'.e($customerCity).'" data-address="'.e($customerAddress).'"'.selected((string)$r['customer_id'],(string)$x['id']).'>'.e($customerLabel).'</option>';
            }
            echo '</select><div class="w-lead-help">'.($formParentLead?'Das Unternehmen ist durch den Ausgangslead verbindlich vorgegeben.':'Tippen genügt. Die Trefferliste reagiert sofort.').'</div></div>';

            echo '<div class="w-lead-entity-field" id="leadContactPicker"><div class="w-lead-field-label"><label for="leadContactFilter">Ansprechpartner</label><span class="w-lead-live-badge"><span uk-icon="icon: search; ratio: .65"></span> Livesuche</span></div><div class="w-lead-search-control"><span class="w-lead-search-control__icon" uk-icon="user"></span><input class="uk-input" type="search" id="leadContactFilter" name="customer_contact_lookup" autocomplete="off" placeholder="Name, E-Mail oder Telefon …" aria-autocomplete="list" aria-controls="leadContactResults"><button class="w-lead-search-clear" type="button" id="leadContactClear" aria-label="Ansprechpartner entfernen"><span uk-icon="close"></span></button></div><div class="w-lead-live-results" id="leadContactResults" role="listbox"></div><div class="w-lead-selected-value" id="leadContactSelected" aria-live="polite"></div>'.($leadFormContactsEnabled?'<div id="leadAdditionalContactsSelected" aria-live="polite"></div><div id="leadAdditionalContactInputs" hidden><input type="hidden" name="'.\App\Services\LeadContactService::MARKER.'" value="1">'.implode('',array_map(static fn(int $id): string => '<input type="hidden" name="'.\App\Services\LeadContactService::FIELD.'[]" value="'.$id.'">',$leadFormAdditionalContactIds)).'</div>':'').'<select class="w-lead-hidden-select" name="customer_contact_id" id="leadContact" aria-hidden="true" tabindex="-1"><option value="">Keiner</option>';
            foreach(\App\Services\PersonNameService::forList($contacts) as $x){
                $contactName=\App\Services\PersonNameService::listLabel($x);$contactEmail=trim((string)($x['email']??''));$contactPosition=trim((string)($x['position']??''));$contactPhone=trim((string)(($x['mobile']??'')?:($x['phone']??'')));$contactCustomerName=$leadCustomerNameMap[(int)($x['customer_id']??0)]??'';
                $contactLabel=$contactName.($contactEmail!==''?' · '.$contactEmail:'');$contactSearch=mb_strtolower(implode(' ',array_filter([$contactName,$contactEmail,$contactPosition,$contactPhone,$contactCustomerName])),'UTF-8');
                echo '<option data-customer="'.(int)$x['customer_id'].'" data-customer-name="'.e($contactCustomerName).'" data-search="'.e($contactSearch).'" data-name="'.e($contactName).'" data-email="'.e($contactEmail).'" data-position="'.e($contactPosition).'" data-phone="'.e($contactPhone).'" value="'.(int)$x['id'].'"'.selected((string)$r['customer_contact_id'],(string)$x['id']).'>'.e($contactLabel).'</option>';
            }
            echo '</select><div class="w-lead-help">Die Kontaktwahl setzt das zugehörige Unternehmen automatisch. Ein Ansprechpartner muss aus der Trefferliste übernommen werden.</div></div></div>';
            echo '<div class="w-lead-core-grid uk-margin-top"><div class="w-lead-field w-lead-field--full"><label for="leadCustomerAddress">Kundenadresse / Niederlassung</label><select class="uk-select" name="customer_address_id" id="leadCustomerAddress">';
            $renderedMainAddress=false;
            foreach($leadAddressPayload as $addressOption){
                $addressId=(int)($addressOption['customer_address_id']??0);
                if($addressId===0){$renderedMainAddress=true;}
                echo '<option value="'.($addressId>0?$addressId:'').'" data-formatted="'.e((string)($addressOption['formatted']??'')).'"'.selected((string)($r['customer_address_id']??0),(string)$addressId).'>'.e((string)($addressOption['label']??'Adresse').' · '.(string)($addressOption['formatted']??'')).'</option>';
            }
            if(!$renderedMainAddress){echo '<option value=""'.selected((string)($r['customer_address_id']??0),'').'>Hauptadresse</option>';}
            echo '</select><div class="w-lead-help">Die gewählte Niederlassung oder Projektadresse bleibt am Lead gespeichert. Ohne Auswahl gilt die Hauptadresse.</div></div><div class="w-lead-field"><label for="leadOffer">Angebot zuordnen</label><select class="uk-select" name="offer_id" id="leadOffer"><option value="">Kein Angebot</option>';
            foreach($offers as $x){$offerLabel=trim((string)($x['offer_number']??'').' · '.(string)($x['title']??''),' ·');echo '<option data-customer="'.(int)$x['customer_id'].'" value="'.(int)$x['id'].'"'.selected((string)$r['offer_id'],(string)$x['id']).'>'.e($offerLabel).'</option>';}
            echo '</select><div class="w-lead-help">Nach Auswahl eines Unternehmens werden nur passende Angebote gezeigt.</div></div><div class="w-lead-field"><label for="leadResponsibleUser">Verantwortlicher User *</label><select class="uk-select" name="responsible_user_id" id="leadResponsibleUser">';
            foreach(\App\Services\PersonNameService::forList($users) as $x){echo '<option value="'.(int)$x['id'].'"'.selected((string)$r['responsible_user_id'],(string)$x['id']).'>'.e($x['name']).'</option>';}
            echo '</select><div class="w-lead-help">Dieser Benutzer erhält die Zuordnung und interne Benachrichtigung.</div></div></div></div></section>';

            echo '<section class="wc-section w-lead-stage" data-stage="activity" aria-labelledby="leadActivitySectionTitle"><header class="wc-section__header"><span class="wc-section__icon" aria-hidden="true" uk-icon="comments"></span><div class="wc-section__heading"><h3 class="wc-section__title" id="leadActivitySectionTitle">Aktivität erfassen</h3><p class="wc-section__subtitle">Leadart, Betreff und Inhalt so dokumentieren, dass der Vorgang später sofort verständlich ist.</p></div></header><div class="wc-section__body"><div class="w-lead-field w-lead-field--full"><label>Leadart *</label><select class="w-lead-type-native" name="lead_type_code" id="leadTypeSelect" tabindex="-1" aria-hidden="true">';
            foreach(\App\Services\LeadCatalogService::types() as $k=>$v){echo '<option value="'.e($k).'"'.selected($r['lead_type_code'],$k).'>'.e($v).'</option>';}
            echo '</select><div class="w-lead-type-grid" id="leadTypeCards">';
            foreach(\App\Services\LeadCatalogService::types() as $k=>$v){$icon=$leadTypeIconMap[$k]??'bolt';$help=$leadTypeHelpMap[$k]??'Aktivität erfassen';echo '<button type="button" class="w-lead-type-card'.(((string)$r['lead_type_code']===(string)$k)?' is-active':'').'" data-lead-type="'.e($k).'" aria-pressed="'.(((string)$r['lead_type_code']===(string)$k)?'true':'false').'"><span class="w-lead-type-card__icon" uk-icon="'.e($icon).'"></span><span><strong>'.e($v).'</strong><span>'.e($help).'</span></span></button>';}
            echo '</div></div><div class="w-lead-core-grid uk-margin-top"><div class="w-lead-field w-lead-field--full"><label for="leadSubject">Betreff *</label><input class="uk-input" id="leadSubject" name="subject" value="'.e($r['subject']).'" autocomplete="off" autocorrect="off" aria-required="true" placeholder="z. B. Angebotsnachfassung Stückgut Österreich"></div><div class="w-lead-field w-lead-field--full"><label for="leadDescription">Beschreibung / Gesprächsnotiz</label><textarea class="uk-textarea" id="leadDescription" name="description" rows="6" data-editorjs="off" data-plain-text="1" placeholder="Gespräch, Bedarf, Vereinbarung und nächste Schritte festhalten …">'.e(\App\Services\LeadContentService::text($r['description']??'')).'</textarea></div></div></div></section>';

            echo $this->render('leads/sales-potential-fields',['salesPotential'=>\App\Services\LeadSalesPotentialService::formData($pdo,$r),'prefix'=>'leadSales']);
            echo $this->render('leads/report-options',['reportOptions'=>\App\Services\LeadReportOptionsService::formData($pdo,$r),'prefix'=>'leadReport']);
            echo '<section class="wc-section w-lead-stage" data-stage="planning" aria-labelledby="leadPlanningSectionTitle"><header class="wc-section__header"><span class="wc-section__icon" aria-hidden="true" uk-icon="clock"></span><div class="wc-section__heading"><h3 class="wc-section__title" id="leadPlanningSectionTitle">Zeit, Status und nächster Schritt</h3><p class="wc-section__subtitle">Planung und Wiedervorlage bilden die Grundlage für den verbindlichen Vertriebsprozess.</p></div></header><div class="wc-section__body"><div class="w-lead-core-grid">';
            foreach(['start_at'=>'Beginn','end_at'=>'Ende'] as $k=>$v){$val=!empty($r[$k])?date('Y-m-d\TH:i',strtotime($r[$k])):'';echo '<div class="w-lead-field--third"><div class="w-lead-field"><label for="lead'.ucfirst($k).'">'.e($v).'</label><input class="uk-input" id="lead'.ucfirst($k).'" type="datetime-local" name="'.e($k).'" value="'.e($val).'"></div></div>';}
            echo '<div class="w-lead-field--third"><div class="w-lead-field"><label for="leadStatusSelect">Status *</label><select class="uk-select" name="status_code" id="leadStatusSelect">';foreach(\App\Services\LeadCatalogService::statuses(\App\Core\Database::pdo()) as $k=>$v){echo '<option value="'.e($k).'"'.selected($r['status_code'],$k).'>'.e($v).'</option>';}echo '</select></div></div>';
            $followVal=!empty($r['follow_up_at'])?date('Y-m-d\TH:i',strtotime($r['follow_up_at'])):'';
            echo '<div class="w-lead-field--full"><div class="w-lead-followup-field'.(((string)$r['status_code']==='waiting_customer'||$followVal!=='')?' is-visible':'').'" id="leadFollowupField"><div class="w-lead-field"><label for="leadFollowupAt">Wiedervorlage</label><input class="uk-input" type="datetime-local" name="follow_up_at" id="leadFollowupAt" value="'.e($followVal).'"><div class="w-lead-followup-hint">Bei „Warte auf Kunde“ empfiehlt sich ein konkreter Wiedervorlagetermin. Der Eintrag wird nach Wenzel WeLead synchronisiert.</div></div></div></div>';
            echo '<div class="w-lead-field--full"><div id="leadLocationField" class="w-lead-location-field"><div class="w-lead-appointment-box"><div class="w-lead-appointment-grid"><div><div class="w-lead-field"><label for="leadLocation">Terminort / Adresse *</label><div class="w-lead-core-grid"><div class="w-lead-field"><select class="uk-select" id="leadCustomerAddressPicker"><option value="">Freitext verwenden</option></select></div><div class="w-lead-field"><input class="uk-input" type="text" name="location" id="leadLocation" value="'.e((string)($r['location']??'')).'" placeholder="Adresse auswählen oder freien Ort eingeben"></div></div><div class="w-lead-help">Haupt-, Niederlassungs-, Projekt- oder Lieferadresse übernehmen und bei Bedarf anpassen.</div></div></div><label class="w-teams-toggle"><input class="uk-checkbox" type="checkbox" name="is_teams_meeting" id="leadTeamsMeeting" value="1"'.(!empty($r['is_teams_meeting'])?' checked':'').'> Microsoft-Teams-Besprechung</label></div><div id="leadTeamsInfo" class="w-lead-help">Der Teams-Link wird nach erfolgreicher Outlook-Synchronisierung automatisch erzeugt.</div>'.(!empty($r['teams_join_url'])?'<div class="uk-margin-small-top"><a class="uk-button uk-button-default uk-button-small" href="'.e((string)$r['teams_join_url']).'" target="_blank" rel="noopener"><span uk-icon="video-camera"></span> Teams-Besprechung öffnen</a></div>':'').'</div></div></div>';
            echo '</div></div></section>';

            $optionalOpen=($selectedAttendeeUsers||$selectedAttendeeContacts||$externalAttendeeLines)?' open':'';
            echo '<details class="w-lead-optional"'.$optionalOpen.'><summary><span class="w-lead-optional__summary-copy"><span class="w-lead-optional__plus">+</span><span>Teilnehmer und Dokumente <span class="w-small w-muted">optional</span></span></span><span uk-icon="chevron-down"></span></summary><div class="w-lead-optional__body"><div class="w-lead-attendees"><div class="uk-flex uk-flex-between uk-flex-middle uk-margin-small-bottom"><div><strong>Teilnehmer einladen</strong><div class="w-small w-muted">Einladungen werden über Outlook versendet. Automatische Erinnerungen bleiben deaktiviert.</div></div><span uk-icon="users"></span></div><div class="uk-grid-small" uk-grid>';
            echo '<div class="uk-width-1-2@m"><label>Interne Ansprechpartner</label><select class="uk-select" name="attendee_user_ids[]" multiple size="6">';foreach(\App\Services\PersonNameService::forList($users) as $x){$email=trim((string)($x['email']??''));if($email==='')continue;echo '<option value="'.(int)$x['id'].'"'.(in_array((int)$x['id'],$selectedAttendeeUsers,true)?' selected':'').'>'.e($x['name'].' · '.$email).'</option>';}echo '</select><div class="w-lead-attendees-help">Mehrfachauswahl mit Strg bzw. ⌘.</div></div>';
            echo '<div class="uk-width-1-2@m"><label>Kundenkontakte</label><select class="uk-select" name="attendee_contact_ids[]" multiple size="6">';foreach(\App\Services\PersonNameService::forList($contacts) as $x){$email=trim((string)($x['email']??''));if($email==='')continue;$contactLabel=\App\Services\PersonNameService::listLabel($x).' · '.$email;echo '<option data-customer="'.(int)$x['customer_id'].'" value="'.(int)$x['id'].'"'.(in_array((int)$x['id'],$selectedAttendeeContacts,true)?' selected':'').'>'.e($contactLabel).'</option>';}echo '</select><div class="w-lead-attendees-help">Kontakte anderer Unternehmen können ebenfalls eingeladen werden.</div></div>';
            echo '<div class="uk-width-1-1"><label>Externe Teilnehmer</label><textarea class="uk-textarea" name="external_attendees" rows="3" data-editorjs="off" data-plain-text="1" autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false" placeholder="name@firma.at oder Name &lt;name@firma.at&gt; – eine Adresse pro Zeile">'.e(implode("\n",$externalAttendeeLines)).'</textarea><div class="w-lead-attendees-help">Externe Teilnehmer werden als erforderliche Outlook-Teilnehmer eingeladen.</div></div></div></div>';
            echo '<div class="w-lead-upload"><label>Dokumente'.($leadId?' ergänzen':' hochladen').'</label><input class="uk-input" type="file" name="documents[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.txt,.csv,.zip,.doc,.docx,.xls,.xlsx,.eml,message/rfc822"><div class="w-lead-help">Mehrere Dateien einschließlich Outlook-E-Mails (.eml) möglich, maximal 20 MB je Dokument. Die Zuordnung erfolgt nach erfolgreichem Speichern.</div></div></div></details>';

            echo '</main><aside class="w-lead-editor-aside"><section class="wc-focus-surface w-lead-editor-focus" aria-labelledby="leadOverviewTitle"><div class="w-lead-editor-aside__top"><div class="wc-focus-surface__eyebrow w-lead-editor-aside__eyebrow"><span uk-icon="icon: check; ratio: .7"></span> Lead</div><h3 class="wc-focus-surface__title" id="leadOverviewTitle">Lead im Überblick</h3><div class="wc-focus-surface__summary"><strong id="leadSummaryTitle">'.e(trim((string)($r['subject']??''))?:'Neuer Lead').'</strong></div><div class="w-lead-completion"><div class="w-lead-completion__line"><span>Vollständigkeit</span><strong id="leadCompletionValue">0 %</strong></div><div class="w-lead-completion__track"><div class="w-lead-completion__bar" id="leadCompletionBar"></div></div></div></div><div class="w-lead-editor-summary"><div class="w-lead-editor-summary__row"><span class="w-lead-editor-summary__icon" uk-icon="home"></span><div><span>Unternehmen</span><strong id="leadSummaryCustomer">Noch nicht gewählt</strong></div></div><div class="w-lead-editor-summary__row"><span class="w-lead-editor-summary__icon" uk-icon="user"></span><div><span>Ansprechpartner</span><strong id="leadSummaryContact">—</strong></div></div><div class="w-lead-editor-summary__row"><span class="w-lead-editor-summary__icon" uk-icon="bolt"></span><div><span>Leadart</span><strong id="leadSummaryType">—</strong></div></div><div class="w-lead-editor-summary__row"><span class="w-lead-editor-summary__icon" uk-icon="users"></span><div><span>Verantwortlich</span><strong id="leadSummaryOwner">—</strong></div></div><div class="w-lead-editor-summary__row"><span class="w-lead-editor-summary__icon" uk-icon="tag"></span><div><span>Status</span><strong id="leadSummaryStatus">—</strong></div></div><div class="w-lead-editor-summary__row"><span class="w-lead-editor-summary__icon" uk-icon="calendar"></span><div><span>Beginn</span><strong id="leadSummaryDate">—</strong></div></div></div></section><div class="w-lead-editor-save">'.Ui::button($leadId?'Speichern':'Lead speichern', '', 'secondary', 'check', ['type'=>'submit','name'=>'save_action','value'=>'save']).Ui::button('Speichern & schließen', '', 'primary', 'check', ['type'=>'submit','name'=>'save_action','value'=>'save_close']).Ui::button('Abbrechen', $leadReturnTo, 'secondary').'<div class="w-lead-save-note">Pflichtfelder: Unternehmen und Betreff</div></div></aside></div></form>';

            echo '<script src="/assets/admin/leads-form.js?v='.(string)substr(hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/leads-form.js'),0,16).'"></script>';
            echo $this->render('leads/appointment-defaults-script', []);
            page_end(); exit;

            } catch (Throwable $e) {
                try {
                    $errorRef = 'LEAD-' . date('Ymd-His') . '-' . substr(bin2hex(random_bytes(4)), 0, 8);
                } catch (Throwable $ignored) {
                    $errorRef = 'LEAD-' . date('Ymd-His');
                }
                error_log($errorRef . ' ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() . "\n" . $e->getTraceAsString());
                http_response_code(200);
                header('Content-Type: text/html; charset=utf-8');
                $esc = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Lead-Diagnose</title><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"></head><body><main class="uk-container uk-margin-large-top"><div class="uk-alert-danger" uk-alert><h2>Lead-Anlage konnte nicht geladen werden</h2><p><strong>Fehlerreferenz:</strong> <code>'.$esc($errorRef).'</code></p><p><strong>Fehlertyp:</strong> <code>'.$esc(get_class($e)).'</code></p><p><strong>Meldung:</strong><br><code style="white-space:pre-wrap">'.$esc($e->getMessage()).'</code></p><p><strong>Datei/Zeile:</strong><br><code>'.$esc($e->getFile()).':'.(int)$e->getLine().'</code></p><p>Der vollständige Stacktrace wurde im PHP-Error-Log unter derselben Referenz gespeichert.</p><a class="uk-button uk-button-default" href="/system/leads">Zur Lead-Übersicht</a></div></main></body></html>';
                exit;
            }

    }
}
