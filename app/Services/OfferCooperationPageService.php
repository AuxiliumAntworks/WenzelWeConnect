<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
final class OfferCooperationPageService
{
    public static function draft(PDO $pdo, array $offer, array $currentUser, array $input, array $customerContacts, array $wenzelContacts, bool $validate): array
    {
        $defaultCustomerContactId = (int)($offer['customer_contact_id'] ?? 0);
        $defaultWenzelContactId = (int)($currentUser['wenzel_contact_id'] ?? 0);
        if ($defaultWenzelContactId <= 0 && $wenzelContacts) { $defaultWenzelContactId = (int)($wenzelContacts[0]['id'] ?? 0); }
        $introText = (string)($input['intro_text'] ?? \App\Services\CooperationTemplateService::intro($pdo, $offer));
        $customerContactId = (int)($input['customer_contact_id'] ?? $defaultCustomerContactId);
        $wenzelContactId = (int)($input['wenzel_contact_id'] ?? $defaultWenzelContactId);
        $customerManualName = trim((string)($input['customer_signatory_manual'] ?? ''));
        $wenzelManualName = trim((string)($input['wenzel_signatory_manual'] ?? ''));
        $errors = [];
        if ($validate) {
            $customerSelectedName = \App\Services\CooperationAgreementService::selectedName($customerContacts, $customerContactId);
            $wenzelSelectedName = \App\Services\CooperationAgreementService::selectedName($wenzelContacts, $wenzelContactId);
            $customerName = $customerManualName !== '' ? $customerManualName : $customerSelectedName;
            $wenzelName = $wenzelManualName !== '' ? $wenzelManualName : $wenzelSelectedName;
            if (trim($introText) === '') { $errors[] = 'Bitte eine Einleitung für die Kooperationsvereinbarung angeben.'; }
            if (trim($customerName) === '') { $errors[] = 'Bitte einen Namen für die Kundenseite auswählen oder manuell eintragen.'; }
            if (trim($wenzelName) === '') { $errors[] = 'Bitte einen Namen für Wenzel auswählen oder manuell eintragen.'; }
        }
        return get_defined_vars();
    }
}
