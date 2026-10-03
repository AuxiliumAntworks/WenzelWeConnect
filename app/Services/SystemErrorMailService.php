<?php
declare(strict_types=1);
namespace App\Services;

use PDO;

/** Uses configured mail transport without the front controller's global helpers or templates. */
final class SystemErrorMailService
{
    public static function send(?PDO $pdo, array $recipients, string $subject, string $body, string $from, ?MailTransport $adapter = null, ?callable $graphRequest = null): bool
    {
        $get=static fn(string $key,string $default=''):string=>$pdo ? OfferSettingStore::get($pdo,$key,$default) : $default;
        $mode=$get('offer_mail_transport','php_mail');
        $mail=new MailMessage(implode(', ',$recipients),$subject,$body,$from,'WeConnect System',$from);
        if ($adapter) return $adapter->send($mail);
        if ($pdo && in_array($mode,['microsoft_graph_system','microsoft_graph_delegated'],true)) {
            $message=['subject'=>$subject,'body'=>['contentType'=>'Text','content'=>$body],
                'toRecipients'=>MailAddressService::graphRecipients($mail->to),
                'replyTo'=>MailAddressService::graphRecipients($from)];
            if (strcasecmp($get('offer_mail_m365_connected_email'),$from)!==0) $message['from']=['emailAddress'=>['address'=>$from,'name'=>'WeConnect System']];
            return (new MailLogService())->sendGraph($message, $get('offer_mail_m365_connected_email'), static function (?array $prepared = null) use ($graphRequest, $pdo, $message): bool {
                $message = $prepared ?? $message;
                ($graphRequest ?? [GraphClient::class,'request'])('POST','https://graph.microsoft.com/v1.0/me/sendMail',M365SystemConnectionService::accessToken($pdo),['message'=>$message,'saveToSentItems'=>true]);
                return true;
            });
        }
        $transport=$mode==='smtp' ? new SmtpMailTransport(null,[
            'host'=>trim($get('offer_mail_smtp_host')),'port'=>(int)$get('offer_mail_smtp_port','587'),
            'encryption'=>$get('offer_mail_smtp_encryption','tls'),'username'=>$get('offer_mail_smtp_username'),
            'password'=>$get('offer_mail_smtp_password'),'timeout'=>max(5,(int)$get('offer_mail_smtp_timeout','20')),
            'helo'=>$get('offer_mail_smtp_helo','localhost') ?: 'localhost',
        ]) : new PhpMailTransport();
        return $transport->send($mail);
    }
}
