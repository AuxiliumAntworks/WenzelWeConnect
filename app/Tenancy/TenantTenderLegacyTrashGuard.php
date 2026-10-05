<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use PDO;

/** Keep still-enabled legacy links and forms from bypassing the reversible trash. */
final class TenantTenderLegacyTrashGuard
{
    public static function protect(PDO $pdo, string $path, array $get, array $post): void
    {
        if (!TenantTenderTrash::ready($pdo)) return;
        $ids=[];
        $integer=static fn(mixed $value):int => is_scalar($value) ? max(0,(int)filter_var($value,FILTER_VALIDATE_INT)) : 0;
        foreach ([$get,$post] as $input) {
            if ($id=$integer($input['tender_id']??null)) $ids[]=$id;
            if (in_array($path,['/system/tenders/show','/system/tenders/edit','/system/tenders/approval','/system/tenders/final-documents-mail'],true)
                && ($id=$integer($input['id']??null))) $ids[]=$id;
            foreach (['request_id'=>'tender_price_requests','document_id'=>'tender_documents','attachment_id'=>'tender_price_request_message_attachments'] as $key=>$table) {
                $id=$integer($input[$key]??null);
                if (!$id || !DatabaseSchema::tableExists($pdo,$table)) continue;
                $sql=$key==='attachment_id'?'SELECT r.tender_id FROM tender_price_request_message_attachments a JOIN tender_price_requests r ON r.id=a.request_id WHERE a.id=?':"SELECT tender_id FROM $table WHERE id=?";
                $s=$pdo->prepare($sql);
                $s->execute([$id]); if ($parent=$s->fetchColumn()) $ids[]=(int)$parent;
            }
        }
        if (in_array($path,['/tender/request','/ausschreibung/anfrage','/tender/request-document','/ausschreibung/dokument','/tender/request-attachment','/ausschreibung/anhang'],true)
            && is_string($get['token']??null) && trim($get['token'])!=='' && strlen($get['token'])<=255) {
            $s=$pdo->prepare('SELECT tender_id FROM tender_price_requests WHERE access_token=?');
            $s->execute([trim($get['token'])]); $ids=array_merge($ids,array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN)));
        }
        $ids=array_values(array_unique($ids)); sort($ids);
        foreach ($ids as $id) {
            // Legacy handlers own their transactions. A connection lock bridges the
            // whole request without nesting a transaction or rewriting their workflow.
            $lock=TenantTenderTrash::acquire($pdo,$id);
            register_shutdown_function(static function()use($pdo,$lock):void {TenantTenderTrash::release($pdo,$lock);});
            $s=$pdo->prepare('SELECT deleted_at FROM tenant_tender_trash WHERE tender_id=?');
            $s->execute([$id]);
            if ($s->fetchColumn()) throw new \DomainException('Ausschreibung nicht verfügbar.');
        }
    }
}
