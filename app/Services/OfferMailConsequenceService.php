<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use Closure;
use Throwable;

final class OfferMailConsequenceService
{
    private Closure $markDelivered;
    private Closure $leadMail;
    private Closure $attachment;
    private Closure $archive;
    public function __construct(?Closure $markDelivered = null, ?Closure $leadMail = null, ?Closure $attachment = null, ?Closure $archive = null)
    {
        $this->markDelivered = $markDelivered ?? OfferDeliveryStatusService::markDelivered(...);
        $this->leadMail = $leadMail ?? static fn(PDO $pdo, array $offer, array $user, string $to, string $subject, string $mode, array $server) => \App\Services\LeadOfferMailEventService::create($pdo, $offer, $user, $to, $subject, $mode, $server);
        $this->attachment = $attachment ?? OfferPdfAttachmentService::create(...);
        $this->archive = $archive ?? OfferPdfArchiveService::snapshot(...);
    }
    public function apply(PDO $pdo, int $id, array $user, array $offer, MailMessage $message, string $mode, ?array $sender, ?MailTransport $transport = null, array $server = []): array
    {
        $actorId = (int)($user['id'] ?? 0) ?: null;
        $errors = []; $archiveError = '';
        try { ($this->markDelivered)($pdo, $id, $actorId); }
        catch (Throwable $error) { $errors[] = $error->getMessage(); error_log('Offer delivery status failed: '.$error->getMessage()); }
        try { ($this->leadMail)($pdo, $offer, $user, $message->to, $message->subject, $mode, $server); }
        catch (Throwable $error) { $errors[] = $error->getMessage(); error_log('Offer lead mail follow-up failed: '.$error->getMessage()); }
        try {
            $pdf = (string)($message->attachments[0]['content'] ?? '');
            $filename = (string)($message->attachments[0]['name'] ?? '');
            if (!str_starts_with($pdf, '%PDF')) { [, $filename, $pdf] = ($this->attachment)($pdo, $actorId, $id); }
            ($this->archive)($pdo, $id, 'sent', $actorId, $pdf, $filename);
        } catch (Throwable $error) { $archiveError = $error->getMessage(); error_log('Offer sent PDF archive failed: '.$archiveError); }
        $sales = (new OfferSalesNotificationService())->notify($pdo, $id, $offer, $user, $message->to, $message->cc, $message->bcc, $message->subject, $message->fromEmail, $message->fromName, $message->replyTo, $sender, $transport);
        return ['archive_error'=>$archiveError, 'errors'=>$errors, 'sales_notice'=>$sales];
    }
}
