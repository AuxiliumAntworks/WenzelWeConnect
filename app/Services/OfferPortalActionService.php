<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\Audit;
use App\Core\DatabaseSchema;

final class OfferPortalActionService
{
    public static function apply(PDO $pdo,string $token,array $input,array $server,?int $actorId=null,?callable $archive=null,?callable $notify=null): array
    {
        if(\App\Tenancy\OfferReadMode::enabled())return ['error'=>'tenant_workflow_unavailable'];
        $pdo->beginTransaction();
        try {
            $offer=OfferPortalTokenService::find($pdo,$token,true);
            if(!$offer){$pdo->rollBack();return ['error'=>'token'];}
            if(($offer['customer_response_status']??'')==='accepted'||($offer['status']??'')==='accepted'){
                $pdo->commit();return ['done'=>'accepted'];
            }
            $action=(string)($input['customer_action']??'');
            $reason=trim((string)($input['reason']??''));
            if(!in_array($action,['accepted','rejected','change_requested'],true)){$pdo->rollBack();return ['error'=>'action'];}
            if($action!=='accepted'&&$reason===''){$pdo->rollBack();return ['error'=>'reason'];}
            $name=trim((string)($input['customer_name']??''));$email=trim((string)($input['customer_email']??''));
            $pdo->prepare('INSERT INTO offer_customer_actions (offer_id,action_type,reason,customer_name,customer_email,ip_address,user_agent,created_at) VALUES (:offer,:action,:reason,:name,:email,:ip,:agent,NOW())')
                ->execute([':offer'=>(int)$offer['id'],':action'=>$action,':reason'=>$reason,':name'=>$name,':email'=>$email,':ip'=>(string)($server['REMOTE_ADDR']??''),':agent'=>substr((string)($server['HTTP_USER_AGENT']??''),0,500)]);
            $sets='status=:status, customer_response_status=:response, customer_response_reason=:reason, customer_response_at=NOW(), updated_at=NOW()';
            foreach(['accepted','rejected'] as $status)if($action===$status&&DatabaseSchema::hasColumn($pdo,'offers',$status.'_at'))$sets.=', '.$status.'_at=NOW()';
            $pdo->prepare('UPDATE offers SET '.$sets.' WHERE id=:id')->execute([':status'=>$action==='change_requested'?'review':$action,':response'=>$action,':reason'=>$reason,':id'=>(int)$offer['id']]);
            $pdo->commit();
        }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();error_log('Offer portal action failed: '.$error->getMessage());return ['error'=>'save'];}
        if($action==='accepted'){
            try {($archive??static fn()=>OfferPdfArchiveService::snapshot($pdo,(int)$offer['id'],'accepted',$actorId))();}
            catch(Throwable $error){
                error_log('Customer accepted offer PDF archive failed for offer '.(int)$offer['id'].': '.$error->getMessage());
                try{Audit::log('offer.pdf.archive.failed',null,'offer',(string)$offer['id'],['event'=>'accepted','error'=>$error->getMessage()]);}catch(Throwable){}
            }
        }
        try {($notify??static fn()=>OfferPortalNotificationService::notify($pdo,$offer,$action,$reason,$name,$email,null,$server))();}
        catch(Throwable $error){error_log('Offer portal notification failed after decision: '.$error->getMessage());}
        return ['done'=>$action];
    }
}
