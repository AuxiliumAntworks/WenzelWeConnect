<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\Env;
use PDO;

/** Existing activity/calendar adapters, called once after the new lead is committed. No transport in a DB transaction. */
final class TenantOfferLeadFollowUp
{
    private const STEPS=['activity','calendar'];
    public function __construct(private readonly PDO $pdo,private readonly ?\Closure $activity=null,private readonly ?\Closure $calendar=null) {}
    private static function key(int $delivery,string $step):string{return substr(hash('sha256','pdf.send.lead.'.$step.':'.$delivery),0,32);}

    public static function results(PDO $pdo,int $tenant,int $offer,int $delivery):array
    {
        $out=[];
        foreach(self::STEPS as $step){$s=$pdo->prepare('SELECT after_values FROM tenant_offer_workflow_audit WHERE tenant_id=? AND offer_id=? AND action_code=? AND request_key=?');$s->execute([$tenant,$offer,'pdf.send.lead.'.$step,self::key($delivery,$step)]);$v=json_decode((string)($s->fetchColumn()?:'{}'),true);$out[$step]=is_array($v)&&(int)($v['delivery_id']??0)===$delivery?($v['status']??'missing'):'missing';}
        return $out;
    }

    public function run(int $actor,int $tenant,int $offer,int $delivery,int $lead):void
    {
        if($this->pdo->inTransaction())throw new \LogicException('Lead follow-ups require committed business data.');
        foreach(self::STEPS as $step){
            $claimed=false;
            try{
                $this->pdo->beginTransaction();
                $s=$this->pdo->prepare("SELECT l.source FROM tenant_offer_deliveries d JOIN leads l ON l.tenant_id=d.tenant_id AND l.offer_id=d.offer_id AND l.responsible_user_id=d.actor_id WHERE d.id=? AND d.tenant_id=? AND d.offer_id=? AND d.actor_id=? AND d.status='sent' AND l.id=? AND l.source='offer_mail' AND l.source_reference=? FOR UPDATE");
                $s->execute([$delivery,$tenant,$offer,$actor,$lead,TenantOfferLeadEvent::reference($tenant,$delivery)]);
                if(!$s->fetchColumn()){$this->pdo->rollBack();return;}
                $s=$this->pdo->prepare('SELECT id FROM tenant_offer_workflow_audit WHERE tenant_id=? AND request_key=?');$s->execute([$tenant,self::key($delivery,$step)]);
                if($s->fetchColumn()){$this->pdo->commit();continue;}
                $this->pdo->prepare('INSERT INTO tenant_offer_workflow_audit(tenant_id,offer_id,actor_id,action_code,request_key,before_values,after_values) VALUES(?,?,?,?,?,NULL,?)')->execute([$tenant,$offer,$actor,'pdf.send.lead.'.$step,self::key($delivery,$step),json_encode(['delivery_id'=>$delivery,'lead_id'=>$lead,'status'=>'processing'],JSON_THROW_ON_ERROR)]);
                $this->pdo->commit();$claimed=true;
                TenantOfferLeadEvent::requireMode($this->pdo,$tenant);
                (new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,TenantOfferMailMode::action(TenantOfferMailMode::forDelivery($this->pdo,$tenant,$offer,$delivery)));
                // The existing adapters recheck recipient visibility/account and the exact calendar binding.
                $callback=$step==='activity'?$this->activity:$this->calendar;
                if($callback===null&&Env::get('APP_ENV')==='local')throw new \DomainException('Externe Lead-Folgeaktionen sind lokal gesperrt.');
                $result=($callback??($step==='activity'
                    ?static fn(PDO $pdo,int $lead,int $actor)=>\App\Services\CustomerActivityNotificationService::notify($pdo,'customer_lead_created',$lead,$actor)
                    :static fn(PDO $pdo,int $lead,int $actor)=>\App\Services\LeadCalendarSyncService::sync($actor,$_SERVER,$pdo,$lead,false)))($this->pdo,$lead,$actor);
                $this->result($actor,$tenant,$offer,$delivery,$lead,$step,$step==='calendar'&&$result!==true?'failed':'processed');
            }catch(\Throwable $error){
                if($this->pdo->inTransaction())$this->pdo->rollBack();
                error_log('Offer lead follow-up failed: '.$tenant.'/'.$offer.'/'.$delivery.'/'.$step.' '.get_class($error));
                if($claimed)try{$this->result($actor,$tenant,$offer,$delivery,$lead,$step,'failed');}catch(\Throwable $writeError){error_log('Offer lead follow-up result unavailable: '.$delivery.'/'.$step.' '.get_class($writeError));}
            }
        }
    }

    private function result(int $actor,int $tenant,int $offer,int $delivery,int $lead,string $step,string $status):void
    {
        $this->pdo->prepare('UPDATE tenant_offer_workflow_audit SET after_values=? WHERE tenant_id=? AND offer_id=? AND actor_id=? AND action_code=? AND request_key=?')->execute([json_encode(['delivery_id'=>$delivery,'lead_id'=>$lead,'status'=>$status],JSON_THROW_ON_ERROR),$tenant,$offer,$actor,'pdf.send.lead.'.$step,self::key($delivery,$step)]);
    }
}
