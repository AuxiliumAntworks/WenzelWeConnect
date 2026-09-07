<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\Database;
use Throwable;

final class OfferPublicPortalService
{
    public function handle(): void
    {
        $pdo = Database::pdo();
        $token = (string)($_GET['token'] ?? $_POST['token'] ?? '');
        $offer = wenzel_offer_by_public_token($token);
        if (!$offer) {
            wenzel_offer_portal_public_head('Angebot nicht gefunden');
            echo '<div class="uk-alert-danger" uk-alert><h3>Link nicht gültig</h3><p>Dieses Angebot wurde nicht gefunden oder der Direktlink ist nicht mehr aktiv.</p></div>';
            wenzel_offer_portal_public_foot();
            exit;
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if ((string)($offer['customer_response_status'] ?? '') === 'accepted' || (string)($offer['status'] ?? '') === 'accepted') {
                redirect('/angebot?token='.rawurlencode($token).'&done=accepted');
            }
            $action = (string)($_POST['customer_action'] ?? '');
            if (!in_array($action, ['accepted','rejected','change_requested'], true)) { $action = ''; }
            $customerName = trim((string)($_POST['customer_name'] ?? ''));
            $customerEmail = trim((string)($_POST['customer_email'] ?? ''));
            $reason = trim((string)($_POST['reason'] ?? ''));
            if ($action === '') { redirect('/angebot?token='.rawurlencode($token).'&error=action'); }
            if (in_array($action, ['rejected','change_requested'], true) && $reason === '') { redirect('/angebot?token='.rawurlencode($token).'&error=reason'); }
            try {
                $newStatus = match($action) { 'accepted'=>'accepted', 'rejected'=>'rejected', default=>'review' };
                $pdo->prepare('INSERT INTO offer_customer_actions (offer_id, action_type, reason, customer_name, customer_email, ip_address, user_agent, created_at) VALUES (:offer_id,:action_type,:reason,:customer_name,:customer_email,:ip,:ua,NOW())')->execute([
                    ':offer_id'=>(int)$offer['id'], ':action_type'=>$action, ':reason'=>$reason, ':customer_name'=>$customerName, ':customer_email'=>$customerEmail,
                    ':ip'=>(string)($_SERVER['REMOTE_ADDR'] ?? ''), ':ua'=>substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''),0,500)
                ]);
                $updates = 'status=:status, customer_response_status=:response_status, customer_response_reason=:reason, customer_response_at=NOW(), updated_at=NOW()';
                if ($action === 'accepted' && db_column_exists('offers', 'accepted_at')) { $updates .= ', accepted_at=NOW()'; }
                if ($action === 'rejected' && db_column_exists('offers', 'rejected_at')) { $updates .= ', rejected_at=NOW()'; }
                $pdo->prepare('UPDATE offers SET '.$updates.' WHERE id=:id')->execute([':status'=>$newStatus, ':response_status'=>$action, ':reason'=>$reason, ':id'=>(int)$offer['id']]);
                if ($action === 'accepted') {
                    try {
                        \App\Services\OfferPdfArchiveService::snapshot($pdo, (int)$offer['id'], 'accepted', \current_user_id());
                    } catch (Throwable $archiveError) {
                        error_log('Customer accepted offer PDF archive failed for offer '.(int)$offer['id'].': '.$archiveError->getMessage());
                        try {
                            Audit::log('offer.pdf.archive.failed', null, 'offer', (string)$offer['id'], [
                                'event'=>'accepted',
                                'error'=>$archiveError->getMessage(),
                            ]);
                        } catch (Throwable) {}
                    }
                }
                wenzel_offer_portal_notify($offer, $action, $reason, $customerName, $customerEmail);
                redirect('/angebot?token='.rawurlencode($token).'&done='.rawurlencode($action));
            } catch (Throwable $e) {
                error_log('Offer portal action failed: '.$e->getMessage());
                redirect('/angebot?token='.rawurlencode($token).'&error=save');
            }
        }
    
        $processorContact = \App\Services\OfferContactAssignmentService::visibleContactByRole((int)$offer['id'], 'processor');
        $salesContact = \App\Services\OfferContactAssignmentService::visibleContactByRole((int)$offer['id'], 'sales');
        $fmtDate = static function($value): string { $ts = strtotime((string)$value); return $ts ? date('d.m.Y', $ts) : '—'; };
        $fmtDateTime = static function($value): string { $ts = strtotime((string)$value); return $ts ? date('d.m.Y, H:i') . ' Uhr' : '—'; };
        $customerContactName = wenzel_offer_customer_contact_name($offer);
        $defaultCustomerEmail = trim((string)($offer['contact_email'] ?: $offer['customer_email']));
        $done = (string)($_GET['done'] ?? '');
        $error = (string)($_GET['error'] ?? '');
    
        $portalStatusRaw = (string)($offer['customer_response_status'] ?: ($offer['status'] ?? ''));
        $portalStatusLabel = wenzel_offer_portal_status_label($portalStatusRaw);
        $portalStatusClass = wenzel_offer_portal_status_class($portalStatusRaw);
        $offerAccepted = ($portalStatusRaw === 'accepted' || (string)($offer['status'] ?? '') === 'accepted');
        $acceptedAt = $offer['accepted_at'] ?? null;
        if (!$acceptedAt && $offerAccepted) { $acceptedAt = $offer['customer_response_at'] ?? null; }
    
        echo (new \App\Views\ViewRenderer())->render('offers/public-portal',get_defined_vars());
        exit;
    }
}

