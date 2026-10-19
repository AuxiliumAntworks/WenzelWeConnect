<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Http\OfferModuleAccess;
use App\Services\{CooperationMailAccess,CooperationMailService,CooperationMailSender,CooperationMailTemplateService,MailSenderService,TenantMailTemplateStore};
use App\Tenancy\{PermissionFormContext,PermissionConflict};
use DomainException;
use InvalidArgumentException;
use Throwable;

final class CooperationMailController extends AbstractController
{
    public function send(): string
    {
        Auth::requireLogin(); Auth::requirePermission('offers.mail'); OfferModuleAccess::requireReady();
        header('Cache-Control: private, no-store');
        $post=($_SERVER['REQUEST_METHOD']??'GET')==='POST';
        if ($post) \csrf_check();
        $source=$post?$_POST:$_GET;
        $offerId=filter_var($source['offer_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
        $agreementId=filter_var($source['agreement_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
        $pdo=Database::pdo(); $actor=(int)(Auth::user()['id']??0);
        try { $data=(new CooperationMailAccess($pdo))->load($actor,$offerId,$agreementId); }
        catch (DomainException $e) { http_response_code(403); return \e($e->getMessage()); }
        $service=new CooperationMailService($pdo); $sender=new CooperationMailSender($pdo);
        $error=''; $result=''; $blocked=$post;
        $values=[]; $senderOptions=[]; $senderSelected=null;
        $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
        $secret=$_SESSION['tenant_permission_form_key'];
        $binding=['type'=>'cooperation_mail','actor'=>$actor,'subject'=>$offerId,'agreement'=>$agreementId,'tenant'=>$data['tenant'],'workspace'=>$data['workspace'],'expected'=>$data['fingerprint'],'request'=>bin2hex(random_bytes(32))];
        $fields=$post?['context'=>is_string($_POST['context']??null)?$_POST['context']:'','signature'=>is_string($_POST['signature']??null)?$_POST['signature']:'']:PermissionFormContext::sign($binding,$secret);
        try {
            $values=CooperationMailTemplateService::defaults($pdo,$data)+[
                'to_email'=>(string)(($data['offer']['contact_email']??'')?:($data['offer']['customer_email']??'')),
                'cc_email'=>'','bcc_email'=>'',
                'reply_to_email'=>TenantMailTemplateStore::within($pdo,$data['tenant'],fn()=>MailSenderService::replyTo($data['user'])),
            ];
            $senderOptions=$sender->options($data); $senderSelected=$sender->selection($data,$senderOptions);
            $values['sender_mailbox_id']=(string)($senderSelected['id']??0);
            if ($post) {
                foreach (['to_email','cc_email','bcc_email','reply_to_email','subject','body','sender_mailbox_id'] as $key) {
                    if (is_string($_POST[$key]??null)) $values[$key]=$_POST[$key];
                }
                // Do not grant a new signature to stale/tampered posted content.
                $blocked=true;
                if (!is_string($_POST['context']??null)||!is_string($_POST['signature']??null)) throw new DomainException('Formularbezug fehlt. Bitte neu öffnen.');
                $fields=['context'=>$_POST['context'],'signature'=>$_POST['signature']];
                $binding=PermissionFormContext::verify($fields['context'],$fields['signature'],$secret,$actor);
                if (($binding['type']??null)!=='cooperation_mail'||($binding['subject']??null)!==$offerId||($binding['agreement']??null)!==$agreementId) throw new DomainException('Ungültiger Formularbezug.');
                $blocked=false;
                $result=$service->send($actor,$offerId,$agreementId,$binding,$_POST);
                $blocked=true;
            }
        } catch (PermissionConflict|DomainException $e) { $blocked=true; $error=$e->getMessage(); http_response_code(409); }
        catch (InvalidArgumentException $e) { $error=$e->getMessage(); http_response_code(422); }
        catch (Throwable $e) { $error='Der Versand konnte nicht vorbereitet werden. Bitte die Einrichtung prüfen.'; http_response_code(503); error_log('Cooperation mail preparation: '.get_class($e)); }
        // Preserve typed content even when loading the template or sender list fails.
        if ($post) foreach (['to_email','cc_email','bcc_email','reply_to_email','subject','body','sender_mailbox_id'] as $key) {
            if (is_string($_POST[$key]??null)) $values[$key]=$_POST[$key];
        }
        $ready=$service->ready(); $history=$service->history($data);
        $mailContext=$data;
        return $this->render('offers/cooperation-mail',compact('mailContext','offerId','agreementId','values','senderOptions','fields','error','result','blocked','ready','history'));
    }
}
