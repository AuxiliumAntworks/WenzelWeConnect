<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Database;
use Throwable;

final class OfferApprovalPageService
{
    public function handle(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); require_offers_ready(); $pdo=Database::pdo(); wenzel_offer_approval_schema_ensure($pdo);
        $id=(int)($_GET['id'] ?? 0);
        if ($id <= 0) { http_response_code(400); exit('id fehlt'); }
        $stmt=$pdo->prepare('SELECT o.*, c.name AS customer_name FROM offers o JOIN customers c ON c.id=o.customer_id WHERE o.id=:id');
        $stmt->execute([':id'=>$id]); $offer=$stmt->fetch();
        if (!$offer) { http_response_code(404); page_start('Angebot nicht gefunden'); echo '<div class="uk-alert-warning" uk-alert>Angebot wurde nicht gefunden.</div>'; page_end(); exit; }
        $approvalStatus=wenzel_offer_approval_status($offer);
        $approvalMeta=wenzel_offer_approval_status_meta($approvalStatus);
        $approvalContacts=wenzel_offer_approval_contacts($pdo);
        $responsible=null;
        if ((int)($offer['approval_responsible_contact_id'] ?? 0) > 0 && db_table_exists($pdo, 'wenzel_contacts')) {
            try { $rs=$pdo->prepare('SELECT * FROM wenzel_contacts WHERE id=:id LIMIT 1'); $rs->execute([':id'=>(int)$offer['approval_responsible_contact_id']]); $responsible=$rs->fetch(); } catch(Throwable $e) {}
        }
        $fmtDateTime = static function($value): string { $value=trim((string)$value); if($value===''||$value==='0000-00-00 00:00:00'){return '—';} $ts=strtotime($value); return $ts?date('d.m.Y H:i',$ts):$value; };
        $logs=[];
        try {
            if (db_table_exists($pdo,'offer_approval_log')) {
                $logSql='SELECT l.*, u.name AS user_name, u.username AS username, wc.name AS responsible_name, wc.email AS responsible_email FROM offer_approval_log l LEFT JOIN users u ON u.id=l.user_id LEFT JOIN wenzel_contacts wc ON wc.id=l.responsible_contact_id WHERE l.offer_id=:id ORDER BY l.created_at DESC, l.id DESC';
                $ls=$pdo->prepare($logSql); $ls->execute([':id'=>$id]); $logs=$ls->fetchAll();
            }
        } catch(Throwable $e) { $logs=[]; }
        $mailLogs=[];
        try {
            if (db_table_exists($pdo,'offer_mail_log')) {
                $ms=$pdo->prepare('SELECT * FROM offer_mail_log WHERE offer_id=:id ORDER BY created_at DESC, id DESC LIMIT 20');
                $ms->execute([':id'=>$id]); $mailLogs=$ms->fetchAll();
            }
        } catch(Throwable $e) { $mailLogs=[]; }
    
        echo (new \App\Views\ViewRenderer())->render('offers/approval',get_defined_vars());
        exit;
    }
}

