<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\{MailMessage,OfferApprovalService};
use PDO;

/** Final fresh check after preparation/commit, before any transport invocation. Never refreshes OAuth. */
final class TenantOfferDispatchGuard
{
    public function __construct(private readonly PDO $pdo) {}

    public static function profileFingerprint(PDO $pdo,int $tenant,bool $personal): string
    {
        (new TenantMailRelease($pdo))->requireEnabled($tenant);
        $s=$pdo->prepare('SELECT values_json,smtp_password_encrypted FROM tenant_mail_settings WHERE tenant_id=?');$s->execute([$tenant]);
        $profile=$s->fetch(PDO::FETCH_ASSOC);
        if(!$profile)throw new PermissionConflict('Maileinstellungen sind nicht mehr verfügbar.');
        $values=TenantMailCatalog::validate(json_decode($profile['values_json'],true,512,JSON_THROW_ON_ERROR));
        if($values['transport']==='disabled')throw new PermissionConflict('Mailversand ist inzwischen deaktiviert.');
        if(!$personal&&$values['transport']==='microsoft_graph_system'){
            $s=$pdo->prepare('SELECT connected_email,granted_scopes,revision,(access_token_encrypted IS NOT NULL AND refresh_token_encrypted IS NOT NULL AND client_secret_encrypted IS NOT NULL) connected FROM tenant_mail_m365_connections WHERE tenant_id=?');$s->execute([$tenant]);
            $profile['connection']=$s->fetch(PDO::FETCH_ASSOC);
            if(!$profile['connection']||!(int)$profile['connection']['connected'])throw new PermissionConflict('Microsoft-Verbindung ist nicht mehr verfügbar.');
        }
        return hash('sha256',json_encode($profile,JSON_THROW_ON_ERROR));
    }

    /** Only a digest is stored; no body, attachment content or credentials in the audit. */
    public static function messageHash(MailMessage $message): string
    {
        $data=get_object_vars($message);$data['body']=hash('sha256',$message->body);
        foreach($data['attachments'] as &$attachment){$attachment['content']=hash('sha256',$attachment['content']);}unset($attachment);
        return hash('sha256',json_encode($data,JSON_THROW_ON_ERROR));
    }

    /** $documentSha256: bound customer document; attached in PDF mode, behind the customer link in link mode. */
    public function check(int $actor,int $tenant,int $offer,string $expected,string $request,string $payload,int $document,array $prepared,string $profile,?array $sender,string $mode='pdf',?string $documentSha256=null): void
    {
        $action=TenantOfferMailMode::action($mode);
        TenantOfferMailReadSnapshot::run($this->pdo,$actor,$tenant,$offer,$action,function()use($actor,$tenant,$offer,$expected,$request,$payload,$document,$prepared,$profile,$sender,$mode,$action,$documentSha256):void{
            $pdo=$this->pdo;$access=new TenantOfferAccess($pdo);$row=$access->offer($actor,$tenant,$offer,$action);
            $access->customer($tenant,(int)$row['customer_id']);
            $snapshot=(new TenantOfferContentSnapshot($pdo))->capture($tenant,$offer);
            if(!hash_equals($expected,hash('sha256',json_encode($snapshot,JSON_THROW_ON_ERROR)))||!OfferApprovalService::customerSendAllowed($row,$pdo,$actor,false)){
                throw new PermissionConflict('Angebotsstand oder Freigabe wurde vor dem Versand geändert.');
            }
            $message=$prepared['message'];
            if($message->tenantId!==$tenant)throw new PermissionConflict('Nachricht gehört nicht zum Versandmandanten.');
            TenantOfferMailLinks::assertInSnapshot($pdo,$actor,$tenant,$offer,$mode,$message->subject,$message->body);
            if(!hash_equals($profile,self::profileFingerprint($pdo,$tenant,$sender!==null)))throw new PermissionConflict('Maileinstellungen wurden vor dem Versand geändert.');
            if($sender!==null){
                $current=(new TenantM365SenderAccess($pdo))->requireSender($actor,$tenant,(int)$sender['id']);
                if(!hash_equals(TenantM365SenderAccess::identity($sender),TenantM365SenderAccess::identity($current))
                    ||($sender['display_name']??'')!==($current['display_name']??'')||($sender['reply_to_address']??'')!==($current['reply_to_address']??'')){
                    throw new PermissionConflict('Microsoft-Absender wurde vor dem Versand geändert.');
                }
            }
            $s=$pdo->prepare("SELECT d.payload_hash,d.document_id,d.recipient,d.subject,d.status,a.sha256,a.is_immutable,b.business_hash,b.document_id binding_document
                FROM tenant_offer_deliveries d JOIN offer_documents a ON a.id=d.document_id AND a.offer_id=d.offer_id
                JOIN tenant_offer_approval_documents b ON b.tenant_id=d.tenant_id AND b.offer_id=d.offer_id
                WHERE d.tenant_id=? AND d.offer_id=? AND d.actor_id=? AND d.request_key=?");
            $s->execute([$tenant,$offer,$actor,$request]);$attempt=$s->fetch(PDO::FETCH_ASSOC);
            if(!$attempt||$attempt['status']!=='sending'||!hash_equals($payload,$attempt['payload_hash'])
                ||(int)$attempt['document_id']!==$document||(int)$attempt['binding_document']!==$document||!(int)$attempt['is_immutable']
                ||!TenantOfferDeliveredState::matches($pdo,$tenant,$offer,$snapshot,$attempt['business_hash'])
                ||($mode==='link'
                    ?($message->attachments!==[]||!is_string($documentSha256)||!hash_equals($attempt['sha256'],$documentSha256)||!$this->linkBound($tenant,$offer,$request,$document))
                    :!hash_equals($attempt['sha256'],hash('sha256',$message->attachments[0]['content'])))
                ||$attempt['recipient']!==$message->to||$attempt['subject']!==$message->subject){
                throw new PermissionConflict('Versandnachweis oder PDF-Bindung wurde geändert.');
            }
            $s=$pdo->prepare("SELECT after_values FROM tenant_offer_workflow_audit WHERE tenant_id=? AND offer_id=? AND actor_id=? AND action_code='pdf.send.prepared' AND request_key=?");
            $s->execute([$tenant,$offer,$actor,substr(hash('sha256','pdf.send.prepared:'.$request),0,32)]);
            $proof=json_decode((string)$s->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
            if(!is_string($proof['message_sha256']??null)||!hash_equals($proof['message_sha256'],self::messageHash($message)))throw new PermissionConflict('Nachricht passt nicht zum vorbereiteten Versandauftrag.');
            if((($proof['mail_mode']??'pdf')==='link')!==($mode==='link'))throw new PermissionConflict('Versandart passt nicht zum vorbereiteten Versandauftrag.');
        });
    }

    /** The customer link created with this attempt is still active and points to the bound document. */
    private function linkBound(int $tenant,int $offer,string $request,int $document): bool
    {
        $s=$this->pdo->prepare("SELECT COUNT(*) FROM tenant_offer_customer_links WHERE tenant_id=? AND offer_id=? AND request_key=? AND document_id=? AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP(6)");
        $s->execute([$tenant,$offer,$request,$document]);
        return (int)$s->fetchColumn()===1;
    }
}
