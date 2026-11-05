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
        return self::applyResolved($pdo,static fn()=>OfferPortalTokenService::find($pdo,$token,true),$input,$server,$actorId,$archive,$notify,false);
    }

    /**
     * Prepared tenant backend; not connected to the public POST route yet.
     * Both post-commit adapters are required: never fall back to unscoped legacy services.
     * Adapters receive the verified pre-decision offer, action, reason, customer name, email and the committed decision receipt.
     * Only the bearer binding determines offer/tenant; input IDs and login state confer no access.
     */
    public static function applyPublic(PDO $pdo,string|\App\Tenancy\TenantOfferLinkGrant $token,array $input,array $server,callable $archive,callable $notify): array
    {
        return self::applyResolved($pdo,static function()use($pdo,$token,$server):?array {
            try{return \App\Tenancy\TenantPublicOfferAccess::offer($pdo,$token,(string)($server['HTTP_HOST']??''),true);}
            catch(\DomainException){return null;}
        },$input,$server,null,$archive,$notify,true);
    }

    private static function applyResolved(PDO $pdo,callable $resolve,array $input,array $server,?int $actorId,?callable $archive,?callable $notify,bool $tenantScoped):array
    {
        // Own this transaction; do not commit/roll back a caller's pending changes.
        $pdo->beginTransaction();
        try {
            $offer=$resolve();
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
            $decisionId=$tenantScoped?(int)($pdo instanceof \App\Core\AuditedPDO?$pdo->lastInsertIdForTable('offer_customer_actions'):$pdo->lastInsertId()):0;
            if($tenantScoped&&$decisionId<=0)throw new \RuntimeException('Kundenentscheidung konnte nicht zugeordnet werden.');
            $sets='status=:status, customer_response_status=:response, customer_response_reason=:reason, customer_response_at=NOW(), updated_at=NOW()';
            foreach(['accepted','rejected'] as $status)if($action===$status&&DatabaseSchema::hasColumn($pdo,'offers',$status.'_at'))$sets.=', '.$status.'_at=NOW()';
            $params=[':status'=>$action==='change_requested'?'review':$action,':response'=>$action,':reason'=>$reason,':id'=>(int)$offer['id']];
            $scope='';
            if($tenantScoped){$scope=' AND tenant_id=:tenant';$params[':tenant']=(int)$offer['tenant_id'];}
            $pdo->prepare('UPDATE offers SET '.$sets.' WHERE id=:id'.$scope)->execute($params);
            $receipt=[];
            if($tenantScoped){
                $s=$pdo->prepare('SELECT * FROM offers WHERE tenant_id=? AND id=?');$s->execute([(int)$offer['tenant_id'],(int)$offer['id']]);
                $receipt=['action_id'=>$decisionId,'offer'=>$s->fetch(PDO::FETCH_ASSOC)];
                if(!$receipt['offer'])throw new \RuntimeException('Gespeicherter Angebotsstand fehlt.');
            }
            $pdo->commit();
        }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();error_log('Offer portal action failed: '.($tenantScoped?get_class($error):$error->getMessage()));return ['error'=>'save'];}
        if($action==='accepted'){
            try {
                $callback=$archive??static fn()=>OfferPdfArchiveService::snapshot($pdo,(int)$offer['id'],'accepted',$actorId);
                $tenantScoped?$callback($offer,$action,$reason,$name,$email,$receipt):$callback();
            }
            catch(Throwable $error){
                $message=$tenantScoped?get_class($error):$error->getMessage();
                error_log('Customer accepted offer PDF archive failed for offer '.(int)$offer['id'].': '.$message);
                $meta=['event'=>'accepted','error'=>$message];
                if($tenantScoped)$meta['tenant_id']=(int)$offer['tenant_id'];
                try{Audit::log('offer.pdf.archive.failed',null,'offer',(string)$offer['id'],$meta);}catch(Throwable){}
            }
        }
        try {
            $callback=$notify??static fn()=>OfferPortalNotificationService::notify($pdo,$offer,$action,$reason,$name,$email,null,$server);
            $tenantScoped?$callback($offer,$action,$reason,$name,$email,$receipt):$callback();
        }
        catch(Throwable $error){error_log('Offer portal notification failed after decision: '.($tenantScoped?get_class($error):$error->getMessage()));}
        return ['done'=>$action];
    }
}
