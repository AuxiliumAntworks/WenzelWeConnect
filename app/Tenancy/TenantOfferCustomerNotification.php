<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\Database;
use App\Core\Env;
use App\Services\MailMessage;
use App\Services\MailTransport;
use App\Services\OfferPortalNotificationService;
use App\Services\SystemMailTemplateService;
use App\Services\TenantMailConfiguration;
use App\Services\TenantMailTemplateStore;
use App\Services\UserNotificationPreferenceService;
use DomainException;
use PDO;

/** Post-commit notification of a persisted customer decision, never a session-based actor. */
final class TenantOfferCustomerNotification
{
    public function __construct(private readonly PDO $pdo, private readonly ?MailTransport $transport = null) {}

    public function notify(string|TenantOfferLinkGrant $token, array $server, array $receipt): void
    {
        if ($this->pdo->inTransaction()) { throw new \LogicException('Kundenbenachrichtigung erst nach dem Commit.'); }
        $snapshot = $receipt['offer'] ?? [];
        $tenant = (int)($snapshot['tenant_id'] ?? 0);
        $offerId = (int)($snapshot['id'] ?? 0);
        $actionId = (int)($receipt['action_id'] ?? 0);
        $this->requireOffer($tenant, $offerId);
        $s = $this->pdo->prepare('SELECT * FROM offer_customer_actions WHERE id=? AND offer_id=?');
        $s->execute([$actionId, $offerId]);
        $decision = $s->fetch(PDO::FETCH_ASSOC);
        if (!$decision || !in_array($decision['action_type'], ['accepted','rejected','change_requested'], true)
            || ($snapshot['customer_response_status'] ?? '') !== $decision['action_type']) {
            throw new DomainException('Gespeicherte Kundenentscheidung fehlt oder passt nicht zum Angebotsbeleg.');
        }
        // The existing template services use the application connection. Reject a
        // different connection rather than accidentally rendering another tenant's settings.
        if (Database::optionalPdo() !== $this->pdo) { throw new \LogicException('Mailvorlage benötigt denselben Datenbankkontext.'); }
        if (!TenantMailConfiguration::active($this->pdo) || !TenantMailTemplateStore::active($this->pdo)) {
            $s = $this->pdo->prepare("SELECT t.id FROM app_tenants t JOIN tenant_operation_primary p ON p.id=1 AND p.tenant_id=t.id WHERE t.id=? AND t.code='wenzel'");
            $s->execute([$tenant]);
            if (!$s->fetchColumn()) { throw new DomainException('Mandantenbezogene Mailvorlagen sind noch nicht bereit.'); }
        }
        if (!$this->transport && Env::get('APP_ENV') === 'local') { throw new DomainException('Externer Versand ist lokal gesperrt.'); }
        $s = $this->pdo->prepare('SELECT name FROM customers WHERE id=?');
        $s->execute([(int)($snapshot['customer_id'] ?? 0)]);
        $snapshot['customer_name'] = (string)$s->fetchColumn();
        $action = (string)$decision['action_type'];
        $candidates = OfferPortalNotificationService::recipientCandidates($this->pdo, $offerId, $action, true);
        $recipients = [];
        foreach ($candidates as $candidate) {
            // Eligibility never triggers a different processor/author/dispatcher fallback.
            if ($this->eligible($tenant, $offerId, $candidate, $snapshot)) {
                $key = mb_strtolower($candidate['email'], 'UTF-8');
                $recipients[$key] = $candidate;
            }
        }
        foreach ($recipients as $candidate) {
            try {
                $this->requireOffer($tenant, $offerId);
                if (!in_array($candidate, OfferPortalNotificationService::recipientCandidates($this->pdo, $offerId, $action, true), true)
                    || !$this->eligible($tenant, $offerId, $candidate, $snapshot)) { continue; }
                $offerUrl = TenantOfferUrl::internal($this->pdo, $offerId);
                if ($offerUrl === '') { throw new DomainException('Angebotsdomain ist nicht verfügbar.'); }
                $pdfUrl = '';
                // A customer link grant (decision V4) is bound to the customer's browser session; the internal
                // recipients use the offer URL instead of a public PDF link.
                if ($action === 'accepted' && is_string($token)) {
                    $public = TenantPublicOfferAccess::find($this->pdo, $token, (string)($server['HTTP_HOST'] ?? ''));
                    if ($public && (int)$public['tenant_id'] === $tenant && (int)$public['id'] === $offerId) {
                        $base = substr($offerUrl, 0, (int)strpos($offerUrl, '/system/'));
                        $pdfUrl = $base.'/angebot/download?'.http_build_query(['token'=>$token]);
                    }
                }
                // A revoked public link is never re-created just to send an internal notification.
                [$subject, $body, $html] = TenantMailTemplateStore::within($this->pdo, $tenant, static function() use ($snapshot, $action, $decision, $offerUrl, $pdfUrl): array {
                    [$subject, $body, $html] = OfferPortalNotificationService::messageContent($snapshot, $action,
                        (string)($decision['reason'] ?? ''), (string)($decision['customer_name'] ?? ''),
                        (string)($decision['customer_email'] ?? ''), $offerUrl, $pdfUrl);
                    [$body, $html] = SystemMailTemplateService::prepare($subject, $body, $html);
                    return [$subject, $body, $html];
                });
                $prepared = TenantMailDelivery::prepare($this->pdo, $tenant, new MailMessage($candidate['email'], $subject, $body, '', '', '', html:$html, tenantId:$tenant));
                $mail = $prepared['message'];
                $replyTo = filter_var($decision['customer_email'] ?? '', FILTER_VALIDATE_EMAIL) ? $decision['customer_email'] : $mail->fromEmail;
                // Preserve the notification envelope: no customer CC/BCC and no archive BCC.
                $mail = new MailMessage($mail->to, $mail->subject, $mail->body, $mail->fromEmail, $mail->fromName, $replyTo, '', '', $mail->html, [], 'text', $tenant);
                $this->requireOffer($tenant, $offerId);
                if (!in_array($candidate, OfferPortalNotificationService::recipientCandidates($this->pdo, $offerId, $action, true), true)
                    || !$this->eligible($tenant, $offerId, $candidate, $snapshot)) { continue; }
                if (!($this->transport ?? TenantMailDelivery::transport($prepared))->send($mail)) {
                    throw new \RuntimeException('Mailtransport hat den Versand nicht bestätigt.');
                }
            } catch (\Throwable $error) {
                // No tokens, credentials or customer messages in diagnostic logs.
                error_log('Tenant offer customer notification failed: '.$tenant.'/'.$offerId.'/'.$actionId.' '.get_class($error));
            }
        }
    }

    private function requireOffer(int $tenant, int $offer): void
    {
        $s = $this->pdo->prepare('SELECT o.id FROM offers o JOIN app_tenants t ON t.id=o.tenant_id AND t.access_enabled=1 JOIN tenant_workspace_releases r ON r.tenant_id=t.id AND r.is_ready=1 WHERE o.id=? AND o.tenant_id=? AND o.hidden_at IS NULL');
        $s->execute([$offer, $tenant]);
        if (!$s->fetchColumn()) { throw new DomainException('Angebot ist für den Mandanten nicht mehr verfügbar.'); }
    }

    private function eligible(int $tenant, int $offer, array $candidate, array $snapshot): bool
    {
        $contact = (int)$candidate['contact_id'];
        $user = (int)$candidate['user_id'];
        if ($contact > 0) {
            try { (new TenantOfferAccess($this->pdo))->contact($tenant, $contact); }
            catch (DomainException) { return false; }
            $s = $this->pdo->prepare('SELECT email FROM wenzel_contacts WHERE id=?');
            $s->execute([$contact]);
            if (trim((string)$s->fetchColumn()) !== $candidate['email']) { return false; }
        } else {
            // Contact-less author fallback uses only the recorded creator, never the owner.
            $user = $user > 0 ? $user : (int)($snapshot['created_by'] ?? 0);
            $s = $this->pdo->prepare("SELECT email FROM users WHERE id=? AND status='active'");
            $s->execute([$user]);
            if (trim((string)$s->fetchColumn()) !== $candidate['email']
                || !(new OfferObjectPermission($this->pdo))->permits($user, $tenant, $offer, 'action.offers.view')) { return false; }
        }
        return UserNotificationPreferenceService::allowsEmail($this->pdo, $candidate['email'], 'offer_customer_response', $contact);
    }
}
