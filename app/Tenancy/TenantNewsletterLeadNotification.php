<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Services\{LeadNotificationQueueService,UserNotificationPreferenceService};
use PDO;
/** Same delayed customer activity notification, with the tenant's customer responsibility. */
final class TenantNewsletterLeadNotification
{
    public static function notify(NewsletterTenantScope $scope,int $lead):void
    {
        try{
            $scope->lead($lead);
            $s=$scope->pdo->prepare('SELECT l.subject,l.customer_id,c.name,r.default_sales_contact_id FROM leads l JOIN customers c ON c.id=l.customer_id LEFT JOIN customer_tenant_relations r ON r.customer_id=c.id AND r.tenant_id=l.tenant_id WHERE l.id=? AND l.tenant_id=?');$s->execute([$lead,$scope->tenant]);$row=$s->fetch(PDO::FETCH_ASSOC);
            if(!$row || !(int)$row['default_sales_contact_id'])return;
            $url=(new TenantNewsletterMail($scope))->url('/system/leads/show?id='.$lead);
            foreach(UserNotificationPreferenceService::usersForContact($scope->pdo,(int)$row['default_sales_contact_id']) as $user){
                if(!self::recipient($scope->pdo,$scope->tenant,(int)$user['id'])||!UserNotificationPreferenceService::enabled($scope->pdo,(int)$user['id'],'customer_lead_created')||!filter_var($user['email'],FILTER_VALIDATE_EMAIL))continue;
                LeadNotificationQueueService::enqueue($scope->pdo,$lead,(int)$user['id'],'customer_lead_created',$scope->actor,'',[
                    'tenant_id'=>$scope->tenant,'to'=>$user['email'],'subject'=>'Neuer Lead: '.$row['name'].' · '.$row['subject'],
                    'body'=>'Neuer Lead für Ihren Kunden '.$row['name'].".\n\n".$row['subject']."\n\n".$url,
                    'from_email'=>'','from_name'=>'','reply_to'=>'',
                ]);
            }
        }catch(\Throwable $e){error_log('Tenant presentation activity notification: '.$e->getMessage());}
    }
    public static function recipient(PDO $pdo,int $tenant,int $actor):bool
    {
        try{(new TenantAccess($pdo))->requireForUser($actor,$tenant);return true;}catch(\DomainException){return false;}
    }
    public static function stillResponsible(PDO $pdo,array $lead,array $row,int $tenant):bool
    {
        if((int)($lead['tenant_id']??0)!==$tenant||!self::recipient($pdo,$tenant,(int)$row['recipient_user_id']))return false;
        $s=$pdo->prepare('SELECT default_sales_contact_id FROM customer_tenant_relations WHERE tenant_id=? AND customer_id=? AND status NOT IN ("blocked","archived")');$s->execute([$tenant,$lead['customer_id']]);$contact=(int)$s->fetchColumn();
        foreach(UserNotificationPreferenceService::usersForContact($pdo,$contact) as $user)if((int)$user['id']===(int)$row['recipient_user_id'])return true;
        return false;
    }
}
