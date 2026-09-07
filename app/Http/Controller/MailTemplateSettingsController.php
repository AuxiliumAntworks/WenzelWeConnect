<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use PDO;
use App\Services\PublicRequestSettingsService;
use InvalidArgumentException;

final class MailTemplateSettingsController extends AbstractController
{
    public function index(): string
    {
        \require_login(); Auth::requirePermission('settings.mail'); \require_offers_ready();
        $pdo = Database::pdo();
        $fields = $this->fields();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            if (!\db_table_exists($pdo, 'offer_settings')) { http_response_code(503); return $this->render('settings/mail-templates-missing'); }
            try {
                PublicRequestSettingsService::validateRecipient($_POST['public_request_internal_to'] ?? '');
            } catch (InvalidArgumentException $error) {
                http_response_code(422);
                foreach ($fields as &$group) foreach ($group['fields'] as $key=>&$meta) {
                    $meta['value'] = is_scalar($_POST[$key] ?? null) ? (string)$_POST[$key] : $meta['default'];
                }
                unset($group, $meta);
                return $this->render('settings/mail-templates', ['groups'=>$fields, 'error'=>$error->getMessage()]);
            }
            $save = $pdo->prepare('INSERT INTO offer_settings (setting_key,setting_value,setting_type,label,description,is_active,created_at,updated_at) VALUES (:key,:value,:type,:label,:description,1,NOW(),NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),setting_type=VALUES(setting_type),label=VALUES(label),description=VALUES(description),is_active=1,updated_at=NOW()');
            foreach ($fields as $group) foreach ($group['fields'] as $key=>$meta) {
                $value = (string)($_POST[$key] ?? $meta['default']);
                if (($meta['kind'] ?? 'text') === 'textarea') { $value = \wenzel_mail_template_textarea_value($value); }
                if ($key === 'user_invitation_mail_body') { $value = \wenzel_user_invitation_template_sanitize($value); }
                if ($key === 'user_invitation_expires_days') { $value = (string)max(1,min(30,(int)$value)); }
                if ($key === 'public_request_customer_mail_logo_height') { $value = (string)max(28,min(140,(int)$value)); }
                if ($key === 'public_request_customer_mail_primary' && !preg_match('/^#[0-9a-fA-F]{6}$/',$value)) { $value='#82BC21'; }
                $save->execute(['key'=>$key,'value'=>trim($value),'type'=>$meta['type'] ?? (($meta['kind'] ?? '') === 'textarea' ? 'textarea' : 'text'),'label'=>$meta['label'],'description'=>$meta['description'] ?? 'Zentrale Mailvorlage.']);
            }
            Audit::log('offer.mail_templates.updated', \current_user_id(), 'offer_settings', 'mail_templates');
            $this->redirect('/admin/settings/mail-templates?saved=1');
        }
        foreach ($fields as &$group) foreach ($group['fields'] as $key=>&$meta) { $meta['value'] = \offer_setting_value($key, $meta['default']); }
        unset($group, $meta);
        return $this->render('settings/mail-templates', ['groups'=>$fields]);
    }

    private function fields(): array
    {
        $intro=\wenzel_customer_contact_intro_defaults(); $tender=\App\Services\TenderMailService::finalDocumentsMailDefaults();
        $text=fn(string $label,string $default='',string $description=''):array=>compact('label','default','description')+['kind'=>'text'];
        $area=fn(string $label,string $default='',string $description=''):array=>compact('label','default','description')+['kind'=>'textarea'];
        return [
            ['title'=>'Angebote','fields'=>[
                'offer_mail_default_subject'=>$text('PDF-Mail · Betreff','Ihr Angebot {offer.number}'), 'offer_mail_default_body'=>$area('PDF-Mail · Nachricht',"Sehr geehrte Damen und Herren,\n\nanbei erhalten Sie unser Angebot {offer.number} als PDF.\n\nFreundliche Grüße\n{user.name}"),
                'offer_mail_link_subject'=>$text('Link-Mail · Betreff','Ihr Angebot {offer.number}'), 'offer_mail_link_body'=>$area('Link-Mail · Nachricht',"{{customer_salutation_formal}},\n\nIhr Angebot {offer.number} finden Sie unter {offer.portal_url}.\n\nFreundliche Grüße\n{user.name}"),
                'offer_mail_internal_subject'=>$text('Interne Angebotsmail · Betreff','Angebot {offer.number} intern prüfen'), 'offer_mail_internal_body'=>$area('Interne Angebotsmail · Nachricht',"Hallo,\n\nbitte das Angebot {offer.number} intern prüfen.\n\n{offer.admin_url}"),
                'offer_sales_sent_notice_subject'=>$text('Außendienst nach Versand · Betreff','Angebot versendet: {offer.number} · {offer.title} · {customer.name}'), 'offer_sales_sent_notice_body'=>$area('Außendienst nach Versand · Nachricht',"Hallo {sales.name},\n\ndas Angebot {offer.number} – {offer.title} wurde soeben an den Kunden versendet.\n\nAngebotstitel: {offer.title}\nKunde: {customer.name}\nEmpfänger: {mail.to}\nVersendet von: {user.name}\n\nAngebot öffnen:\n{offer.admin_url}\n\nFreundliche Grüße\nWenzel WeConnect"),
            ]],
            ['title'=>'Benutzer & Leads','fields'=>[
                'user_invitation_mail_subject'=>$text('Benutzer-Einladung · Betreff','Ihr Zugang zu Wenzel WeConnect'), 'user_invitation_mail_body'=>$area('Benutzer-Einladung · Nachricht',"Hallo {user.name}\n\nBitte legen Sie Ihr Passwort fest:\n{invite.link}"), 'user_invitation_expires_days'=>$text('Einladungslink gültig (Tage)','3')+['type'=>'number'],
                'lead_mail_internal_subject'=>$text('Lead intern · Betreff','Lead {lead.subject}'), 'lead_mail_internal_body'=>$area('Lead intern · Nachricht',"Hallo,\n\nbitte den Lead {lead.subject} bearbeiten.\n{lead.url}"),
                'lead_mail_external_subject'=>$text('Kundenmail aus Lead · Betreff','Nachricht zu {lead.subject}'), 'lead_mail_external_body'=>$area('Kundenmail aus Lead · Standardtext',"Guten Tag,\n\nanbei erhalten Sie meine Nachricht zu {lead.subject}."),
                'lead_responsible_update_subject'=>$text('Lead-Verantwortliche · Betreff','Neuerung bei Lead {lead.subject}'), 'lead_responsible_update_body'=>$area('Lead-Verantwortliche · Nachricht',"Hallo {responsible.name},\n\nÄnderung: {lead.change}\n{lead.url}"),
                'lead_introduction_subject'=>$text('Vorstellungsmail · Betreff',$intro['subject'] ?? ''), 'lead_introduction_body'=>$area('Vorstellungsmail · Nachricht',$intro['body'] ?? ''),
            ]],
            ['title'=>'Preisanfragen & Ausschreibungen','fields'=>[
                'spot_price_request_mail_subject'=>$text('Tagespreis-Preisanfrage · Betreff','Tagespreis-Preisanfrage {price_request.type} · {offer.number} {price_request.number}'), 'spot_price_request_mail_body'=>$area('Tagespreis-Preisanfrage · Nachricht',"Hallo,\n\n{price_request.summary}\n\nPreisantwort: {price_request.url}\nAblehnen: {price_request.reject_url}"),
                'tender_final_documents_mail_subject'=>$text('Ergebnisdokumente · Betreff',$tender['subject'] ?? ''), 'tender_final_documents_mail_body'=>$area('Ergebnisdokumente · Nachricht',$tender['body'] ?? ''),
            ]],
            ['title'=>'Externes Formular','id'=>'external-form-settings','fields'=>[
                'public_request_internal_to'=>$text('Empfänger-Adresse des Formulars','','An diese E-Mail-Adresse werden neue Anfragen und Aufträge gesendet. Leer: Die fixe Reply-To-Adresse bzw. technische Absenderadresse wird verwendet.')+['type'=>'email'], 'public_request_internal_subject'=>$text('Interner Betreff','Neue {request.kind}: {customer.name}'), 'public_request_customer_subject'=>$text('Kundenbestätigung · Betreff','Ihre {request.kind} bei Wenzel Logistics – {request.token}'), 'public_request_customer_body'=>$area('Kundenbestätigung · Nachricht','Vielen Dank für Ihre {request.kind}. Wir haben Ihre Daten erhalten.'),
                'public_request_customer_mail_logo_url'=>$text('Logo-URL',''), 'public_request_customer_mail_logo_height'=>$text('Logo-Höhe','64')+['type'=>'number'], 'public_request_customer_mail_primary'=>$text('Akzentfarbe','#82BC21'),
            ]],
            ['title'=>'Reminder & Freigabe','fields'=>[
                'offer_customer_reminder_subject'=>$text('Kunden-Reminder · Betreff','Erinnerung: Angebot {offer.number}'), 'offer_customer_reminder_body'=>$area('Kunden-Reminder · Nachricht',"Wir möchten Sie an unser Angebot {offer.number} erinnern.\n{offer.url}"),
                'offer_sales_reminder_subject'=>$text('Außendienst-Reminder · Betreff','Reminder: Angebot {offer.number} nachfassen'), 'offer_sales_reminder_body'=>$area('Außendienst-Reminder · Nachricht',"Hallo {sales.name},\n\nbitte Angebot {offer.number} nachfassen.\n{offer.url}"),
                'offer_approval_request_subject'=>$text('Freigabeanforderung · Betreff','Freigabe erforderlich: Angebot {offer.number}'), 'offer_approval_request_body'=>$area('Freigabeanforderung · Nachricht',"Für Angebot {offer.number} ist eine Freigabe erforderlich.\n{approval.url}"),
                'offer_approval_granted_subject'=>$text('Freigabe erteilt · Betreff','Freigabe erteilt: Angebot {offer.number}'), 'offer_approval_granted_body'=>$area('Freigabe erteilt · Nachricht',"Das Angebot {offer.number} wurde freigegeben.\n{approval.url}"),
                'system_mail_template_eyebrow'=>$text('Allgemeine Kopfzeile','WENZEL WeConnect'),
            ] + array_map(fn($meta)=>$text((string)$meta['label'],(string)$meta['default']), \wenzel_mail_template_eyebrow_settings())],
        ];
    }
}
