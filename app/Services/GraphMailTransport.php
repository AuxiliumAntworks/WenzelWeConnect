<?php
declare(strict_types=1);

namespace App\Services;

use Throwable;
use RuntimeException;
use App\Core\Database;

final class GraphMailTransport implements MailTransport
{
    public function __construct(private readonly ?array $sender = null, private readonly ?MailLogService $logger = null) {}

    public function send(MailMessage $mail): bool
    {
        if ($mail->format !== 'attachments' && $this->sender === null && trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_m365_connected_email', '')) === '') {
            throw new RuntimeException('Microsoft Graph ist nicht verbunden. Bitte Systemmail-Adresse verbinden.');
        }
        $message = [
            'subject'=>$mail->subject, 'body'=>['contentType'=>$mail->html ? 'HTML' : 'Text', 'content'=>$mail->body],
            'toRecipients'=>MailAddressService::graphRecipients($mail->to),
            'ccRecipients'=>MailAddressService::graphRecipients($mail->cc),
            'bccRecipients'=>MailAddressService::graphRecipients($mail->bcc),
        ];
        if ($mail->format !== 'text') {
            $message['attachments'] = [];
            foreach ($mail->attachments as $attachment) {
                $file = ['@odata.type'=>'#microsoft.graph.fileAttachment', 'name'=>(string)$attachment['name'],
                    'contentType'=>(string)(($attachment['mime'] ?? '') ?: 'application/octet-stream'),
                    'contentBytes'=>base64_encode((string)$attachment['content'])];
                if (!empty($attachment['inline']) && !empty($attachment['content_id'])) {
                    $file['isInline'] = true;
                    $file['contentId'] = (string)$attachment['content_id'];
                }
                $message['attachments'][] = $file;
            }
        }
        self::applySender($message, $mail->fromEmail, $mail->fromName, $mail->replyTo, $this->sender['mailbox_address'] ?? null);
        if ($this->sender !== null) { return self::sendAs($message, $this->sender, $this->logger, $mail->tenantId); }
        $connected = (string)SettingsReader::offer(Database::optionalPdo(), 'offer_mail_m365_connected_email', '');
        return ($this->logger ?? new MailLogService())->sendGraph($message, $connected, static function (?array $prepared = null) use ($message): bool {
            $message = $prepared ?? $message;
            GraphClient::request('POST', 'https://graph.microsoft.com/v1.0/me/sendMail', M365SystemConnectionService::accessToken(Database::pdo()),
                ['message'=>$message, 'saveToSentItems'=>true]);
            return true;
        }, $mail->tenantId);
    }

    public static function applySender(array &$message, string $fromEmail, string $fromName, string $replyTo, ?string $connectedAddress = null): void {
        if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $message['replyTo'] = \App\Services\MailAddressService::graphRecipients($replyTo);
        }
        $connected = $connectedAddress === null ? trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_m365_connected_email', '')) : trim($connectedAddress);
        $fromEmail = \App\Services\MailAddressService::validOrEmpty($fromEmail);
        if ($fromEmail !== '' && ($connected === '' || strcasecmp($connected, $fromEmail) !== 0)) {
            $message['from'] = ['emailAddress' => ['address' => $fromEmail]];
            if (trim($fromName) !== '') { $message['from']['emailAddress']['name'] = trim($fromName); }
        }
    }

    public static function sendAs(array $message,array $sender, ?MailLogService $logger = null, ?int $tenantId = null): bool {
        $access=(string)($sender['access_token']??'');if($access==='')throw new RuntimeException('Microsoft-Zugriffstoken für den Absender fehlt.');
        $address=\App\Services\MailAddressService::validOrEmpty((string)($sender['mailbox_address']??''));if($address==='')throw new RuntimeException('Die Absenderadresse ist ungültig.');
        $scopes=(string)($sender['granted_scopes']??'');
        if(!\App\Services\M365ScopeService::has($scopes,'Mail.Send'))throw new RuntimeException('Für dieses persönliche Microsoft-Konto wurde die optionale Berechtigung Mail.Send noch nicht freigegeben.');
        if((string)($sender['mailbox_type']??'personal')==='shared'&&!\App\Services\M365ScopeService::has($scopes,'Mail.Send.Shared'))throw new RuntimeException('Für diese Shared Mailbox wurde Mail.Send.Shared noch nicht freigegeben.');
        if((string)($sender['mailbox_type']??'personal')==='shared'){$message['from']=['emailAddress'=>['address'=>$address,'name'=>(string)($sender['display_name']??$address)]];}
        try{
            ($logger ?? new MailLogService())->sendGraph($message, $address, static function (?array $prepared = null) use ($message, $access): bool {
                $message = $prepared ?? $message;
                GraphClient::request('POST','https://graph.microsoft.com/v1.0/me/sendMail',$access,['message'=>$message,'saveToSentItems'=>true]);
                return true;
            }, $tenantId);
            try{Database::pdo()->prepare('UPDATE user_m365_mailboxes SET last_send_at=NOW(),last_send_error=NULL,updated_at=NOW() WHERE id=:id')->execute([':id'=>(int)$sender['id']]);}catch(Throwable $ignored){}
            return true;
        }catch(Throwable $e){try{Database::pdo()->prepare('UPDATE user_m365_mailboxes SET last_send_error=:error,updated_at=NOW() WHERE id=:id')->execute([':error'=>mb_substr($e->getMessage(),0,2000),':id'=>(int)$sender['id']]);}catch(Throwable $ignored){}throw new RuntimeException('Versand über '.(string)$sender['mailbox_address'].' fehlgeschlagen: '.$e->getMessage(),0,$e);}
    }

}
