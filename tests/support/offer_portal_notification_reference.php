<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Services\OfferSettingStore;

// Production reference SHA-256: 04408ae038a3f811a8b9871a54d7f92cbd73615d25aa481f08be506b63bf0129
final class OfferPortalNotificationReference
{
    public static function recipients(PDO $pdo, int $offerId, string $action = ''): array {
        return self::resolveRecipients($pdo, $offerId, $action, false);
    }

    private static function resolveRecipients(PDO $pdo, int $offerId, string $action, bool $applyPreferences): array {
        $recipients = [];
        $addEmail = static function(mixed $value, int $contactId = 0) use (&$recipients): bool {
            $email = trim(is_scalar($value) ? (string)$value : '');
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) { return false; }
            $recipients[] = ['email'=>$email, 'contact_id'=>$contactId];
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
                $author = \App\Services\OfferContactDefaultService::authorContact($offerId);
                $addEmail($author['email'] ?? '', (int)($author['id'] ?? 0));
            } catch (Throwable) {}
        }
    
        try {
            $sales = \App\Services\OfferContactAssignmentService::contactByRole($offerId, 'sales', $pdo);
            $addEmail($sales['email'] ?? '', (int)($sales['id'] ?? 0));
        } catch (Throwable) {}
    
        if ($action === 'accepted') {
            try {
                $dispatcherRows = \App\Services\OfferSpotDispatcherService::recipients($pdo, $offerId);
                foreach ($dispatcherRows as $dispatcher) { $addEmail($dispatcher['email'] ?? ''); }
    
                // Altangebote ohne neue Tagespreis-Zuordnung verwenden weiterhin
                // den angebotsbezogenen Disponenten aus den Ansprechpartnern.
                if (!$dispatcherRows) {
                    foreach (\App\Services\OfferContactAssignmentService::contactsByRole($offerId, 'dispatcher', $pdo) as $dispatcher) {
                        $addEmail($dispatcher['email'] ?? '', (int)($dispatcher['id'] ?? 0));
                    }
                }
            } catch (Throwable $e) { error_log('Offer acceptance dispatcher recipient failed: '.$e->getMessage()); }
        }
        $emails = [];
        foreach ($recipients as $recipient) {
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
        $recipients = self::resolveRecipients($pdo, (int)$offer['id'], $action, true);
        if (!$recipients) { return; }
        $fromEmail = OfferSettingStore::get($pdo, 'offer_mail_from_email', 'angebote@wenzel-logistics.com');
        $fromName = OfferSettingStore::get($pdo, 'offer_mail_from_name', 'Wenzel Logistics');
        $replyTo = filter_var($customerEmail, FILTER_VALIDATE_EMAIL) ? $customerEmail : $fromEmail;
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
        $pdfUrl = '';
        if ($action === 'accepted') {
            $pdfUrl = OfferPortalTokenService::downloadUrl($pdo, (int)$offer['id'], $server);
            if ($pdfUrl !== '') { $body .= "Angebots-PDF (ohne WeConnect-Anmeldung):\n" . $pdfUrl . "\n\n"; }
        }
        $offerUrl = \App\Services\ApplicationUrlService::publicBase($server) . '/system/offers/show?id=' . (int)$offer['id'];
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
        foreach ($recipients as $to) {
            try { \App\Services\MailDeliveryService::text($to, $subject, $body, $fromEmail, $fromName, $replyTo, '', '', $html, null, $transport); } catch (Throwable $e) { error_log('Offer portal notification failed: '.$e->getMessage()); }
        }
    }
}
