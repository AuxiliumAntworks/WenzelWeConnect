<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Views\ViewRenderer;
use RuntimeException;
use Throwable;

final class OfferDocumentService
{
    public function page(): void
    {
        require_login(); Auth::requirePermission('offers.view'); \App\Http\OfferModuleAccess::requireReady();
        $pdo=Database::pdo();$offerId=(int)($_GET['id'] ?? 0);
        $offerStmt=$pdo->prepare('SELECT o.id,o.customer_id,o.offer_number,o.title,c.name customer_name FROM offers o JOIN customers c ON c.id=o.customer_id WHERE o.id=:id LIMIT 1');
        $offerStmt->execute([':id'=>$offerId]);$documentOffer=$offerStmt->fetch();
        if(!$documentOffer){http_response_code(404);exit('Angebot nicht gefunden');}
        $documentPanel=null;
        if (\App\Tenancy\TenantCustomerDocumentMode::selected()) {
            \App\Tenancy\TenantCustomerDocumentReadiness::requireReady($pdo);
            $documentContext=\App\Tenancy\TenantCustomerRelation::documentContext($pdo);$tenantId=$documentContext['tenant'];
            $secret=$_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
            $documentPanel=(new \App\Tenancy\TenantCustomerDocumentPanels($pdo))->data($documentContext,(int)$documentOffer['customer_id'],$offerId,$secret);
            $canUploadOfferDocuments=$documentPanel['upload'];$documentUploadForm=$documentPanel['form'];
        }
        $documentStmt=$pdo->prepare('SELECT * FROM offer_documents WHERE offer_id=:offer_id ORDER BY created_at DESC,id DESC');
        $documentStmt->execute([':offer_id'=>$offerId]);$offerDocuments=$documentStmt->fetchAll() ?: [];
        $relatedCustomerDocumentsReady=CustomerDocumentService::ready($pdo)
            && \App\Core\DatabaseSchema::cachedHasColumn($pdo,'customer_documents','offer_id');
        $relatedCustomerDocuments=[];
        if($documentPanel!==null){$relatedCustomerDocuments=$documentPanel['rows'];}
        elseif($relatedCustomerDocumentsReady){
            $relatedStmt=$pdo->prepare('SELECT d.*,u.name created_by_name
                FROM customer_documents d
                LEFT JOIN users u ON u.id=d.created_by
                WHERE d.offer_id=:offer_id
                ORDER BY d.created_at DESC,d.id DESC');
            $relatedStmt->execute([':offer_id'=>$offerId]);
            $relatedCustomerDocuments=$relatedStmt->fetchAll() ?: [];
        }
        $relatedLeadDocumentsReady=\App\Core\DatabaseSchema::cachedTableExists($pdo,'leads')
            && \App\Core\DatabaseSchema::cachedTableExists($pdo,'lead_documents')
            && \App\Core\DatabaseSchema::cachedHasColumn($pdo,'leads','offer_id');
        $relatedLeadDocuments=[];
        if($relatedLeadDocumentsReady){
            $leadDeletedSelect=\App\Core\DatabaseSchema::cachedHasColumn($pdo,'leads','deleted_at')
                ? ',l.deleted_at lead_deleted_at'
                : ',NULL lead_deleted_at';
            $leadDocumentStmt=$pdo->prepare('SELECT d.*,l.id lead_id,l.subject lead_subject,l.status_code lead_status_code,
                    u.name uploaded_by_name'.$leadDeletedSelect.'
                FROM lead_documents d
                INNER JOIN leads l ON l.id=d.lead_id
                LEFT JOIN users u ON u.id=d.uploaded_by
                WHERE l.offer_id=:offer_id
                ORDER BY d.created_at DESC,d.id DESC');
            $leadDocumentStmt->execute([':offer_id'=>$offerId]);
            $relatedLeadDocuments=$leadDocumentStmt->fetchAll() ?: [];
        }
        $relatedDocuments=[];
        foreach($relatedCustomerDocuments as $document){
            $document['_document_source']='customer_document';
            $relatedDocuments[]=$document;
        }
        foreach($relatedLeadDocuments as $document){
            $document['_document_source']='lead_document';
            $relatedDocuments[]=$document;
        }
        usort($relatedDocuments,static function(array $left,array $right): int {
            $dateComparison=strcmp((string)($right['created_at'] ?? ''),(string)($left['created_at'] ?? ''));
            return $dateComparison!==0?$dateComparison:((int)($right['id'] ?? 0)<=> (int)($left['id'] ?? 0));
        });
        $mapStorage=new AddressMapSnapshotService();
        $addressMapsReady=AddressMapSnapshotService::ready($pdo);
        $customerAddressMaps=Auth::can('customers.view')?$mapStorage->forCustomer($pdo,(int)$documentOffer['customer_id']):[];
        $offerAddressMaps=$mapStorage->forOffer($pdo,$offerId);
        if($documentPanel!==null && ($customerAddressMaps || $offerAddressMaps)) {
            $q=$pdo->prepare('SELECT id FROM customer_address_maps WHERE customer_id=? AND tenant_id=?');$q->execute([(int)$documentOffer['customer_id'],$tenantId]);$allowed=array_fill_keys($q->fetchAll(\PDO::FETCH_COLUMN),true);
            $customerAddressMaps=array_values(array_filter($customerAddressMaps,static fn(array $row):bool=>isset($allowed[$row['id']])));
            $offerAddressMaps=array_values(array_filter($offerAddressMaps,static fn(array $row):bool=>isset($allowed[$row['id']])));
        }
        echo (new ViewRenderer())->render('offers/documents',get_defined_vars());
    }

    public function attachSourceMail(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady(); $pdo=Database::pdo();
        $offerId=(int)($_GET['offer_id'] ?? 0);$messageId=trim((string)($_GET['mail_message_id'] ?? ''));
        try {
            $offerStmt=$pdo->prepare('SELECT id FROM offers WHERE id=:id LIMIT 1');$offerStmt->execute([':id'=>$offerId]);
            if(!$offerStmt->fetchColumn()||$messageId===''){throw new RuntimeException('Angebot oder Nachricht wurde nicht gefunden.');}
            $selection=\App\Services\M365SelectionService::selection($pdo,(int)(current_user_id() ?: 0),(int)($_GET['connection_id'] ?? 0),(int)($_GET['mailbox_id'] ?? 0),trim((string)($_GET['folder_id'] ?? '')));
            $mailbox=$selection['mailbox'] ?? null;if(!$mailbox){throw new RuntimeException('Das Quellpostfach ist nicht verfügbar.');}
            $access=\App\Services\M365ConnectionTokenService::accessToken($pdo,(int)(current_user_id() ?: 0),(int)$selection['connection_id']);
            $meta=\App\Services\GraphClient::request('GET',\App\Services\M365MailboxService::messageUrl($mailbox,$messageId).'?%24select='.rawurlencode('subject'),$access);
            $mime=\App\Services\GraphClient::raw(\App\Services\M365MailboxService::messageUrl($mailbox,$messageId,'/$value'),$access,'message/rfc822');
            $stored=\App\Services\OfferSourceMailStorageService::store($pdo,$offerId,$mime,(string)($meta['subject'] ?? 'Kundenmail'), actorId: \current_user_id());
            Audit::log('offer.source_mail.saved',current_user_id(),'offer',(string)$offerId,['message_id'=>$messageId,'document_id'=>(int)$stored['id'],'sha256'=>(string)$stored['sha256'],'size'=>(int)$stored['size']]);
            redirect('/system/offers/documents?id='.$offerId.'&mail_saved=1');
        } catch(Throwable $e) { redirect('/system/offers/documents?id='.$offerId.'&mail_error='.rawurlencode($e->getMessage())); }
    }

    public function downloadSourceMail(): void
    {
        require_login(); Auth::requirePermission('offers.view'); \App\Http\OfferModuleAccess::requireReady(); $pdo=Database::pdo();
        $documentId=(int)($_GET['id'] ?? 0);
        try {
            $st=$pdo->prepare('SELECT * FROM offer_documents WHERE id=:id AND document_type="attachment" AND mime_type="message/rfc822" LIMIT 1');
            $st->execute([':id'=>$documentId]);$doc=$st->fetch();
            if(!$doc){throw new RuntimeException('Originalmail nicht gefunden.');}
            $relative=ltrim(str_replace('\\','/',(string)$doc['file_path']),'/');
            $root=realpath(dirname(__DIR__,2));$absolute=realpath(dirname(__DIR__,2).'/'.$relative);
            if(!$root||!$absolute||!str_starts_with($absolute,$root.DIRECTORY_SEPARATOR)||!is_file($absolute)){throw new RuntimeException('Originalmail-Datei nicht gefunden.');}
            if(!empty($doc['sha256'])&&!hash_equals((string)$doc['sha256'],hash_file('sha256',$absolute))){throw new RuntimeException('Prüfsumme der Originalmail ist ungültig.');}
            header('Content-Type: message/rfc822');header('Content-Length: '.filesize($absolute));header('Content-Disposition: attachment; filename="'.str_replace('"','',(string)$doc['file_name']).'"');header('X-Content-Type-Options: nosniff');readfile($absolute);exit;
        } catch(Throwable $e) {
            http_response_code(404);page_start('Originalmail nicht verfügbar','Die gespeicherte E-Mail konnte nicht geladen werden.');echo '<div class="uk-alert-danger" uk-alert>'.e($e->getMessage()).'</div>';page_end();exit;
        }
    }

    public function downloadLeadDocument(): void
    {
        require_login(); Auth::requirePermission('offers.view'); \App\Http\OfferModuleAccess::requireReady(); $pdo=Database::pdo();
        $offerId=(int)($_GET['offer_id'] ?? 0);$documentId=(int)($_GET['document_id'] ?? 0);
        if($offerId<1||$documentId<1||!\App\Core\DatabaseSchema::cachedTableExists($pdo,'lead_documents')){
            http_response_code(404);exit('Dokument nicht gefunden.');
        }
        $statement=$pdo->prepare('SELECT d.*
            FROM lead_documents d
            INNER JOIN leads l ON l.id=d.lead_id
            WHERE d.id=:document_id AND l.offer_id=:offer_id
            LIMIT 1');
        $statement->execute([':document_id'=>$documentId,':offer_id'=>$offerId]);
        $document=$statement->fetch();
        if(!$document){http_response_code(404);exit('Dokument nicht gefunden.');}

        $root=realpath(dirname(__DIR__,2).'/storage/lead_documents');
        $relativePath=ltrim(str_replace('\\','/',(string)$document['storage_path']),'/');
        $file=$root!==false?realpath($root.'/'.$relativePath):false;
        if($root===false||$file===false||!str_starts_with($file,$root.DIRECTORY_SEPARATOR)||!is_file($file)||!is_readable($file)){
            http_response_code(404);exit('Datei nicht gefunden.');
        }
        $size=filesize($file);
        if($size===false){http_response_code(404);exit('Dateigröße konnte nicht ermittelt werden.');}
        $originalName=str_replace(["\r","\n"],'',(string)$document['original_name']);
        $asciiName=preg_replace('/[^A-Za-z0-9._-]+/','_',$originalName) ?: 'dokument';
        $stream=fopen($file,'rb');
        if($stream===false){http_response_code(404);exit('Datei konnte nicht geöffnet werden.');}
        if(session_status()===PHP_SESSION_ACTIVE){session_write_close();}
        while(ob_get_level()>0){ob_end_clean();}
        @set_time_limit(0);
        $openInline=(string)($_GET['disposition'] ?? '')==='inline';
        header('Content-Type: '.((string)($document['mime_type'] ?? '') ?: 'application/octet-stream'));
        header('Content-Length: '.$size);
        header('Content-Disposition: '.($openInline?'inline':'attachment').'; filename="'.$asciiName.'"; filename*=UTF-8\'\''.rawurlencode($originalName));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
        flush();
        while(!feof($stream)){
            $chunk=fread($stream,1024*1024);
            if($chunk===false){break;}
            echo $chunk;flush();
        }
        fclose($stream);exit;
    }

    public function deleteRelatedDocument(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady(); csrf_check();
        $pdo=Database::pdo();
        $offerId=(int)($_POST['offer_id'] ?? 0);
        $documentId=(int)($_POST['document_id'] ?? 0);
        $source=trim((string)($_POST['document_source'] ?? ''));
        try {
            if($offerId<1||$documentId<1||!in_array($source,['customer_document','lead_document'],true)){
                throw new RuntimeException('Ungültige Dokumentauswahl.');
            }
            $offerCheck=$pdo->prepare('SELECT id FROM offers WHERE id=:id LIMIT 1');
            $offerCheck->execute([':id'=>$offerId]);
            if(!$offerCheck->fetchColumn()){throw new RuntimeException('Angebot nicht gefunden.');}

            $document=null;$file=null;$leadId=0;
            if($source==='lead_document'){
                if(!\App\Core\DatabaseSchema::cachedTableExists($pdo,'lead_documents')||!\App\Core\DatabaseSchema::cachedTableExists($pdo,'leads')){
                    throw new RuntimeException('Lead-Dokumente sind nicht verfügbar.');
                }
                $statement=$pdo->prepare('SELECT d.*,l.id lead_id
                    FROM lead_documents d
                    INNER JOIN leads l ON l.id=d.lead_id
                    WHERE d.id=:document_id AND l.offer_id=:offer_id
                    LIMIT 1');
                $statement->execute([':document_id'=>$documentId,':offer_id'=>$offerId]);
                $document=$statement->fetch();
                if(!$document){throw new RuntimeException('Das Lead-Dokument gehört nicht zu diesem Angebot.');}
                $leadId=(int)$document['lead_id'];
                $root=realpath(\App\Services\LeadDocumentStorageService::root());
                $relative=ltrim(str_replace('\\','/',(string)($document['storage_path'] ?? '')),'/');
                $resolved=$root!==false?realpath($root.'/'.$relative):false;
                if($root!==false&&$resolved!==false&&str_starts_with($resolved,$root.DIRECTORY_SEPARATOR)&&is_file($resolved)){$file=$resolved;}
                $delete=$pdo->prepare('DELETE FROM lead_documents WHERE id=:document_id AND lead_id=:lead_id');
                $delete->execute([':document_id'=>$documentId,':lead_id'=>$leadId]);
            }else{
                if(!CustomerDocumentService::ready($pdo)||!\App\Core\DatabaseSchema::cachedHasColumn($pdo,'customer_documents','offer_id')){
                    throw new RuntimeException('Kundendokumente sind nicht verfügbar.');
                }
                $statement=$pdo->prepare('SELECT * FROM customer_documents WHERE id=:document_id AND offer_id=:offer_id LIMIT 1');
                $statement->execute([':document_id'=>$documentId,':offer_id'=>$offerId]);
                $document=$statement->fetch();
                if(!$document){throw new RuntimeException('Das Kundendokument gehört nicht zu diesem Angebot.');}
                $storagePath=trim((string)($document['storage_path'] ?? ''));
                if($storagePath!==''){
                    $root=realpath(CustomerDocumentService::storageRoot());
                    $relative=ltrim(str_replace('\\','/',$storagePath),'/');
                    $resolved=$root!==false?realpath($root.'/'.$relative):false;
                    if($root!==false&&$resolved!==false&&str_starts_with($resolved,$root.DIRECTORY_SEPARATOR)&&is_file($resolved)){$file=$resolved;}
                }
                $delete=$pdo->prepare('DELETE FROM customer_documents WHERE id=:document_id AND offer_id=:offer_id');
                $delete->execute([':document_id'=>$documentId,':offer_id'=>$offerId]);
            }
            if(($delete->rowCount() ?? 0)!==1){throw new RuntimeException('Dokument konnte nicht eindeutig gelöscht werden.');}
            $fileDeleted=$file===null||@unlink($file);
            $documentName=(string)($document['original_name'] ?? $document['document_number'] ?? $document['title'] ?? ('Dokument #'.$documentId));
            Audit::log('offer.related_document.deleted',current_user_id(),'offer',(string)$offerId,['document_id'=>$documentId,'document_source'=>$source,'document_name'=>$documentName,'lead_id'=>$leadId?:null,'file_deleted'=>$fileDeleted]);
            if($source==='lead_document'&&$leadId>0){
                try{\App\Services\LeadResponsibleNotificationService::notify($pdo,$leadId,(int)current_user_id(),'Dokument gelöscht: '.$documentName);}
                catch(Throwable $notificationError){error_log('Lead document deletion notification failed: '.$notificationError->getMessage());}
            }
            redirect('/system/offers/documents?id='.$offerId.'&related_document_deleted=1');
        } catch(Throwable $e) {
            redirect('/system/offers/documents?id='.$offerId.'&related_document_error='.rawurlencode($e->getMessage()));
        }
    }
}
