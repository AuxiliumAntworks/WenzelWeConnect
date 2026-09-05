<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Database;
use App\Views\ViewRenderer;

final class OfferMailPageService
{
    public function handle(string $path): void
    {
        require_login(); Auth::requirePermission('offers.mail'); require_offers_ready(); $pdo=Database::pdo(); wenzel_offer_approval_schema_ensure($pdo); $id=(int)($_GET['id'] ?? $_POST['offer_id'] ?? 0); $user=Auth::user() ?: []; $mailMode = ($path === '/admin/offers/send-internal-mail') ? 'internal' : (($path === '/admin/offers/send-link-mail') ? 'link' : 'pdf');
        if (!db_table_exists($pdo, 'offer_mail_log')) {
            page_start('Mailversand noch nicht installiert', 'KAL-014/KAL-017 benötigt die Mail-Migration.');
            echo '<div class="uk-alert-warning" uk-alert><h3>Migration erforderlich</h3><p>Bitte <code>database/migrations/050_kal014_017_mail_settings_templates.sql</code> ausführen.</p></div>';
            page_end(); exit;
        }
        $stmt=$pdo->prepare('SELECT o.*, c.name AS customer_name, c.customer_logo_path, c.email AS customer_email, cc.email AS contact_email, cc.salutation AS contact_salutation, cc.title AS contact_title, cc.first_name AS contact_first_name, cc.last_name AS contact_last_name, cc.first_name, cc.last_name FROM offers o JOIN customers c ON c.id=o.customer_id LEFT JOIN customer_contacts cc ON cc.id=o.customer_contact_id WHERE o.id=:id'); $stmt->execute([':id'=>$id]); $offer=$stmt->fetch(); if(!$offer){ http_response_code(404); exit('Angebot nicht gefunden'); }
        if ($mailMode !== 'internal' && !wenzel_offer_customer_send_allowed($offer)) {
            page_start('Kundenversand gesperrt', 'Dieses Angebot ist noch nicht freigegeben.');
            echo '<div class="uk-alert-warning" uk-alert><h3>Freigabe erforderlich</h3><p>Das Angebot darf erst nach bestätigter Freigabe an Kunden gesendet werden.</p><p>Für interne Abstimmung kannst du das Angebot weiterhin intern senden.</p></div>';
            echo '<p><a class="uk-button uk-button-default" href="/admin/offers/show?id='.(int)$id.'">Zurück zum Angebot</a> <a class="uk-button w-primary" href="/admin/offers/send-internal-mail?id='.(int)$id.'"><span uk-icon="mail"></span> Intern senden</a></p>';
            page_end(); exit;
        }
        wenzel_m365_mail_schema_ensure($pdo);$senderOptions=wenzel_m365_sender_options($pdo,(int)current_user_id());$senderSelected=wenzel_m365_sender_selection($pdo,(int)current_user_id(),(int)($_POST['sender_mailbox_id']??0),false);
        $toDefault = $mailMode === 'internal' ? trim((string)($user['email'] ?? '')) : trim((string)($offer['contact_email'] ?: $offer['customer_email']));
        $ccDefault = $mailMode === 'internal' ? '' : \App\Services\OfferCustomerContactService::ccEmails($pdo, $id);
        $replyToDefault=wenzel_offer_default_reply_to($user);
        $archiveBcc=trim((string)offer_setting_value('offer_mail_archive_bcc',''));
        $subjectDefault=wenzel_offer_mail_template($mailMode === 'internal' ? offer_setting_value('offer_mail_internal_subject','Interne Prüfung: Angebot {offer.number}') : ($mailMode === 'link' ? offer_setting_value('offer_mail_link_subject','Ihr Angebotslink {offer.number}') : offer_setting_value('offer_mail_default_subject','Ihr Angebot {offer.number}')),$offer,$user);
        $bodyDefaultRaw = $mailMode === 'internal' ? offer_setting_value('offer_mail_internal_body','Hallo,\n\nbitte das Angebot {offer.number} intern prüfen/freigeben.\n\nKunde: {customer.name}\nAngebot: {offer.title}\n\nAngebot im System: {offer.admin_url}\n\nFreundliche Grüße\n{user.name}') : ($mailMode === 'link' ? offer_setting_value('offer_mail_link_body','{{customer_salutation_formal}},\n\nunter folgendem Link können Sie unser Angebot {offer.number} - {offer.title} im Kundenportal abrufen, herunterladen und direkt darauf rückmelden.\n\nAngebot aufrufen unter {offer.portal_url}\n\nFür Rückfragen stehen wir gerne zur Verfügung.\n\nFreundliche Grüße\n{user.name}') : offer_setting_value('offer_mail_default_body','Sehr geehrte Damen und Herren,\n\nanbei erhalten Sie unser Angebot {offer.number} als PDF.\n\nFreundliche Grüße\n{user.name}'));
        $bodyDefault=wenzel_offer_mail_template($bodyDefaultRaw,$offer,$user);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            csrf_check();
            (new \App\Services\OfferMailSendService())->send($pdo, $id, $user, $offer, $mailMode, $replyToDefault, $archiveBcc);
        }
        $logs=(function() use($pdo,$id){$st=$pdo->prepare('SELECT l.*, u.name AS user_name FROM offer_mail_log l LEFT JOIN users u ON u.id=l.sent_by WHERE l.offer_id=:id ORDER BY l.created_at DESC'); $st->execute([':id'=>$id]); return $st->fetchAll();})();
        echo (new \App\Views\ViewRenderer())->render('offers/send-mail', get_defined_vars());
        exit;
    }
}

