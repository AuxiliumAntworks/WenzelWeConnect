<?php
declare(strict_types=1);
namespace App\Services;
use App\Tenancy\{LeadRecordAccess,LeadTenantMode,TenantMailDelivery};
use PDO;

/** Rebuild delayed messages using the recipient's current view of this lead. */
final class LeadNotificationMessageService
{
    public static function visible(PDO $pdo,int $lead,int $recipient): bool
    {
        if(!LeadTenantMode::enabled())return true;
        try{LeadRecordAccess::forRecord($pdo,$recipient,$lead)?->requireRecord($lead);return true;}catch(\Throwable){return false;}
    }

    public static function build(PDO $pdo,int $leadId,int $recipient,string $event,?int $actor,string $change): array
    {
        $access=LeadRecordAccess::forRecord($pdo,$recipient,$leadId);
        return TenantMailTemplateStore::within($pdo,$access->tenant,static fn()=>self::buildFor($pdo,$access,$leadId,$recipient,$event,$actor,$change));
    }

    private static function buildFor(PDO $pdo,LeadRecordAccess $access,int $leadId,int $recipient,string $event,?int $actor,string $change): array
    {
        $lead=LeadDataService::find($pdo,$leadId,$access);
        $s=$pdo->prepare('SELECT * FROM users WHERE id=?');$s->execute([$recipient]);$user=$s->fetch(PDO::FETCH_ASSOC);
        if(!$user || !UserNotificationPreferenceService::active($user))throw new \RuntimeException('Empfänger ist nicht mehr aktiv.');
        $s->execute([(int)$actor]);$actorRow=$s->fetch(PDO::FETCH_ASSOC)?:[];
        if($event==='lead_responsible_changed') {
            $subjectTemplate=OfferSettingStore::get($pdo,'lead_responsible_update_subject','Neuerung bei Lead: {customer.name} · {lead.subject}',$access->tenant);
            $bodyTemplate=OfferSettingStore::get($pdo,'lead_responsible_update_body',"Hallo {responsible.name},\n\nbei einem Lead, für den Sie verantwortlich sind, gibt es eine Neuerung.\n\nKunde: {customer.name}\nLead: {lead.subject}\nBearbeitet von: {user.name}\nÄnderung: {lead.change}\n\nLead im System: {lead.url}\n\nFreundliche Grüße\nWenzel Kalkulation",$access->tenant);
            $subject=trim(MailEditorService::plainWithMap($subjectTemplate,LeadMailTemplateDataService::values($lead,$actorRow,$change)));
            if($subject==='')$subject='Neuerung bei Lead: '.($lead['subject']??('#'.$leadId));
            $body=MailBadgeService::withBadge(LeadMailTemplateService::html($bodyTemplate,$lead,$actorRow,$change),MailBadgeService::value('lead_responsible_update_eyebrow','',$access->tenant,$pdo));
            $body=MailEditorService::plainFromHtml(MailFooterService::attach($body,'lead_responsible_update',$access->tenant,$pdo));
        } else {
            $label=$event==='customer_lead_created'?'Neuer Lead':'Lead geändert';
            $subject=$label.': '.$lead['customer_name'].' · '.$lead['subject'];
            $url=rtrim(ApplicationUrlService::publicBase($_SERVER),'/').'/system/leads/show?id='.$leadId.'&tenant='.$access->tenant;
            $body=$label.' für Ihren Kunden '.$lead['customer_name'].".\n\n".$lead['subject'].($change!==''?"\n\n".$change:'')."\n\n".$url;
        }
        [$from,$name,$reply]=MailSenderService::context($actorRow);
        return ['to'=>$user['email'],'subject'=>$subject,'body'=>$body,'from_email'=>$from,'from_name'=>$name,'reply_to'=>$reply,'bcc'=>'','tenant_id'=>$access->tenant];
    }

    public static function send(PDO $pdo,array $mail,string $body,?MailTransport $transport): bool
    {
        $tenant=(int)$mail['tenant_id'];
        return TenantMailTemplateStore::within($pdo,$tenant,static function()use($pdo,$tenant,$mail,$body,$transport):bool {
            [$preparedBody,$html]=SystemMailTemplateService::prepare($mail['subject'],$body,false);
            $message=new MailMessage($mail['to'],$mail['subject'],$preparedBody,$mail['from_email'],$mail['from_name'],$mail['reply_to'],'','',$html,[],'text',$tenant);
            if($transport)return $transport->send(TenantMailDelivery::prepare($pdo,$tenant,$message,true)['message']);
            return TenantMailDelivery::send($pdo,$tenant,$message,true);
        });
    }
}
