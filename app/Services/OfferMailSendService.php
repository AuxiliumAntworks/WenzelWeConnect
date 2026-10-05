<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use Closure;
use Throwable;
use RuntimeException;
use App\Core\Audit;

/** One primary delivery attempt; committed delivery is independent of follow-up failures. */
final class OfferMailSendService
{
    private Closure $attachment;
    private Closure $portalUrl;
    private Closure $sender;
    private Closure $afterSend;
    public function __construct(private ?MailTransport $transport = null, ?Closure $attachment = null, ?Closure $portalUrl = null, ?Closure $sender = null, ?Closure $afterSend = null)
    {
        $this->attachment = $attachment ?? OfferPdfAttachmentService::create(...);
        $this->portalUrl = $portalUrl ?? static fn(int $id, PDO $pdo, array $server): string => OfferPortalTokenService::url($pdo, $id, $server);
        $this->sender = $sender ?? M365SenderService::context(...);
        $this->afterSend = $afterSend ?? (new OfferMailConsequenceService())->apply(...);
    }

    public function send(PDO $pdo, int $id, array $user, array $offer, string $mailMode, string $replyToDefault, string $archiveBcc, array $input, array $server = []): array
    {
        $tenant=TenantMailTemplateStore::forRecord($pdo,$offer);
        if($tenant&&TenantMailConfiguration::active($pdo)&&TenantMailTemplateStore::explicitTenant($pdo)!==$tenant){
            return TenantMailTemplateStore::within($pdo,$tenant,fn()=>$this->send($pdo,$id,$user,$offer,$mailMode,MailSenderService::replyTo($user),SettingsReader::offer($pdo,'offer_mail_archive_bcc',''),$input,$server));
        }

        \App\Tenancy\LegacyOfferAccess::requireLegacy();
        $actorId = (int)($user['id'] ?? 0) ?: null;
        $status = 'failed'; $error = ''; $logErrorMessage = ''; $filename = ''; $pdf = ''; $m365Sender = null; $fromEmail = ''; $message = null;
        $followup = ['archive_error'=>'', 'errors'=>[], 'sales_notice'=>['assigned'=>0,'sent'=>0,'failed'=>0,'already_informed'=>0,'missing_email'=>0]];
        $request = ['to_email'=>trim((string)($input['to_email'] ?? '')), 'subject'=>trim((string)($input['subject'] ?? ''))];
        try {
            $request = OfferMailRequestService::prepare($input, $offer, $user, $mailMode, $replyToDefault, $archiveBcc, $pdo);
            [$fromEmail, $fromName, $senderReplyDefault, $m365Sender] = ($this->sender)($pdo, (int)$actorId, (int)($input['sender_mailbox_id'] ?? 0), $user);
            if ($request['reply_to_email'] === '') { $request['reply_to_email'] = $senderReplyDefault; }
            if ($mailMode === 'pdf' || $mailMode === 'internal') {
                [, $filename, $pdf] = ($this->attachment)($pdo, $actorId, $id);
            } elseif (($this->portalUrl)($id, $pdo, $server) === '') {
                throw new RuntimeException('Kundenportal-Link konnte nicht erzeugt werden. Migration für public_access_token prüfen.');
            }
            // Rendering can take time: recheck an exemption immediately before transport.
            if ($mailMode !== 'internal' && !OfferApprovalService::customerSendAllowed($offer, $pdo, 0)) {
                $fresh = $pdo->prepare('SELECT * FROM offers WHERE id=?');
                $fresh->execute([$id]);
                $current = $fresh->fetch(PDO::FETCH_ASSOC);
                if (!$current || !OfferApprovalService::customerSendAllowed($current, $pdo, $actorId)) {
                    throw new RuntimeException('Freigaberegel oder Angebotsstatus wurde geändert. Bitte neu laden.');
                }
            }
            $message = new MailMessage($request['to_email'], $request['subject'], $request['body'], $fromEmail, $fromName, $request['reply_to_email'], $request['cc_email'], $request['bcc_email'], true,
                $mailMode === 'link' ? [] : [['name'=>$filename, 'mime'=>'application/pdf', 'content'=>$pdf]], $mailMode === 'link' ? 'text' : 'pdf');
            $ok = $message->format === 'pdf'
                ? MailDeliveryService::pdf($message->to, $message->subject, $message->body, $fromEmail, $fromName, $message->replyTo, $filename, $pdf, $message->cc, $message->bcc, true, $m365Sender, $this->transport)
                : MailDeliveryService::text($message->to, $message->subject, $message->body, $fromEmail, $fromName, $message->replyTo, $message->cc, $message->bcc, true, $m365Sender, $this->transport, $server);
            if (!$ok) { throw new RuntimeException('mail() konnte die Nachricht nicht übergeben.'); }
            $status = 'sent';
        } catch (Throwable $exception) { $error = $exception->getMessage(); }

        // Record the accepted message before attempting a copy or other side effects.
        try {
            OfferMailLogService::record($pdo, $id, $actorId, $request + ['attachment_filename'=>$filename, 'status'=>$status, 'error_message'=>$error, 'from_email'=>$fromEmail], $m365Sender);
        } catch (Throwable $logError) {
            $logErrorMessage = $logError->getMessage();
            $followup['errors'][] = $logError->getMessage();
            error_log('Offer mail log failed: '.$logError->getMessage());
        }
        if ($status === 'sent' && $message !== null) {
            try { Audit::log('offer.mail.sent', $actorId, 'offer', (string)$id, ['to'=>$message->to, 'cc'=>$message->cc, 'bcc'=>$message->bcc, 'reply_to'=>$message->replyTo, 'filename'=>$filename, 'from'=>$fromEmail, 'sender_mailbox_id'=>(int)($m365Sender['id'] ?? 0), 'sender_connection_id'=>(int)($m365Sender['connection_id'] ?? 0)]); }
            catch (Throwable $auditError) { $followup['errors'][] = $auditError->getMessage(); }
            if ($mailMode !== 'internal') {
                try {
                    $result = ($this->afterSend)($pdo, $id, $user, $offer, $message, $mailMode, $m365Sender, $this->transport, $server);
                    $result['errors'] = array_merge($followup['errors'], $result['errors'] ?? []);
                    $followup = $result + $followup;
                } catch (Throwable $followupError) {
                    $followup['errors'][] = $followupError->getMessage();
                    $followup['archive_error'] = $followupError->getMessage();
                    error_log('Offer mail follow-up failed: '.$followupError->getMessage());
                }
            }
            try { OfferMailCopyService::send($pdo, $id, $user, $message, $m365Sender, $this->transport, $server); }
            catch (Throwable $copyError) { $followup['errors'][] = $copyError->getMessage(); error_log('Offer mail copy log failed: '.$copyError->getMessage()); }
        }
        return ['status'=>$status, 'error'=>$error, 'filename'=>$filename, 'log_error'=>$logErrorMessage] + $followup;
    }
}
