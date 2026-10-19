<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Auth\Auth;
use App\Core\DatabaseSchema;
use PDO;
/** Invisible preparation: record the actual rendered version before the routes are switched. */
final class TenantCustomerDocumentTransitionForms
{
    public static function prepare(PDO $pdo,string $page,int $document=0,array $rendered=[],?array $attachmentIds=null,?array $approvals=null,?array $renderedAttachments=null): array
    {
        if (!TenantWorkspace::enabled() || !DatabaseSchema::cachedTableExists($pdo,'tenant_document_legacy_binding')) return [];
        $tenant=(int)$pdo->query('SELECT tenant_id FROM tenant_document_legacy_binding WHERE id=1 AND is_active=1')->fetchColumn();
        if (!$tenant) return [];
        $actor=(int)(Auth::user()['id']??0);if (!$actor || Auth::isViewAsActive() || Auth::isImpersonating()) return [];
        $workspace=(new TenantWorkspace($pdo))->state($actor,$_SESSION);
        if ((int)($workspace['current']['id']??0)!==$tenant) return [];
        $context=['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$workspace['revision']];
        $secret=$_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
        if ($page==='upload') return ['documentUploadForm'=>TenantCustomerDocumentForm::sign($context,'upload',0,hash('sha256','upload:'.$tenant),$secret)];
        $expected=hash('sha256','new-document:'.$tenant);$offer=0;
        if ($document) {
            $q=$pdo->prepare('SELECT offer_id FROM customer_documents WHERE id=? AND tenant_id=?');$q->execute([$document,$tenant]);$row=$q->fetch(PDO::FETCH_ASSOC);if (!$row) return [];
            $offer=(int)($row['offer_id']??0);
            $captured=(new TenantCustomerDocumentState($pdo))->capture($tenant,$offer,$document,false);
            // Legacy reads span several queries. Never sign a newer row than the one actually rendered.
            foreach($captured['document'] as $key=>$value) if(!array_key_exists($key,$rendered) || (string)$rendered[$key]!== (string)$value) return [];
            if($attachmentIds!==null) {$actual=array_map('intval',array_column($captured['attachments'],'attachment_document_id'));$shown=array_map('intval',$attachmentIds);sort($actual);sort($shown);if($actual!==$shown)return [];}
            if($captured['attachments']) {
                if($renderedAttachments===null)return [];
                $shown=[];foreach($renderedAttachments as $attachment)$shown[(int)$attachment['id']]=$attachment;
                foreach($captured['attachments'] as $attachment) {
                    $id=(int)$attachment['attachment_document_id'];if(!isset($shown[$id]))return [];
                    foreach(['document_type','title','original_name','stored_name','mime_type','file_size','storage_path','updated_at'] as $field) {
                        if(!array_key_exists($field,$shown[$id]) || (string)$attachment[$field]!==(string)$shown[$id][$field])return [];
                    }
                }
            }
            if($approvals!==null) {foreach($captured['approvals'] as $approval) {$shown=null;foreach($approvals as $candidate)if((int)$candidate['id']===(int)$approval['id']){$shown=$candidate;break;}if($shown===null)return [];foreach($approval as $key=>$value)if((string)($shown[$key]??'')!==(string)$value)return [];}if(count($approvals)!==count($captured['approvals']))return [];}
            $expected=TenantCustomerDocumentState::version($captured);
        }
        if ($page==='edit') return ['documentEditForm'=>TenantCustomerDocumentForm::sign($context,'edit',$document,$expected,$secret),
            'documentRestoreForm'=>$document?TenantOfferCustomerDocumentForm::sign($actor,$tenant,$offer,$document,'restore_version',$context['workspace'],$expected,$secret):null];
        $forms=[];foreach(array_keys(TenantOfferCustomerDocumentActionCatalog::FORM_ACTIONS) as $action) $forms[$action]=TenantOfferCustomerDocumentForm::sign($actor,$tenant,$offer,$document,$action,$context['workspace'],$expected,$secret);
        return ['documentTransitionForms'=>$forms];
    }
}
