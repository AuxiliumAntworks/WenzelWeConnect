<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Services\OfferMailPageService;
use App\Services\OfferMailSendService;
use App\Views\ViewRenderer;
final class OfferMailController extends AbstractController
{
    public function send(string $mode): void
    {
        \require_login(); Auth::requirePermission('offers.mail'); \App\Http\OfferModuleAccess::requireReady();
        $pdo = Database::pdo();
        $user = Auth::user() ?: [];
        $id = (int)($_GET['id'] ?? $_POST['offer_id'] ?? 0);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') { \csrf_check(); }
        $data = (new OfferMailPageService())->data($pdo, $id, $user, $mode, (int)($_POST['sender_mailbox_id'] ?? 0));
        if ($data['error'] !== '') {
            if ($data['error'] === 'missing') { http_response_code(404); exit('Angebot nicht gefunden'); }
            echo (new ViewRenderer())->render('offers/mail-unavailable', $data);
            return;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $result = (new OfferMailSendService())->send($pdo, $id, $user, $data['offer'], $mode, $data['replyToDefault'], $data['archiveBcc'], $_POST, $_SERVER);
            $query = ['id'=>$id, $result['status'] === 'sent' ? 'mail_sent' : 'mail_error'=>1];
            if ($result['status'] === 'sent' && $mode !== 'internal') {
                $query[$result['archive_error'] !== '' ? 'pdf_archive_error' : 'pdf_archived'] = 1;
                $notice = $result['sales_notice'];
                $query += ['sales_notice_sent'=>$notice['sent'], 'sales_notice_failed'=>$notice['failed'], 'sales_notice_already_informed'=>$notice['already_informed']];
                if ($notice['assigned'] === 0 || $notice['missing_email'] > 0) { $query['sales_notice_missing'] = 1; }
            }
            if ($result['log_error'] !== '') { $query['mail_log_error'] = 1; }
            if ($result['errors']) { $query['mail_followup_error'] = 1; }
            \redirect('/system/offers/show?'.http_build_query($query));
        }
        echo (new ViewRenderer())->render('offers/send-mail', $data);
    }
}
