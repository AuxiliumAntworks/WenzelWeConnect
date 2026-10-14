<?php
declare(strict_types=1);
namespace App\Services {
    final class OfferMailTemplateDataService {
        public static function values(array $offer,array $user): array {return ['{offer.number}'=>(string)($offer['offer_number']??''),'{offer.title}'=>(string)($offer['title']??''),'{customer.name}'=>(string)($offer['customer_name']??''),'{user.name}'=>(string)($user['name']??'')];}
    }
    final class OfferContactAssignmentService {
        public static array $sales=[];
        public static function contactByRole(?int $id,string $role): ?array {return self::$sales;}
    }
}
namespace {
require __DIR__.'/support/offer_communication_bootstrap.php';
use App\Services\{OfferApprovalNotificationService,OfferContactAssignmentService};
function wenzel_offer_admin_url(int $id): string {return 'https://example.test/system/offers/show?id='.$id;}
function wenzel_public_base_url(): string {return 'https://example.test';}
$pdo=communicationFixture();$transport=new RecordingOfferTransport();
$user=['id'=>7,'name'=>'Jörg Müller','email'=>'joerg@example.test'];
communicationSetting($pdo,'offer_mail_signature_enabled','0');communicationSetting($pdo,'offer_mail_from_email','angebote@example.test');communicationSetting($pdo,'offer_mail_from_name','Wenzel');communicationSetting($pdo,'system_mail_template_logo_url','https://example.test/logo.png');
$result=OfferApprovalNotificationService::request($pdo,21,11,"Grüße <script>alert(1)</script>\nÖsterreich",$user,$transport);
mailSame(true,$result['ok'],'Request notification delivered: '.($result['error'] ?? ''));mailSame('joerg@example.test',$transport->messages[0]->to,'Actor may also be approver');
mailCheck(str_contains($transport->messages[0]->body,'&lt;script&gt;')&&!str_contains($transport->messages[0]->body,'<script>'),'Approval comment escaped in HTML');
$pdo->exec('UPDATE offers SET approval_requested_by=7 WHERE id=21');
OfferContactAssignmentService::$sales=['name'=>'Kundenbetreuer','email'=>'JOERG@example.test'];
$result=OfferApprovalNotificationService::granted($pdo,21,'Freigegeben – Grüße',$user,$transport);
mailSame(true,$result['ok'],'Granted notice delivered');mailSame(1,count($result['recipients']),'Requester and sales deduplicated case-insensitively');mailSame(['requester','sales'],$result['recipients'][0]['roles'],'Both recipient roles retained');
OfferContactAssignmentService::$sales=['name'=>'Özlem Groß','email'=>'ozlem@example.test'];
$result=OfferApprovalNotificationService::granted($pdo,21,'Freigegeben',$user,$transport);mailSame('ozlem@example.test',$result['cc'],'Separate sales contact receives CC');
$transport->responses=[false];$result=OfferApprovalNotificationService::request($pdo,21,12,'Prüfen',$user,$transport);
mailSame(false,$result['ok'],'Mail rejection is returned');mailSame('failed',$pdo->query('SELECT status FROM offer_mail_log ORDER BY id DESC LIMIT 1')->fetchColumn(),'Failure logged separately');
$count=count($transport->messages);$result=OfferApprovalNotificationService::request($pdo,21,999,'',$user,$transport);mailSame(false,$result['ok'],'Missing approver fails');mailSame($count,count($transport->messages),'Missing approver reaches no transport');
echo "offer approval notification service test passed\n";
}
