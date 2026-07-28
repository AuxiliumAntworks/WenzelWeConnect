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
        require_login(); Auth::requirePermission('offers.view'); require_offers_ready();
        $pdo=Database::pdo();$offerId=(int)($_GET['id'] ?? 0);
        $offerStmt=$pdo->prepare('SELECT o.id,o.offer_number,o.title,c.name customer_name FROM offers o JOIN customers c ON c.id=o.customer_id WHERE o.id=:id LIMIT 1');
        $offerStmt->execute([':id'=>$offerId]);$documentOffer=$offerStmt->fetch();
        if(!$documentOffer){http_response_code(404);exit('Angebot nicht gefunden');}
        $documentStmt=$pdo->prepare('SELECT * FROM offer_documents WHERE offer_id=:offer_id ORDER BY created_at DESC,id DESC');
        $documentStmt->execute([':offer_id'=>$offerId]);$offerDocuments=$documentStmt->fetchAll() ?: [];
        $relatedCustomerDocumentsReady=CustomerDocumentService::ready($pdo)
            && db_has_column($pdo,'customer_documents','offer_id');
        $relatedCustomerDocuments=[];
        if($relatedCustomerDocumentsReady){
            $relatedStmt=$pdo->prepare('SELECT d.*,u.name created_by_name
                FROM customer_documents d
                LEFT JOIN users u ON u.id=d.created_by
                WHERE d.offer_id=:offer_id
                ORDER BY d.created_at DESC,d.id DESC');
            $relatedStmt->execute([':offer_id'=>$offerId]);
            $relatedCustomerDocuments=$relatedStmt->fetchAll() ?: [];
        }
        $relatedLeadDocumentsReady=db_table_exists($pdo,'leads')
            && db_table_exists($pdo,'lead_documents')
            && db_has_column($pdo,'leads','offer_id');
        $relatedLeadDocuments=[];
        if($relatedLeadDocumentsReady){
            $leadDeletedSelect=db_has_column($pdo,'leads','deleted_at')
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
        echo (new ViewRenderer())->render('offers/documents',get_defined_vars());
    }

    public function attachSourceMail(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); require_offers_ready(); $pdo=Database::pdo();
        $offerId=(int)($_GET['offer_id'] ?? 0);$messageId=trim((string)($_GET['mail_message_id'] ?? ''));
        try {
            $offerStmt=$pdo->prepare('SELECT id FROM offers WHERE id=:id LIMIT 1');$offerStmt->execute([':id'=>$offerId]);
            if(!$offerStmt->fetchColumn()||$messageId===''){throw new RuntimeException('Angebot oder Nachricht wurde nicht gefunden.');}
            $selection=wenzel_m365_mail_selection($pdo,(int)(current_user_id() ?: 0),(int)($_GET['connection_id'] ?? 0),(int)($_GET['mailbox_id'] ?? 0),trim((string)($_GET['folder_id'] ?? '')));
            $mailbox=$selection['mailbox'] ?? null;if(!$mailbox){throw new RuntimeException('Das Quellpostfach ist nicht verfügbar.');}
            $access=wenzel_m365_mail_access_token($pdo,(int)(current_user_id() ?: 0),(int)$selection['connection_id']);
            $meta=wenzel_graph_request('GET',wenzel_m365_mail_message_url($mailbox,$messageId).'?%24select='.rawurlencode('subject'),$access);
            $mime=wenzel_graph_request_raw(wenzel_m365_mail_message_url($mailbox,$messageId,'/$value'),$access,'message/rfc822');
            $stored=wenzel_offer_store_source_mail($pdo,$offerId,$mime,(string)($meta['subject'] ?? 'Kundenmail'));
            Audit::log('offer.source_mail.saved',current_user_id(),'offer',(string)$offerId,['message_id'=>$messageId,'document_id'=>(int)$stored['id'],'sha256'=>(string)$stored['sha256'],'size'=>(int)$stored['size']]);
            redirect('/admin/offers/documents?id='.$offerId.'&mail_saved=1');
        } catch(Throwable $e) { redirect('/admin/offers/documents?id='.$offerId.'&mail_error='.rawurlencode($e->getMessage())); }
    }

    public function downloadSourceMail(): void
    {
        require_login(); Auth::requirePermission('offers.view'); require_offers_ready(); $pdo=Database::pdo();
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
        require_login(); Auth::requirePermission('offers.view'); require_offers_ready(); $pdo=Database::pdo();
        $offerId=(int)($_GET['offer_id'] ?? 0);$documentId=(int)($_GET['document_id'] ?? 0);
        if($offerId<1||$documentId<1||!db_table_exists($pdo,'lead_documents')){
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
}
