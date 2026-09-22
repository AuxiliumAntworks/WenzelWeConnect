<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Services\OfferSettingStore;

final class OfferPortalNotificationService
{
    public static function recipients(PDO $pdo, int $offerId, string $action = ''): array {
        $recipients = [];
        $addEmail = static function(mixed $value) use (&$recipients): bool {
            $email = trim(is_scalar($value) ? (string)$value : '');
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) { return false; }
            $recipients[mb_strtolower($email, 'UTF-8')] = $email;
            return true;
        };
    
        // Innendienst ist führend. Ist keiner hinterlegt, wird der tatsächliche
        // Verfasser des Angebots informiert.
        $processorAdded = false;
        try {
            $processor = \App\Services\OfferContactAssignmentService::contactByRole($offerId, 'processor', $pdo);
            $processorAdded = $addEmail($processor['email'] ?? '');
        } catch (Throwable) {}
        if (!$processorAdded) {
            try {
                $author = \App\Services\OfferContactDefaultService::authorContact($offerId);
                $addEmail($author['email'] ?? '');
            } catch (Throwable) {}
        }
    
        try {
            $sales = \App\Services\OfferContactAssignmentService::contactByRole($offerId, 'sales', $pdo);
            $addEmail($sales['email'] ?? '');
        } catch (Throwable) {}
    
        if ($action === 'accepted') {
            try {
                $dispatcherRows = \App\Services\OfferSpotDispatcherService::recipients($pdo, $offerId);
                foreach ($dispatcherRows as $dispatcher) { $addEmail($dispatcher['email'] ?? ''); }
    
                // Altangebote ohne neue Tagespreis-Zuordnung verwenden weiterhin
                // den angebotsbezogenen Disponenten aus den Ansprechpartnern.
                if (!$dispatcherRows) {
                    foreach (\App\Services\OfferContactAssignmentService::contactsByRole($offerId, 'dispatcher', $pdo) as $dispatcher) {
                        $addEmail($dispatcher['email'] ?? '');
                    }
                }
            } catch (Throwable $e) { error_log('Offer acceptance dispatcher recipient failed: '.$e->getMessage()); }
        }
        return array_values($recipients);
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
        $recipients = self::recipients($pdo, (int)$offer['id'], $action);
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
        if ($action === 'accepted') {
            $pdfUrl = OfferPortalTokenService::downloadUrl($pdo, (int)$offer['id'], $server);
            if ($pdfUrl !== '') { $body .= "Angebots-PDF (ohne WeConnect-Anmeldung):\n" . $pdfUrl . "\n\n"; }
        }
        $body .= "Direkt zum Angebot: " . \App\Services\ApplicationUrlService::publicBase($server) . '/system/offers/show?id=' . (int)$offer['id'] . "\n";
        foreach ($recipients as $to) {
            if (!UserNotificationPreferenceService::allowsEmail($pdo,$to,'offer_customer_response')) { continue; }
            try { \App\Services\MailDeliveryService::text($to, $subject, $body, $fromEmail, $fromName, $replyTo, '', '', false, null, $transport); } catch (Throwable $e) { error_log('Offer portal notification failed: '.$e->getMessage()); }
        }
    }
}
