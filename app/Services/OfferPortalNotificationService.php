<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Services\OfferSettingStore;

final class OfferPortalNotificationService
{
    public static function recipients(PDO $pdo, int $offerId, string $action = ''): array {
        return self::resolveRecipients($pdo, $offerId, $action, false);
    }

    /** Raw precedence is shared; scoped callers filter only after choosing the candidates. */
    public static function recipientCandidates(PDO $pdo, int $offerId, string $action, bool $readOnly = false): array {
        $recipients = [];
        $addEmail = static function(mixed $value, int $contactId = 0, int $userId = 0) use (&$recipients): bool {
            $email = trim(is_scalar($value) ? (string)$value : '');
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) { return false; }
            $recipients[] = ['email'=>$email, 'contact_id'=>$contactId, 'user_id'=>$userId];
            return true;
        };
    
        // Innendienst ist führend. Ist keiner hinterlegt, wird der tatsächliche
        // Verfasser des Angebots informiert.
        $processorAdded = false;
        try {
            $processor = \App\Services\OfferContactAssignmentService::contactByRole($offerId, 'processor', $pdo);
            $processorAdded = $addEmail($processor['email'] ?? '', (int)($processor['id'] ?? 0));
        } catch (Throwable) {}
        if (!$processorAdded) {
            try {
                $author = \App\Services\OfferContactDefaultService::authorContact($offerId, $readOnly ? $pdo : null);
                $addEmail($author['email'] ?? '', (int)($author['id'] ?? 0));
            } catch (Throwable) {}
        }
    
        try {
            $sales = \App\Services\OfferContactAssignmentService::contactByRole($offerId, 'sales', $pdo);
            $addEmail($sales['email'] ?? '', (int)($sales['id'] ?? 0));
        } catch (Throwable) {}
    
        if ($action === 'accepted') {
            try {
                $dispatcherRows = \App\Services\OfferSpotDispatcherService::recipients($pdo, $offerId, !$readOnly);
                foreach ($dispatcherRows as $dispatcher) { $addEmail($dispatcher['email'] ?? '', 0, (int)($dispatcher['id'] ?? 0)); }
    
                // Altangebote ohne neue Tagespreis-Zuordnung verwenden weiterhin
                // den angebotsbezogenen Disponenten aus den Ansprechpartnern.
                if (!$dispatcherRows) {
                    foreach (\App\Services\OfferContactAssignmentService::contactsByRole($offerId, 'dispatcher', $pdo) as $dispatcher) {
                        $addEmail($dispatcher['email'] ?? '', (int)($dispatcher['id'] ?? 0));
                    }
                }
            } catch (Throwable $e) { error_log('Offer acceptance dispatcher recipient failed: '.$e->getMessage()); }
        }
        return $recipients;
    }

    private static function resolveRecipients(PDO $pdo, int $offerId, string $action, bool $applyPreferences): array {
        $emails = [];
        foreach (self::recipientCandidates($pdo, $offerId, $action) as $recipient) {
            // Erst den zugeordneten Kontakt prüfen, danach gemeinsame Adressen
            // deduplizieren. Ein Opt-out darf keinen Verfasser-Fallback auslösen.
            $email = $recipient['email'];
            if ($applyPreferences && !UserNotificationPreferenceService::allowsEmail($pdo, $email, 'offer_customer_response', $recipient['contact_id'])) { continue; }
            $emails[mb_strtolower($email, 'UTF-8')] = $email;
        }
        return array_values($emails);
    }

    public static function actionLabel(string $action): string {
        return match($action) {
            'accepted' => 'Angebot angenommen',
            'rejected' => 'Angebot abgelehnt',
            'change_requested' => 'Änderung angefordert',
            default => $action,
        };
    }

    public static function notify(PDO $pdo, array $offer, string $action, string $reason, string $customerName, string $customerEmail, ?MailTransport $transport = null, array $server = []): void {
        // GM-5 (28.11.2026, alle Mandanten): Absender, Archiv-BCC und Mailrahmen des Angebotsmandanten (auch über alte Portal-Tokens).
        $tenant = (int)($offer['tenant_id'] ?? 0);
        if ($tenant < 1 && (int)($offer['id'] ?? 0) > 0 && \App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'tenant_id')) {
            $s = $pdo->prepare('SELECT tenant_id FROM offers WHERE id=?'); $s->execute([(int)$offer['id']]); $tenant = (int)$s->fetchColumn();
        }
        if ($tenant > 0 && TenantMailTemplateStore::explicitTenant($pdo) !== $tenant) {
            TenantMailTemplateStore::within($pdo, $tenant, static fn() => self::notify($pdo, $offer + ['tenant_id'=>$tenant], $action, $reason, $customerName, $customerEmail, $transport, $server));
            return;
        }
        $recipients = self::resolveRecipients($pdo, (int)$offer['id'], $action, true);
        if (!$recipients) { return; }
        $fromEmail = OfferSettingStore::get($pdo, 'offer_mail_from_email', 'angebote@wenzel-logistics.com');
        $fromName = OfferSettingStore::get($pdo, 'offer_mail_from_name', 'Wenzel Logistics');
        $replyTo = filter_var($customerEmail, FILTER_VALIDATE_EMAIL) ? $customerEmail : $fromEmail;
        $pdfUrl = $action === 'accepted' ? OfferPortalTokenService::downloadUrl($pdo, (int)$offer['id'], $server) : '';
        $offerUrl = ApplicationUrlService::publicBase($server) . '/system/offers/show?id=' . (int)$offer['id'];
        [$subject, $body, $html] = self::messageContent($offer, $action, $reason, $customerName, $customerEmail, $offerUrl, $pdfUrl);
        foreach ($recipients as $to) {
            try { \App\Services\MailDeliveryService::text($to, $subject, $body, $fromEmail, $fromName, $replyTo, '', '', $html, null, $transport); } catch (Throwable $e) { error_log('Offer portal notification failed: '.$e->getMessage()); }
        }
    }

    /** Existing wording and markup; URL authority belongs to the caller. */
    public static function messageContent(array $offer, string $action, string $reason, string $customerName, string $customerEmail, string $offerUrl, string $pdfUrl = ''): array {
        $offerTitle = trim((string)($offer['title'] ?? ''));
        $subjectParts = array_values(array_filter([
            trim((string)($offer['offer_number'] ?? '')),
            $offerTitle,
            trim((string)($offer['customer_name'] ?? '')),
        ], static fn(string $value): bool => $value !== ''));
        $subject = self::actionLabel($action) . ': ' . implode(' · ', $subjectParts);
        $body = "Im Kundenportal wurde eine Aktion zu einem Angebot ausgeführt.\n\n";
        $body .= "Angebot: " . (string)$offer['offer_number'] . "\n";
        if ($offerTitle !== '') { $body .= "Angebotstitel: " . $offerTitle . "\n"; }
        $body .= "Kunde: " . (string)$offer['customer_name'] . "\n";
        $body .= "Aktion: " . self::actionLabel($action) . "\n";
        $body .= "Name: " . ($customerName !== '' ? $customerName : '—') . "\n";
        $body .= "E-Mail: " . ($customerEmail !== '' ? $customerEmail : '—') . "\n\n";
        if ($reason !== '') { $body .= "Nachricht / Grund:\n" . $reason . "\n\n"; }
        $bodyWithoutLinks = $body;
        if ($action === 'accepted') {
            if ($pdfUrl !== '') { $body .= "Angebots-PDF (ohne WeConnect-Anmeldung):\n" . $pdfUrl . "\n\n"; }
        }
        $body .= "Direkt zum Angebot: " . $offerUrl . "\n";
        $html = false;
        if ($action === 'accepted' && SettingsReader::offer(\App\Core\Database::optionalPdo(), 'system_mail_template_enabled', '1') === '1') {
            $bodyHtml = SystemMailTemplateService::plainToHtml($bodyWithoutLinks)
                . \App\Views\SystemMailRenderer::offerPortalActions($pdfUrl, $offerUrl, SystemMailTemplateService::primary(), MailStyleService::base('1.65'));
            [$body, $html] = SystemMailTemplateService::prepare(
                $subject,
                MailBadgeService::withBadge($bodyHtml, self::actionLabel($action)),
                true,
                ['lines' => [
                    trim((string)($offer['offer_number'] ?? '')),
                    $offerTitle,
                    trim((string)($offer['customer_name'] ?? '')),
                ]]
            );
        }
        return [$subject, $body, $html];
    }

}
