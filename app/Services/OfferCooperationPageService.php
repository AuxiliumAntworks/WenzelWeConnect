<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use RuntimeException;
use Throwable;

final class OfferCooperationPageService
{
    public function handle(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); require_offers_ready(); $pdo=Database::pdo();
        wenzel_cooperation_schema_ensure($pdo);
        $offerId = (int)($_POST['offer_id'] ?? ($_GET['offer_id'] ?? 0));
        $offer = wenzel_cooperation_offer($pdo, $offerId);
        if (!$offer) { http_response_code(404); exit('Angebot nicht gefunden'); }
        if (!wenzel_cooperation_offer_is_accepted($offer)) {
            page_start('Kooperationsvereinbarung nicht möglich', 'Nur angenommene Angebote können umgewandelt werden.');
            echo '<div class="uk-alert-warning" uk-alert>Dieses Angebot ist noch nicht angenommen. Eine Kooperationsvereinbarung kann erst nach Annahme erstellt werden.</div>';
            echo '<p><a class="uk-button uk-button-default" href="/admin/offers/show?id='.(int)$offerId.'">Zurück zum Angebot</a></p>';
            page_end(); exit;
        }
    
        $customerContacts = wenzel_cooperation_customer_contacts($pdo, (int)($offer['customer_id'] ?? 0));
        $wenzelContacts = wenzel_cooperation_wenzel_contacts($pdo);
        $existingAgreements = [];
        try {
            $existingStmt = $pdo->prepare('SELECT id, agreement_number, created_at FROM cooperation_agreements WHERE offer_id=:offer_id ORDER BY created_at DESC, id DESC');
            $existingStmt->execute([':offer_id'=>$offerId]);
            $existingAgreements = $existingStmt->fetchAll() ?: [];
        } catch (Throwable $e) {
            $existingAgreements = [];
        }
        if ($existingAgreements) {
            $existingAgreement = $existingAgreements[0];
            page_start('Kooperationsvereinbarung bereits vorhanden', 'Aus einem Angebot kann nur eine Kooperationsvereinbarung entstehen.');
            echo '<div class="uk-alert-primary" uk-alert><strong>Für dieses Angebot wurde bereits eine Kooperationsvereinbarung erstellt.</strong><br>Bitte die vorhandene Vereinbarung '.e((string)$existingAgreement['agreement_number']).' verwenden.</div>';
            echo '<p class="w-actions"><a class="uk-button w-primary" href="/admin/offers/cooperation-pdf?number='.rawurlencode((string)$existingAgreement['agreement_number']).'&v='.time().'" target="_blank" rel="noopener noreferrer"><span uk-icon="file-pdf"></span> PDF öffnen</a><a class="uk-button uk-button-default" href="/admin/offers/show?id='.(int)$offerId.'"><span uk-icon="arrow-left"></span> Zurück zum Angebot</a></p>';
            page_end(); exit;
        }
        $currentUser = Auth::user() ?: [];
        $defaultCustomerContactId = (int)($offer['customer_contact_id'] ?? 0);
        $defaultWenzelContactId = (int)($currentUser['wenzel_contact_id'] ?? 0);
        if ($defaultWenzelContactId <= 0 && $wenzelContacts) { $defaultWenzelContactId = (int)($wenzelContacts[0]['id'] ?? 0); }
        $introText = (string)($_POST['intro_text'] ?? wenzel_cooperation_default_intro($offer));
        $customerContactId = (int)($_POST['customer_contact_id'] ?? $defaultCustomerContactId);
        $wenzelContactId = (int)($_POST['wenzel_contact_id'] ?? $defaultWenzelContactId);
        $customerManualName = trim((string)($_POST['customer_signatory_manual'] ?? ''));
        $wenzelManualName = trim((string)($_POST['wenzel_signatory_manual'] ?? ''));
        $errors = [];
    
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            csrf_check();
            $customerSelectedName = wenzel_cooperation_selected_name($customerContacts, $customerContactId);
            $wenzelSelectedName = wenzel_cooperation_selected_name($wenzelContacts, $wenzelContactId);
            $customerName = $customerManualName !== '' ? $customerManualName : $customerSelectedName;
            $wenzelName = $wenzelManualName !== '' ? $wenzelManualName : $wenzelSelectedName;
            if (trim($introText) === '') { $errors[] = 'Bitte eine Einleitung für die Kooperationsvereinbarung angeben.'; }
            if (trim($customerName) === '') { $errors[] = 'Bitte einen Namen für die Kundenseite auswählen oder manuell eintragen.'; }
            if (trim($wenzelName) === '') { $errors[] = 'Bitte einen Namen für Wenzel auswählen oder manuell eintragen.'; }
            if (!$errors) {
                $duplicateStmt = $pdo->prepare('SELECT agreement_number FROM cooperation_agreements WHERE offer_id=:offer_id LIMIT 1');
                $duplicateStmt->execute([':offer_id'=>$offerId]);
                $duplicateAgreementNumber = (string)($duplicateStmt->fetchColumn() ?: '');
                if ($duplicateAgreementNumber !== '') {
                    Audit::log('offer.cooperation.duplicate_blocked', current_user_id(), 'offer', (string)$offerId, ['agreement_number'=>$duplicateAgreementNumber]);
                    redirect('/admin/offers/cooperation-pdf?number='.rawurlencode($duplicateAgreementNumber).'&v='.time());
                }
                $agreementNumber = wenzel_reserve_cooperation_number($pdo);
                $stmt = $pdo->prepare('INSERT INTO cooperation_agreements (agreement_number, offer_id, original_offer_number, intro_text, customer_contact_id, customer_signatory_name, wenzel_contact_id, wenzel_signatory_name, created_by, updated_by, created_at, updated_at) VALUES (:agreement_number,:offer_id,:original_offer_number,:intro_text,:customer_contact_id,:customer_signatory_name,:wenzel_contact_id,:wenzel_signatory_name,:created_by,:updated_by,NOW(),NOW())');
                try {
                    $stmt->execute([
                        ':agreement_number'=>$agreementNumber,
                        ':offer_id'=>$offerId,
                        ':original_offer_number'=>(string)($offer['offer_number'] ?? ''),
                        ':intro_text'=>$introText,
                        ':customer_contact_id'=>$customerContactId > 0 ? $customerContactId : null,
                        ':customer_signatory_name'=>$customerName,
                        ':wenzel_contact_id'=>$wenzelContactId > 0 ? $wenzelContactId : null,
                        ':wenzel_signatory_name'=>$wenzelName,
                        ':created_by'=>current_user_id(),
                        ':updated_by'=>current_user_id(),
                    ]);
                } catch (Throwable $e) {
                    $duplicateStmt = $pdo->prepare('SELECT agreement_number FROM cooperation_agreements WHERE offer_id=:offer_id LIMIT 1');
                    $duplicateStmt->execute([':offer_id'=>$offerId]);
                    $duplicateAgreementNumber = (string)($duplicateStmt->fetchColumn() ?: '');
                    if ($duplicateAgreementNumber !== '') {
                        Audit::log('offer.cooperation.duplicate_blocked', current_user_id(), 'offer', (string)$offerId, ['agreement_number'=>$duplicateAgreementNumber]);
                        redirect('/admin/offers/cooperation-pdf?number='.rawurlencode($duplicateAgreementNumber).'&v='.time());
                    }
                    throw $e;
                }
                // Der Audit-PDO-Wrapper kann nach dem INSERT eigene Datensätze schreiben.
                // lastInsertId() ist deshalb hier nicht zuverlässig; die KV-Nummer ist eindeutig.
                $resolveAgreement = $pdo->prepare('SELECT id FROM cooperation_agreements WHERE agreement_number=:agreement_number LIMIT 1');
                $resolveAgreement->execute([':agreement_number'=>$agreementNumber]);
                $agreementId = (int)($resolveAgreement->fetchColumn() ?: 0);
                if ($agreementId <= 0) {
                    throw new RuntimeException('Die Kooperationsvereinbarung wurde gespeichert, konnte aber nicht eindeutig ermittelt werden.');
                }
                Audit::log('offer.cooperation.created', current_user_id(), 'offer', (string)$offerId, ['agreement_id'=>$agreementId,'agreement_number'=>$agreementNumber]);
                redirect('/admin/offers/cooperation-pdf?number='.rawurlencode($agreementNumber).'&v='.time());
            }
        }
    
        echo (new \App\Views\ViewRenderer())->render('offers/cooperation-create',get_defined_vars());
        exit;
    }
}

