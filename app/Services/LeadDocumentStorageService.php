<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use RuntimeException;
use finfo;
use App\Core\DatabaseSchema;

final class LeadDocumentStorageService
{
    public static function root(?string $projectRoot=null): string
    {
        $root = ($projectRoot??dirname(__DIR__, 2)) . '/storage/lead_documents';
        if (!is_dir($root) && !@mkdir($root, 0770, true) && !is_dir($root)) {
            throw new RuntimeException('Dokumentenverzeichnis konnte nicht angelegt werden.');
        }
        return $root;
    }

    public static function upload(\PDO $pdo, int $leadId, ?array $files, ?int $userId = null): array
    {
        \App\Services\LeadSchemaService::ensureDocuments($pdo);
        if (!$files || !is_array($files['name'] ?? null)) {
            return ['count'=>0, 'errors'=>[]];
        }
        $allowed=[
            'application/pdf','image/jpeg','image/png','image/webp','text/plain','text/csv','application/zip',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/msword','application/vnd.ms-excel'
        ];
        $emlMimeTypes=['message/rfc822','text/plain','application/octet-stream'];
        $count=0; $errors=[];
        $dir=self::root().'/'.$leadId;
        if(!is_dir($dir) && !@mkdir($dir,0770,true) && !is_dir($dir)){
            throw new RuntimeException('Lead-Dokumentenordner konnte nicht angelegt werden.');
        }
        $finfo=new finfo(FILEINFO_MIME_TYPE);
        foreach($files['name'] as $i=>$original){
            $error=(int)($files['error'][$i]??UPLOAD_ERR_NO_FILE);
            if($error===UPLOAD_ERR_NO_FILE) continue;
            if($error!==UPLOAD_ERR_OK){$errors[]=$original.': Uploadfehler '.$error;continue;}
            $size=(int)($files['size'][$i]??0);
            if($size<1||$size>20*1024*1024){$errors[]=$original.': maximal 20 MB erlaubt.';continue;}
            $tmp=(string)($files['tmp_name'][$i]??'');
            if($tmp==='' || !is_uploaded_file($tmp)){$errors[]=$original.': ungültige Upload-Datei.';continue;}
            $mime=$finfo->file($tmp)?:'application/octet-stream';
            $extension=strtolower(pathinfo(basename((string)$original),PATHINFO_EXTENSION));
            $isEml=$extension==='eml';
            if(!in_array($mime,$allowed,true) && !($isEml && in_array($mime,$emlMimeTypes,true))){$errors[]=$original.': Dateityp '.$mime.' nicht erlaubt.';continue;}
            if($isEml){$mime='message/rfc822';}
            $original=UploadFilename::normalize((string)$original);
            $safe=UploadFilename::normalize($original, 'dokument', 120);
            $stored=bin2hex(random_bytes(18)).'_'.$safe;
            $full=$dir.'/'.$stored;
            if(!move_uploaded_file($tmp,$full)){$errors[]=$original.': konnte nicht gespeichert werden.';continue;}
            $rel=$leadId.'/'.$stored;
            $ownedTransaction=!$pdo->inTransaction();
            try {
            if($ownedTransaction)$pdo->beginTransaction();
            \App\Tenancy\LeadRecordAccess::forRecord($pdo,(int)$userId,$leadId)?->requireRecord($leadId,true);
            $st=$pdo->prepare('INSERT INTO lead_documents (lead_id,uploaded_by,original_name,stored_name,mime_type,file_size,storage_path,created_at) VALUES (:lead_id,:uploaded_by,:original_name,:stored_name,:mime_type,:file_size,:storage_path,NOW())');
            $st->execute([':lead_id'=>$leadId,':uploaded_by'=>$userId?:null,':original_name'=>basename((string)$original),':stored_name'=>$stored,':mime_type'=>$mime,':file_size'=>$size,':storage_path'=>$rel]);
            if($ownedTransaction)$pdo->commit();
            } catch (Throwable $error) {
                if($ownedTransaction && $pdo->inTransaction())$pdo->rollBack();
                @unlink($full);
                $errors[] = $original.': konnte nicht registriert werden.';
                error_log('Lead document upload failed: '.$error->getMessage());
                continue;
            }
            $count++;
        }
        return ['count'=>$count,'errors'=>$errors];
    }

    public static function rows(\PDO $pdo, int $leadId): array
    {
        \App\Services\LeadSchemaService::ensureDocuments($pdo);
        $access=\App\Tenancy\LeadRequestContext::access($pdo);
        $scope=$access?->filter(false,true) ?? ['where'=>'1=1','params'=>[]];
        $st=$pdo->prepare('SELECT d.*,u.name uploaded_by_name FROM lead_documents d JOIN leads l ON l.id=d.lead_id LEFT JOIN users u ON u.id=d.uploaded_by WHERE d.lead_id=:lead_id AND '.$scope['where'].' ORDER BY d.created_at DESC,d.id DESC');
        $st->execute([':lead_id'=>$leadId]+$scope['params']);
        return $st->fetchAll();
    }

    public static function storeBytes(\PDO $pdo,int $leadId,string $originalName,string $mime,string $binary,?int $userId=null,?int $emailImportId=null,array $meta=[],string $sourceType='outlook_mail_attachment',?string $projectRoot=null): int
    {
        // Schema-DDL führt unter MySQL zu einem impliziten Commit. Der aufrufende
        // Mailimport stellt das Schema daher vor Beginn seiner Transaktion sicher.
        if(!$pdo->inTransaction()) \App\Services\LeadMailImportSchemaService::ensure($pdo);
        $size=strlen($binary);
        if($size<1 || $size>25*1024*1024) throw new RuntimeException('Datei „'.$originalName.'“ ist leer oder größer als 25 MB.');
        $originalName=UploadFilename::normalize($originalName, 'outlook_anhang');
        $safe=UploadFilename::normalize($originalName, 'outlook_anhang', 120);
        $dir=self::root($projectRoot).'/'.$leadId;
        if(!is_dir($dir) && !@mkdir($dir,0770,true) && !is_dir($dir)) throw new RuntimeException('Lead-Dokumentenordner konnte nicht angelegt werden.');
        $stored=bin2hex(random_bytes(18)).'_'.$safe;
        $full=$dir.'/'.$stored;
        if(file_put_contents($full,$binary)!==$size) { @unlink($full); throw new RuntimeException('Anhang „'.$originalName.'“ konnte nicht gespeichert werden.'); }
        $rel=$leadId.'/'.$stored;
        $ownedTransaction=!$pdo->inTransaction();
        try {
        if($ownedTransaction)$pdo->beginTransaction();
        \App\Tenancy\LeadRecordAccess::forRecord($pdo,(int)$userId,$leadId)?->requireRecord($leadId,true);
        $cols=DatabaseSchema::columns($pdo,'lead_documents');
        if(isset($cols['source_type'],$cols['source_email_import_id'],$cols['source_meta_json'])){
            $st=$pdo->prepare('INSERT INTO lead_documents (lead_id,uploaded_by,original_name,stored_name,mime_type,file_size,storage_path,source_type,source_email_import_id,source_meta_json,created_at) VALUES (:lead_id,:uploaded_by,:original_name,:stored_name,:mime_type,:file_size,:storage_path,:source_type,:source_email_import_id,:source_meta_json,NOW())');
            $st->execute([':lead_id'=>$leadId,':uploaded_by'=>$userId?:null,':original_name'=>basename($originalName),':stored_name'=>$stored,':mime_type'=>$mime?:'application/octet-stream',':file_size'=>$size,':storage_path'=>$rel,':source_type'=>$sourceType,':source_email_import_id'=>$emailImportId,':source_meta_json'=>json_encode($meta,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
        } else {
            $st=$pdo->prepare('INSERT INTO lead_documents (lead_id,uploaded_by,original_name,stored_name,mime_type,file_size,storage_path,created_at) VALUES (:lead_id,:uploaded_by,:original_name,:stored_name,:mime_type,:file_size,:storage_path,NOW())');
            $st->execute([':lead_id'=>$leadId,':uploaded_by'=>$userId?:null,':original_name'=>basename($originalName),':stored_name'=>$stored,':mime_type'=>$mime?:'application/octet-stream',':file_size'=>$size,':storage_path'=>$rel]);
        }
        if($ownedTransaction)$pdo->commit();
        } catch (Throwable $error) {
            if($ownedTransaction && $pdo->inTransaction())$pdo->rollBack();
            @unlink($full);
            throw $error;
        }
        $lookup=$pdo->prepare('SELECT id FROM lead_documents WHERE lead_id=:lead AND storage_path=:path');
        $lookup->execute([':lead'=>$leadId,':path'=>$rel]);return (int)$lookup->fetchColumn();
    }

    public static function absolutePath(array $document, ?string $projectRoot=null): string
    {
        $root = realpath(self::root($projectRoot));
        $storagePath = ltrim(str_replace('\\', '/', (string)($document['storage_path'] ?? '')), '/');
        $full = $root !== false ? realpath($root.'/'.$storagePath) : false;
        if ($root === false || $full === false || !is_file($full) || !str_starts_with($full, $root.DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('Gespeichertes Lead-Dokument nicht gefunden: '.(string)($document['original_name'] ?? 'unbekannt'));
        }
        return $full;
    }
}
