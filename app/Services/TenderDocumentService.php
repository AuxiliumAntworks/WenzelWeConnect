<?php

declare(strict_types=1);

namespace App\Services;

use App\Admin\Ui;
use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Core\Env;
use DateInterval;
use DateTimeImmutable;
use finfo;
use PDO;
use RuntimeException;
use Throwable;

final class TenderDocumentService
{
    public static function storageRoot(): string {
        $root = dirname(__DIR__, 2) . '/storage/tender_documents';
        if (!is_dir($root) && !@mkdir($root, 0770, true) && !is_dir($root)) {
            throw new RuntimeException('Ausschreibungs-Dokumentenverzeichnis konnte nicht angelegt werden.');
        }
        return $root;
    }

    public static function messageAttachmentStorageRoot(): string {
        $root = dirname(__DIR__, 2) . '/storage/tender_message_attachments';
        if (!is_dir($root) && !@mkdir($root, 0770, true) && !is_dir($root)) {
            throw new RuntimeException('Ausschreibungs-Chatanhang-Verzeichnis konnte nicht angelegt werden.');
        }
        return $root;
    }

    public static function fileUploadHasFiles($files): bool {
        if (!$files || !is_array($files['name'] ?? null)) { return false; }
        foreach ((array)$files['name'] as $i => $name) {
            if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE && trim((string)$name) !== '') { return true; }
        }
        return false;
    }

    public static function responseDocumentFilename(array $attachment): string {
        $original=trim((string)($attachment['original_name'] ?? '')) ?: 'Antwortdokument';
        $extension=trim((string)pathinfo($original,PATHINFO_EXTENSION));
        $base=trim((string)pathinfo($original,PATHINFO_FILENAME)) ?: 'Antwortdokument';
        $firstName=trim((string)($attachment['response_contact_first_name'] ?? ''));
        $lastName=trim((string)($attachment['response_contact_last_name'] ?? ''));
        if($firstName==='' && $lastName===''){
            $parts=\App\Services\PersonNameService::parts((string)($attachment['response_contact_name'] ?? ''));
            $firstName=trim((string)$parts['first_name']);
            $lastName=trim((string)$parts['last_name']);
        }
        $clean=static function(string $value,string $fallback): string {
            $value=trim((string)(preg_replace('/[^\pL\pN._-]+/u','-',$value) ?? $value),'-_. ');
            return $value!==''?$value:$fallback;
        };
        $base=$clean($base,'Antwortdokument');
        $shortName=static function(string $value) use ($clean): string {
            $value=$clean($value,'');
            if($value===''){ return ''; }
            $value=mb_strtolower(mb_substr($value,0,3),'UTF-8');
            return mb_strtoupper(mb_substr($value,0,1),'UTF-8').mb_substr($value,1,2,'UTF-8');
        };
        $person=$shortName($lastName).$shortName($firstName);
        if($person===''){ $person='Ans'; }
        $requestNumber=max(1,(int)($attachment['request_id'] ?? 0));
        $extension=$extension!==''?mb_substr($clean($extension,''),0,15):'';
        $filename=mb_substr(mb_substr($base,0,190).'_'.$requestNumber.'_'.$person,0,230);
        return $filename.($extension!==''?'.'.$extension:'');
    }

    public static function promoteMessageAttachment(PDO $pdo, array $attachment): int {
        $attachmentId=(int)($attachment['id'] ?? 0);
        $tenderId=(int)($attachment['tender_id'] ?? 0);
        $requestId=(int)($attachment['request_id'] ?? 0);
        if($attachmentId<1||$tenderId<1||$requestId<1){ return 0; }
        if(!array_key_exists('response_contact_name',$attachment)){
            $contactFirst=\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts','first_name')?'wc.first_name':'NULL';
            $contactLast=\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts','last_name')?'wc.last_name':'NULL';
            $contact=$pdo->prepare('SELECT wc.name AS response_contact_name,'.$contactFirst.' AS response_contact_first_name,'.$contactLast.' AS response_contact_last_name FROM tender_price_requests r LEFT JOIN wenzel_contacts wc ON wc.id=r.assigned_contact_id WHERE r.id=:request_id LIMIT 1');
            $contact->execute([':request_id'=>$requestId]);
            $attachment=array_merge($attachment,$contact->fetch() ?: []);
        }
        $responseDocumentName=\App\Services\TenderDocumentService::responseDocumentFilename($attachment);
        $sourceDocument=$pdo->prepare('SELECT id FROM tender_documents WHERE source_message_attachment_id=:attachment_id AND tender_id=:tender_id LIMIT 1');
        $sourceDocument->execute([':attachment_id'=>$attachmentId,':tender_id'=>$tenderId]);
        $sourceDocumentId=(int)$sourceDocument->fetchColumn();
        if($sourceDocumentId>0){
            $pdo->prepare('UPDATE tender_price_request_message_attachments SET tender_document_id=:document_id WHERE id=:id')->execute([':document_id'=>$sourceDocumentId,':id'=>$attachmentId]);
            return $sourceDocumentId;
        }
        $existingDocumentId=(int)($attachment['tender_document_id'] ?? 0);
        if($existingDocumentId>0){
            $check=$pdo->prepare('SELECT id FROM tender_documents WHERE id=:id AND tender_id=:tender_id LIMIT 1');
            $check->execute([':id'=>$existingDocumentId,':tender_id'=>$tenderId]);
            if((int)$check->fetchColumn()>0){
                try{ $pdo->prepare('UPDATE tender_documents SET source_message_attachment_id=:attachment_id WHERE id=:id AND source_message_attachment_id IS NULL')->execute([':attachment_id'=>$attachmentId,':id'=>$existingDocumentId]); }
                catch(Throwable){
                    $sourceDocument->execute([':attachment_id'=>$attachmentId,':tender_id'=>$tenderId]);
                    $sourceDocumentId=(int)$sourceDocument->fetchColumn();
                    if($sourceDocumentId>0){ $pdo->prepare('UPDATE tender_price_request_message_attachments SET tender_document_id=:document_id WHERE id=:id')->execute([':document_id'=>$sourceDocumentId,':id'=>$attachmentId]); return $sourceDocumentId; }
                }
                return $existingDocumentId;
            }
        }
        $legacyDocument=$pdo->prepare('SELECT id FROM tender_documents WHERE tender_id=:tender_id AND document_group="request" AND original_name=:name AND size_bytes=:size AND created_at <=> :created_at AND source_message_attachment_id IS NULL ORDER BY id ASC LIMIT 1');
        $legacyDocument->execute([':tender_id'=>$tenderId,':name'=>(string)($attachment['original_name'] ?? ''),':size'=>(int)($attachment['size_bytes'] ?? 0),':created_at'=>$attachment['created_at'] ?? null]);
        $legacyDocumentId=(int)$legacyDocument->fetchColumn();
        if($legacyDocumentId>0){
            try{
                $pdo->prepare('UPDATE tender_documents SET source_message_attachment_id=:attachment_id WHERE id=:id')->execute([':attachment_id'=>$attachmentId,':id'=>$legacyDocumentId]);
                $pdo->prepare('UPDATE tender_price_request_message_attachments SET tender_document_id=:document_id WHERE id=:id')->execute([':document_id'=>$legacyDocumentId,':id'=>$attachmentId]);
                return $legacyDocumentId;
            }catch(Throwable){
                $sourceDocument->execute([':attachment_id'=>$attachmentId,':tender_id'=>$tenderId]);
                $sourceDocumentId=(int)$sourceDocument->fetchColumn();
                if($sourceDocumentId>0){ $pdo->prepare('UPDATE tender_price_request_message_attachments SET tender_document_id=:document_id WHERE id=:id')->execute([':document_id'=>$sourceDocumentId,':id'=>$attachmentId]); return $sourceDocumentId; }
            }
        }
        $source=\App\Services\TenderDocumentService::messageAttachmentStorageRoot().'/'.ltrim((string)($attachment['storage_path'] ?? ''),'/');
        if(!is_file($source)){ error_log('Tender response document source missing for attachment '.$attachmentId); return 0; }
        $targetDir=\App\Services\TenderDocumentService::storageRoot().'/'.$tenderId;
        if(!is_dir($targetDir)&&!@mkdir($targetDir,0770,true)&&!is_dir($targetDir)){ throw new RuntimeException('Ordner für Preisanfrage-Dokumente konnte nicht angelegt werden.'); }
        $safe=UploadFilename::normalize((string)($attachment['original_name'] ?? ''), 'antwortdokument');
        $stored=date('Ymd_His').'_'.bin2hex(random_bytes(5)).'_'.$safe;
        $target=$targetDir.'/'.$stored;
        if(!copy($source,$target)){ throw new RuntimeException('Antwortdokument konnte nicht in die Preisanfrage-Dokumente übernommen werden.'); }
        $relative=$tenderId.'/'.$stored;
        $ownsTransaction=!$pdo->inTransaction();
        if($ownsTransaction){ $pdo->beginTransaction(); }
        try{
            $insert=$pdo->prepare('INSERT INTO tender_documents (tender_id,document_group,original_name,storage_path,mime_type,size_bytes,version_no,source_message_attachment_id,note,uploaded_by,created_at) VALUES (:tender_id,"request",:name,:path,:mime,:size,1,:attachment_id,:note,:uploaded_by,:created_at)');
            $insert->execute([':tender_id'=>$tenderId,':name'=>$responseDocumentName,':path'=>$relative,':mime'=>(string)($attachment['mime_type'] ?? ''),':size'=>(int)($attachment['size_bytes'] ?? filesize($target)),':attachment_id'=>$attachmentId,':note'=>null,':uploaded_by'=>(int)($attachment['uploaded_by'] ?? 0) ?: null,':created_at'=>(string)($attachment['created_at'] ?? date('Y-m-d H:i:s'))]);
            $documentId=(int)$pdo->lastInsertId();
            $pdo->prepare('UPDATE tender_price_request_message_attachments SET tender_document_id=:document_id WHERE id=:id')->execute([':document_id'=>$documentId,':id'=>$attachmentId]);
            if($ownsTransaction){ $pdo->commit(); }
            return $documentId;
        }catch(Throwable $e){
            if($ownsTransaction&&$pdo->inTransaction()){ $pdo->rollBack(); }
            @unlink($target);
            throw $e;
        }
    }

    public static function syncResponseDocuments(PDO $pdo, int $tenderId): void {
        $st=$pdo->prepare('SELECT a.* FROM tender_price_request_message_attachments a LEFT JOIN tender_documents d ON d.id=a.tender_document_id AND d.tender_id=a.tender_id WHERE a.tender_id=:tender_id AND COALESCE(a.document_promotion_suppressed,0)=0 AND (a.tender_document_id IS NULL OR d.id IS NULL) ORDER BY a.id ASC');
        $st->execute([':tender_id'=>$tenderId]);
        foreach($st->fetchAll() ?: [] as $attachment){
            try{ \App\Services\TenderDocumentService::promoteMessageAttachment($pdo,$attachment); }
            catch(Throwable $e){ error_log('Tender response document sync failed for attachment '.(int)($attachment['id'] ?? 0).': '.$e->getMessage()); }
        }
        $contactFirst=\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts','first_name')?'wc.first_name':'NULL';
        $contactLast=\App\Core\DatabaseSchema::hasColumn($pdo, 'wenzel_contacts','last_name')?'wc.last_name':'NULL';
        $linked=$pdo->prepare('SELECT a.*,wc.name AS response_contact_name,'.$contactFirst.' AS response_contact_first_name,'.$contactLast.' AS response_contact_last_name FROM tender_price_request_message_attachments a LEFT JOIN tender_price_requests r ON r.id=a.request_id LEFT JOIN wenzel_contacts wc ON wc.id=r.assigned_contact_id WHERE a.tender_id=:tender_id AND a.tender_document_id IS NOT NULL AND COALESCE(a.document_promotion_suppressed,0)=0');
        $linked->execute([':tender_id'=>$tenderId]);
        $rename=$pdo->prepare('UPDATE tender_documents SET original_name=:new_name WHERE tender_id=:tender_id AND (id=:document_id OR (document_group="request" AND original_name=:old_name AND size_bytes=:size AND created_at <=> :created_at))');
        foreach($linked->fetchAll() ?: [] as $attachment){
            $rename->execute([':new_name'=>\App\Services\TenderDocumentService::responseDocumentFilename($attachment),':tender_id'=>$tenderId,':document_id'=>(int)$attachment['tender_document_id'],':old_name'=>(string)$attachment['original_name'],':size'=>(int)$attachment['size_bytes'],':created_at'=>$attachment['created_at'] ?? null]);
        }
    }

    public static function storeMessageAttachments(PDO $pdo, int $tenderId, int $requestId, int $messageId, $files): array {
        \App\Services\TenderSchemaService::schemaEnsure($pdo);
        if (!$files || !is_array($files['name'] ?? null)) { return ['count'=>0,'errors'=>[]]; }
        $allowed = ['application/pdf','image/jpeg','image/png','image/webp','text/plain','text/csv','application/zip','application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','application/msword','application/vnd.ms-excel'];
        $maxBytes = 25 * 1024 * 1024;
        $dir = \App\Services\TenderDocumentService::messageAttachmentStorageRoot().'/'.$tenderId.'/'.$requestId;
        if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) { throw new RuntimeException('Chatanhang-Ordner konnte nicht angelegt werden.'); }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $count = 0; $errors = [];
        foreach ((array)$files['name'] as $i => $name) {
            $err = (int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) { continue; }
            if ($err !== UPLOAD_ERR_OK) { $errors[] = (string)$name.': Uploadfehler '.$err; continue; }
            $tmp = (string)($files['tmp_name'][$i] ?? '');
            if ($tmp === '' || !is_uploaded_file($tmp)) { $errors[] = (string)$name.': Datei nicht lesbar.'; continue; }
            $size = (int)($files['size'][$i] ?? 0);
            if ($size > $maxBytes) { $errors[] = (string)$name.': Datei ist größer als 25 MB.'; continue; }
            $mime = $finfo->file($tmp) ?: 'application/octet-stream';
            if (!in_array($mime, $allowed, true)) { $errors[] = (string)$name.': Dateityp nicht erlaubt ('.$mime.').'; continue; }
            $safe = UploadFilename::normalize((string)$name, 'anhang');
            $stored = date('Ymd_His').'_'.bin2hex(random_bytes(5)).'_'.$safe;
            $target = $dir.'/'.$stored;
            if (!move_uploaded_file($tmp, $target)) { $errors[] = (string)$name.': konnte nicht gespeichert werden.'; continue; }
            $rel = $tenderId.'/'.$requestId.'/'.$stored;
            $st = $pdo->prepare('INSERT INTO tender_price_request_message_attachments (message_id,request_id,tender_id,original_name,storage_path,mime_type,size_bytes,uploaded_by,created_at) VALUES (:mid,:rid,:tid,:name,:path,:mime,:size,:user,NOW())');
            $st->execute([':mid'=>$messageId,':rid'=>$requestId,':tid'=>$tenderId,':name'=>$safe,':path'=>$rel,':mime'=>$mime,':size'=>filesize($target) ?: $size,':user'=>current_user_id() ?: null]);
            $attachmentId=(int)$pdo->lastInsertId();
            try{
                $attachment=$pdo->prepare('SELECT * FROM tender_price_request_message_attachments WHERE id=:id LIMIT 1');
                $attachment->execute([':id'=>$attachmentId]);
                $attachmentRow=$attachment->fetch() ?: [];
                if(!$attachmentRow||\App\Services\TenderDocumentService::promoteMessageAttachment($pdo,$attachmentRow)<1){ $errors[]=(string)$name.': konnte nicht in Preisanfrage-Dokumente übernommen werden.'; }
            }catch(Throwable $e){ $errors[]=(string)$name.': Übernahme in Preisanfrage-Dokumente fehlgeschlagen.'; error_log('Tender response document promotion failed: '.$e->getMessage()); }
            $count++;
        }
        if ($count > 0) { \App\Services\TenderRepository::activity($pdo, $tenderId, 'price_request.message_attachments', $count.' Chatanhang/Anhänge hochgeladen', ['request_id'=>$requestId,'message_id'=>$messageId]); }
        return ['count'=>$count,'errors'=>$errors];
    }

    public static function messageAttachmentDownload(PDO $pdo, array $attachment): void {
        $full = \App\Services\TenderDocumentService::messageAttachmentStorageRoot().'/'.ltrim((string)($attachment['storage_path'] ?? ''), '/');
        if (!is_file($full)) { http_response_code(404); exit('Datei nicht gefunden.'); }
        header('Content-Type: '.(($attachment['mime_type'] ?? '') ?: 'application/octet-stream'));
        header('Content-Length: '.filesize($full));
        header('Content-Disposition: attachment; filename="'.rawurlencode((string)$attachment['original_name']).'"; filename*=UTF-8\'\''.rawurlencode((string)$attachment['original_name']));
        header('X-Content-Type-Options: nosniff');
        readfile($full);
        exit;
    }

    public static function documentGroups(): array { return ['original'=>'Originaldokumente','request'=>'Preisanfrage-Dokumente','working'=>'Bearbeitete Versionen','final'=>'Ergebnisdokumente','archive'=>'Archiv']; }

    public static function documentGroupLabel(string $code): string { $m=\App\Services\TenderDocumentService::documentGroups(); return $m[$code] ?? 'Dokumente'; }

    public static function documentsByGroup(array $documents): array {
        $grouped = array_fill_keys(array_keys(\App\Services\TenderDocumentService::documentGroups()), []);
        foreach ($documents as $document) {
            $group = trim((string)($document['document_group'] ?? 'original')) ?: 'original';
            if (!array_key_exists($group, $grouped)) { $grouped[$group] = []; }
            $grouped[$group][] = $document;
        }
        return $grouped;
    }

    public static function storeDocuments(PDO $pdo, int $tenderId, string $group, ?array $files, string $note=''): array {
        \App\Services\TenderSchemaService::schemaEnsure($pdo);
        if(!$files || !is_array($files['name'] ?? null)){ return ['count'=>0,'errors'=>[]]; }
        $groups=\App\Services\TenderDocumentService::documentGroups(); if(!isset($groups[$group])) $group='original';
        $allowed=['application/pdf','image/jpeg','image/png','image/webp','text/plain','text/csv','application/zip','application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','application/msword','application/vnd.ms-excel'];
        $dir=\App\Services\TenderDocumentService::storageRoot().'/'.$tenderId;
        if(!is_dir($dir) && !@mkdir($dir,0770,true) && !is_dir($dir)){ throw new RuntimeException('Ausschreibungs-Dokumentenordner konnte nicht angelegt werden.'); }
        $finfo=new finfo(FILEINFO_MIME_TYPE); $count=0; $errors=[]; $names=$files['name'];
        foreach($names as $i=>$name){
            $err=(int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE); if($err===UPLOAD_ERR_NO_FILE) continue; if($err!==UPLOAD_ERR_OK){$errors[]=(string)$name.': Uploadfehler '.$err; continue;}
            $tmp=(string)($files['tmp_name'][$i] ?? ''); if($tmp===''||!is_uploaded_file($tmp)){$errors[]=(string)$name.': Datei nicht lesbar.'; continue;}
            $mime=$finfo->file($tmp) ?: 'application/octet-stream'; if(!in_array($mime,$allowed,true)){$errors[]=(string)$name.': Dateityp nicht erlaubt ('.$mime.').'; continue;}
            $compare=in_array($group,['original','final'],true);
            $ownsTransaction=$compare&&!$pdo->inTransaction();$created=null;
            if($ownsTransaction)$pdo->beginTransaction();
            try{
                if($compare){
                    // Same parent lock as the tenant upload path prevents concurrent cross-group copies.
                    $lock=$pdo->prepare('SELECT id FROM tenders WHERE id=?'.($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':''));$lock->execute([$tenderId]);
                    if(!$lock->fetchColumn())throw new \InvalidArgumentException('Ausschreibung nicht gefunden.');
                    $hash=hash_file('sha256',$tmp);
                    if($hash===false)throw new \InvalidArgumentException('Dateiinhalt konnte nicht geprüft werden.');
                    TenderDocumentContentGuard::assertDistinct($pdo,dirname(__DIR__,2),$tenderId,$group,$hash);
                }
                $safe=UploadFilename::normalize((string)$name);
                $stored=date('Ymd_His').'_'.bin2hex(random_bytes(5)).'_'.$safe;
                $target=$dir.'/'.$stored;
                if(!move_uploaded_file($tmp,$target))throw new \InvalidArgumentException('Datei konnte nicht gespeichert werden.');
                $created=$target;$rel=$tenderId.'/'.$stored;
                $st=$pdo->prepare('INSERT INTO tender_documents (tender_id,document_group,original_name,storage_path,mime_type,size_bytes,version_no,note,uploaded_by,created_at) VALUES (:tender_id,:grp,:name,:path,:mime,:size,1,:note,:user,NOW())');
                $st->execute([':tender_id'=>$tenderId,':grp'=>$group,':name'=>$safe,':path'=>$rel,':mime'=>$mime,':size'=>filesize($target)?:0,':note'=>$note,':user'=>current_user_id()]);
                if($ownsTransaction)$pdo->commit();
                $count++;
            }catch(Throwable $error){
                if($ownsTransaction&&$pdo->inTransaction())$pdo->rollBack();
                // Preserve the file if commit succeeded but its acknowledgement failed.
                if($created!==null){
                    $check=$pdo->prepare('SELECT COUNT(*) FROM tender_documents WHERE storage_path=?');$check->execute([$rel]);
                    if(!(int)$check->fetchColumn())@unlink($created);
                }
                if($error instanceof \InvalidArgumentException){$errors[]=(string)$name.': '.$error->getMessage();continue;}
                throw $error;
            }
        }
        if($count>0){ \App\Services\TenderRepository::activity($pdo,$tenderId,'documents.uploaded',$count.' Dokument(e) hochgeladen',['group'=>$group]); }
        return ['count'=>$count,'errors'=>$errors];
    }

    public static function documentFull(PDO $pdo, int $docId, int $tenderId=0): array {
        $sql='SELECT d.*, t.title AS tender_title FROM tender_documents d JOIN tenders t ON t.id=d.tender_id WHERE d.id=:id AND '.\App\Tenancy\TenantTenderTrash::activeSql($pdo); $params=[':id'=>$docId];
        if($tenderId>0){ $sql.=' AND d.tender_id=:tender_id'; $params[':tender_id']=$tenderId; }
        $sql.=' LIMIT 1'; $st=$pdo->prepare($sql); $st->execute($params); $doc=$st->fetch(); if(!$doc) throw new RuntimeException('Dokument nicht gefunden.'); return $doc;
    }

    public static function attachRequestDocuments(PDO $pdo, int $tenderId, int $requestId, array $documentIds, bool $replace = false): array {
        $documentIds = array_values(array_unique(array_filter(array_map('intval', $documentIds), static fn($v) => $v > 0)));
        if ($replace) {
            $pdo->prepare('DELETE FROM tender_price_request_documents WHERE request_id=:rid')->execute([':rid'=>$requestId]);
        }
        if (!$documentIds) {
            return ['selected'=>0,'valid'=>0,'attached'=>0,'ids'=>[]];
        }
        $in = implode(',', array_fill(0, count($documentIds), '?'));
        $params = array_merge([$tenderId], $documentIds);
        $st = $pdo->prepare('SELECT id FROM tender_documents WHERE tender_id=? AND id IN ('.$in.')');
        $st->execute($params);
        $validIds = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);
        $ins = $pdo->prepare('INSERT IGNORE INTO tender_price_request_documents (request_id,document_id) VALUES (:rid,:doc)');
        $attached = 0;
        foreach ($validIds as $docId) {
            $ins->execute([':rid'=>$requestId, ':doc'=>$docId]);
            $attached += (int)$ins->rowCount();
        }
        return ['selected'=>count($documentIds),'valid'=>count($validIds),'attached'=>$attached,'ids'=>$validIds];
    }

    public static function finalDocuments(PDO $pdo, int $tenderId): array {
        $st = $pdo->prepare('SELECT * FROM tender_documents WHERE tender_id=:id AND document_group="final" ORDER BY created_at DESC,id DESC');
        $st->execute([':id'=>$tenderId]);
        return $st->fetchAll() ?: [];
    }

    public static function documentsAsMailAttachments(array $documents): array {
        $root = \App\Services\TenderDocumentService::storageRoot();
        $rootReal = realpath($root) ?: $root;
        $attachments = [];
        $errors = [];
        foreach ($documents as $doc) {
            $rel = ltrim((string)($doc['storage_path'] ?? ''), '/');
            $full = realpath($root . '/' . $rel);
            if (!$full || !str_starts_with($full, $rootReal) || !is_file($full)) {
                $errors[] = (string)($doc['original_name'] ?? 'Dokument') . ': Datei nicht gefunden.';
                continue;
            }
            $content = file_get_contents($full);
            if ($content === false) {
                $errors[] = (string)($doc['original_name'] ?? 'Dokument') . ': Datei nicht lesbar.';
                continue;
            }
            $attachments[] = [
                'name' => (string)($doc['original_name'] ?? basename($full)),
                'mime' => (string)($doc['mime_type'] ?: 'application/octet-stream'),
                'content' => $content,
            ];
        }
        return ['attachments'=>$attachments, 'errors'=>$errors];
    }
}
