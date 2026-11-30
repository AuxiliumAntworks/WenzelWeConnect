<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Audit;
use App\Core\DatabaseSchema;
use PDO;
use Throwable;

/** Internal notifications to users linked to the customer’s Wenzel sales contact, never to customer email addresses. */
final class CustomerActivityNotificationService
{
    public static function notify(PDO $pdo,string $event,int $entityId,?int $actorId=null,string $change='',?MailTransport $transport=null): array
    {
        $sent=[];
        try {
            if (!in_array($event,['customer_offer_created','customer_lead_created','customer_lead_changed'],true) || $entityId<1 || $pdo->inTransaction()) { return []; }
            $isOffer=$event==='customer_offer_created';
            $table=$isOffer?'offers':'leads';
            $title=$isOffer?'title':'subject';
            $tenantSelect=DatabaseSchema::cachedHasColumn($pdo,$table,'tenant_id')?'e.tenant_id':'NULL';
            $stmt=$pdo->prepare('SELECT e.id,e.'.$title.' AS title,e.customer_id,'.$tenantSelect.' AS tenant_id,c.name AS customer_name,c.default_sales_contact_id FROM '.$table.' e JOIN customers c ON c.id=e.customer_id WHERE e.id=:id');
            $stmt->execute([':id'=>$entityId]);$row=$stmt->fetch(PDO::FETCH_ASSOC);
            // Records of a tenant notify that tenant's customer manager from its customer relation. Since 28.11.2026 (GM-5)
            // also for the legacy owner, whose relation mirrors the former customers column (TenantLegacyCustomerMirror).
            if ($row && (int)$row['tenant_id']>0 && DatabaseSchema::cachedTableExists($pdo,'customer_tenant_relations')) {
                $relation=$pdo->prepare('SELECT default_sales_contact_id FROM customer_tenant_relations WHERE tenant_id=? AND customer_id=?');
                $relation->execute([(int)$row['tenant_id'],(int)$row['customer_id']]);$row['default_sales_contact_id']=(int)($relation->fetchColumn()?:0);
            }
            if (!$row || (int)$row['default_sales_contact_id']<1) { return []; }
            $recordTenant=(int)($row['tenant_id']??0);
            $contactId=(int)$row['default_sales_contact_id'];
            if (!OfferContactRoleService::isValid($pdo,$contactId,'sales')) { return []; }
            $users=UserNotificationPreferenceService::usersForContact($pdo,$contactId);
            $label=['customer_offer_created'=>'Neues Angebot','customer_lead_created'=>'Neuer Lead','customer_lead_changed'=>'Lead geändert'][$event];
            $subject=$label.': '.(string)$row['customer_name'].' · '.(string)$row['title'];
            $url=rtrim(\App\Services\ApplicationUrlService::publicBase($_SERVER),'/').'/system/'.($isOffer?'offers':'leads').'/show?id='.$entityId;
            $body=$label.' für Ihren Kunden '.(string)$row['customer_name'].".\n\n".(string)$row['title'].($change!==''?"\n\n".$change:'')."\n\n".$url;
            $sender=null;
            foreach ($users as $user) {
                $email=trim((string)($user['email']??''));
                if (!UserNotificationPreferenceService::active($user) || !filter_var($email,FILTER_VALIDATE_EMAIL)
                    || !UserNotificationPreferenceService::enabled($pdo,(int)$user['id'],$event) || in_array(strtolower($email),$sent,true)) { continue; }
                if(!$isOffer && !LeadNotificationMessageService::visible($pdo,$entityId,(int)$user['id']))continue;
                // GM-5 (28.11.2026, alle Mandanten): Absenderwerte des Mandanten des Datensatzes.
                $sender??=$recordTenant>0?TenantMailTemplateStore::within($pdo,$recordTenant,static fn():array=>MailSenderService::context([])):MailSenderService::context([]);
                if (!$isOffer) {
                    LeadNotificationQueueService::enqueue($pdo, $entityId, (int)$user['id'], $event, $actorId, $change, [
                        'to'=>$email, 'subject'=>$subject, 'body'=>$body,
                        'from_email'=>$sender[0], 'from_name'=>$sender[1], 'reply_to'=>$sender[2],
                    ]);
                    $sent[]=strtolower($email); // Reserved recipient: responsible notice must not duplicate it.
                    continue;
                }
                $deliver=static fn():bool=>MailDeliveryService::text($email,$subject,$body,$sender[0],$sender[1],$sender[2],transportAdapter:$transport);
                if ($recordTenant>0?TenantMailTemplateStore::within($pdo,$recordTenant,$deliver):$deliver()) {
                    $sent[]=strtolower($email);
                    Audit::log('user.notification.sent',$actorId,$isOffer?'offer':'lead',(string)$entityId,['event'=>$event,'recipient_user_id'=>(int)$user['id']]);
                } else { error_log('Customer activity notification delivery failed: '.$event.' #'.$entityId); }
            }
        } catch (Throwable $error) { error_log('Customer activity notification failed: '.$error->getMessage()); }
        return $sent;
    }
}
