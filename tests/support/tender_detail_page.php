<?php
declare(strict_types=1);
require __DIR__.'/mail_communication_bootstrap.php';
function page_back_action(string $href,string $label):void{$GLOBALS['detailBack']=App\Admin\Ui::button($label,$href,'secondary','arrow-left',['class'=>'wc-page-header__back']);}
function page_start(string $title,string $subtitle='',bool $compact=false,?string $kicker=null,?array $subtitleBadge=null,bool $subtitleAsBadge=false,string $subtitleStatus='neutral'):void{
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></head><body class="wc-design-system"><main class="uk-container w-container"><header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="wc-page-header__kicker">'.e($kicker??'Ausschreibungen').'</div><h1 class="w-page-title wc-page-header__title">'.e($title).'</h1><p class="w-page-subtitle wc-page-header__subtitle">'.($subtitleAsBadge?App\Admin\Ui::badge($subtitle, $subtitleStatus):e($subtitle)).($subtitleBadge!==null?' · '.App\Admin\Ui::badge((string)$subtitleBadge['label'],(string)($subtitleBadge['status']??'neutral'),(string)($subtitleBadge['icon']??'')):'').'</p></div><div class="wc-page-header__actions">'.$GLOBALS['detailBack'].'</div></header>';
}
function page_end():void{echo '<script src="/assets/admin/file-picker.js"></script><script src="/assets/admin/dropdown.js"></script></main></body></html>';}
function db_table_exists(PDO $pdo,string $table):bool{return App\Core\DatabaseSchema::tableExists($pdo,$table);}
$pdo=mailFixture();$pdo->exec('CREATE TABLE tender_statuses(id INTEGER PRIMARY KEY,code TEXT,name TEXT,is_active INT,sort_order INT)');parse_str($argv[1]??($_SERVER['QUERY_STRING']??''),$_GET);
$tenantDetail=true;$tenant=1;$id=125;$canWrite=!isset($_GET['reader']);$canDocuments=!isset($_GET['no_documents']);
$t=['id'=>125,'title'=>'Teilladungen_Muster_Dispo_GESAMT – Testausschreibung','customer_id'=>42,'customer_name'=>'Beispielunternehmen Logistik GmbH','customer_contact_name'=>'Anna Muster','status_code'=>'draft','priority_code'=>'normal','processor_name'=>'Max Mustermann','sales_name'=>'Eva Beispiel','category_code'=>'annual','submission_deadline'=>'2026-10-02 12:00:00','created_at'=>'2026-09-01 10:00:00','description'=>'Transportausschreibung mit mehreren Abholstellen und Zustellregionen.','tender_link'=>'https://example.invalid/tender','portal_username'=>'synthetic-user','has_portal_password'=>true,'price_request_mail_text'=>'Bitte Preise und Laufzeiten bekanntgeben.','expected_revenue'=>300000,'expected_revenue_period'=>'year','closing_probability'=>25];
if(isset($_GET['no_deadline']))$t['submission_deadline']=null;
if(isset($_GET['long'])){$t['title']=str_repeat('Lange_Ausschreibung_mit_Transportrelation_',6);$t['customer_name']=str_repeat('Langes Beispielunternehmen ',7);$t['customer_contact_name']=str_repeat('Langer Ansprechpartner ',5);}
$documents=$canDocuments?[['id'=>11,'original_name'=>'Ausschreibungsunterlagen.pdf','document_group'=>'original','size_bytes'=>14080,'version_no'=>1,'created_at'=>'2026-09-01 12:00:00','previous_id'=>null,'successor_id'=>null],['id'=>12,'original_name'=>'Preise_und_Laufzeiten.xlsx','document_group'=>'final','size_bytes'=>4096,'version_no'=>2,'created_at'=>'2026-09-29 14:30:00','previous_id'=>10,'successor_id'=>null]]:[];
$requests=[['id'=>21,'request_type'=>'price_request','reference_text'=>'Preise für Musterrelation','description'=>'Bitte die neuen Konditionen für die angegebenen Relationen übermitteln.','status_code'=>'internal_open','internal_due_at'=>'2026-10-01 12:00:00','created_at'=>'2026-09-27 09:00:00','creator_name'=>'Eva Beispiel','contact_name'=>'Max Mustermann','message_count'=>1,'tenant_request'=>1],['id'=>22,'request_type'=>'price_request','reference_text'=>'Historische Anfrage','description'=>'Gespeicherte Anfragebeschreibung','status_code'=>'accepted','internal_due_at'=>'2026-09-15 12:00:00','created_at'=>'2026-09-10 09:00:00','creator_name'=>'Eva Beispiel','contact_name'=>'Anna Muster','message_count'=>1,'tenant_request'=>0]];
$messages=[21=>[['id'=>31,'sender_user_id'=>1,'sender_name'=>'Max Mustermann','message_text'=>'Die Preise für alle Relationen liegen vor.','is_result'=>0,'created_at'=>'2026-09-29 14:30:00']],22=>[['id'=>32,'sender_user_id'=>null,'sender_name'=>'Anna Muster','message_text'=>'Bestätigte historische Rückmeldung.','is_result'=>1,'created_at'=>'2026-09-14 10:00:00']]];
$requestDocuments=$canDocuments?[21=>[$documents[0]]]:[];$messageAttachments=$canDocuments?[31=>[$documents[1]]]:[];$requestAttachments=$canDocuments?[21=>[$documents[1]]]:[];
$tenderNotes=[['id'=>1,'body_html'=>'<p><strong>Rücksprache:</strong> Die Abgabefrist wurde bestätigt.</p>','status_code'=>'note','created_at'=>'2026-09-29 10:00:00','updated_at'=>null,'user_name'=>'Eva Beispiel','document_id'=>$canDocuments?11:null,'document_name'=>$canDocuments?'Ausschreibungsunterlagen.pdf':null]];
$canEditNotes=$canWrite;
$canUploadDocuments=$canWrite&&$canDocuments&&!isset($_GET['locked'])&&!isset($_GET['document_reader']);
$documentUploadFields=['context'=>'synthetic-document-context','signature'=>'synthetic-document-signature'];
$noteFields=['context'=>'synthetic-context','signature'=>'synthetic-signature'];
foreach($tenderNotes as &$fixtureNote){$fixtureNote['form_fields']=$noteFields;}unset($fixtureNote);
$reminderRules=[['id'=>1,'title'=>'Abgabe vorbereiten','reminder_kind'=>'deadline_before','offset_value'=>3,'offset_unit'=>'days','recipient_mode'=>'processor','status_code'=>'active','last_sent_at'=>null,'sent_count'=>0]];
$activity=[['created_at'=>'2026-09-29 14:30:00','event_type'=>'Aktualisiert','user_name'=>'Eva Beispiel','message'=>'Ausschreibungsdaten aktualisiert.']];
if(isset($_GET['empty'])){$documents=$requests=$messages=$requestDocuments=$messageAttachments=$requestAttachments=$tenderNotes=$reminderRules=$activity=[];}
if(isset($_GET['no_final']))$documents=array_values(array_filter($documents,static fn(array $document):bool=>$document['document_group']!=='final'));
$documentsByGroup=App\Services\TenderDocumentService::documentsByGroup($documents);
$counts=['docs'=>count($documents),'requests'=>count($requests),'open_requests'=>$requests?1:0,'accepted_requests'=>$requests?1:0,'messages'=>count($messages)];
[$ampel,$ampelText]=App\Services\TenderRepository::ampel($t,$counts);$progress=App\Services\TenderRepository::progress($t,$counts);
$canViewTenderSalesPotential=true;$canEditTenderSalesPotential=false;
$workflow=$canDocuments?['status'=>'Entwurf','approval'=>'Keine Freigaberunde vorhanden','submission'=>'Keine Abgabe dokumentiert','legacy'=>false,'series'=>['rows'=>[['id'=>$id,'number'=>1]]]]:null;
if($workflow!==null&&isset($_GET['submitted'])){$workflow['submitted']=true;$workflow['submitted_at']='2026-10-01 08:59:00';$workflow['submission']='Abgabe dokumentiert';$t['status_code']='submitted';}
if(isset($_GET['submitted']))$t['status_code']='submitted';
if(isset($_GET['state']))$t['status_code']=(string)$_GET['state'];
if($workflow!==null&&isset($_GET['collision']))$workflow['document_content']=['blockers'=>['Original- und Ergebnisdokumente haben denselben Dateiinhalt. Freigabe und Abgabe sind gesperrt.'],'duplicates'=>[['original_name'=>'Original <test>.pdf','result_name'=>'Umbenanntes Ergebnis.pdf']]];
if($workflow!==null&&isset($_GET['round_status']))$workflow['round_status']=$_GET['round_status'];
$detailData=compact('workflow','tenantDetail','tenant','id','canWrite','canEditNotes','noteFields','canUploadDocuments','documentUploadFields','canDocuments','t','documents','documentsByGroup','requests','messages','requestDocuments','messageAttachments','requestAttachments','tenderNotes','reminderRules','activity','counts','ampel','ampelText','progress','canViewTenderSalesPotential','canEditTenderSalesPotential');
if($canWrite&&isset($_GET['guided']))$detailData['reminderFields']=static fn(array $rule):string=>'<input type="hidden" name="context" value="synthetic-reminder-context"><input type="hidden" name="signature" value="synthetic-reminder-signature">';
// Tenant rendering must never depend on or expose the legacy global recipient list.
if(isset($_GET['legacy_recipients']))$detailData['wcs']=match($_GET['legacy_recipients']){
    'null'=>null,
    'empty'=>[],
    'populated'=>[['id'=>999,'name'=>'Legacy recipient sentinel','email'=>'legacy-recipient@example.invalid']],
    default=>throw new InvalidArgumentException('Unknown recipient fixture'),
};
if(isset($_GET['note_edit'])){
    $GLOBALS['detailBack']='';
    $noteId=1;$tenderId=$id;$note=$tenderNotes[0]+['customer_name'=>$t['customer_name'],'tender_title'=>$t['title']];
    $imageIds=[];$bodyHtml=$note['body_html'];
    $noteReturnStep=isset($_GET['step'])?App\Views\TenderGuide::selectedStep($_GET):null;
    App\Views\TenderRenderer::renderNoteEdit(compact('noteId','tenderId','note','documents','imageIds','bodyHtml','noteFields','noteReturnStep'));return;
}
if(isset($_GET['guided'])){
    $detailData['guide']=App\Views\TenderGuide::build($detailData,$workflow);
    $detailData['guideStep']=App\Views\TenderGuide::selectedStep($_GET);
    $detailData['guidePanel']=$detailData['guideDelivery']=$detailData['guideLinks']='';
    if($canWrite&&App\Views\TenderGuide::overviewSelected($_GET)){
        $detailData['overviewStatusForm']=(new App\Views\ViewRenderer())->render('tenancy/tender-status',[
            'tenant'=>$tenant,'id'=>$id,'row'=>$t,'embedded'=>true,'overview'=>true,
            'statuses'=>(new App\Tenancy\TenantTenderStatus($pdo))->options($t),
            'fields'=>['context'=>'synthetic-status-context','signature'=>'synthetic-status-signature'],
        ]);
    }

    if(in_array($detailData['guideStep'],[2,4,5],true)&&$canDocuments){
        $guideStep=$detailData['guideStep'];$selectedGroup=[2=>'original',4=>'working',5=>'final'][$guideStep];
        $documentData=['guideStep'=>$guideStep,'selectedGroup'=>$selectedGroup,'tenant'=>$tenant,'id'=>$id,'row'=>$t,'canUpload'=>$canUploadDocuments,'documents'=>$documentsByGroup[$selectedGroup]??[],'fields'=>$documentUploadFields,'batchFields'=>$documentUploadFields,'groups'=>App\Services\TenderDocumentService::documentGroups(),'removalForms'=>$canUploadDocuments?array_fill_keys(array_column($documents,'id'),$documentUploadFields):[],'versionable'=>$canUploadDocuments?array_fill_keys(array_column($documents,'id'),true):[],'versionSelection'=>null];
        $detailData['guidePanel']=(new App\Views\ViewRenderer())->render('tenancy/tender-documents-guide',$documentData);
    }

}
$detailData['deleteFields']=isset($_GET['sysadmin'])&&!isset($_GET['reader'])?['context'=>'synthetic-delete-context','signature'=>'synthetic-delete-signature']:[];
echo (new App\Views\ViewRenderer())->render('tenancy/tender-detail',$detailData);
