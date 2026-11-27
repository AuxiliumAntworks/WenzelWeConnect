<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use PDO;
use InvalidArgumentException;

final class MailTemplateSettingsService
{
    public static function save(PDO $pdo, array $input, ?int $actorId): void
    {
        $pdo->beginTransaction();
        try {
        if(\App\Core\DatabaseSchema::tableExists($pdo,'mail_template_binding')){
            $pdo->query('SELECT id FROM mail_template_binding WHERE id=1 FOR UPDATE')->fetchColumn();
            if(TenantMailTemplateStore::active($pdo))throw new \App\Tenancy\PermissionConflict('Die Mailvorlagen wurden inzwischen auf Mandanten umgestellt. Bitte den aktuellen Stand in einem weiteren Tab öffnen; Ihre Eingaben bleiben hier sichtbar.');
        }
        if (array_intersect_key($input, TenderPackageTemplateService::settingsGroup()['fields']) || array_filter(array_keys($input), MailFooterService::isSelection(...))) {
            TenderPackageTemplateService::authorizeLegacyWrite($pdo, $actorId);
        }
        if (array_key_exists('public_request_document_order_internal_to', $input)) $input['public_request_document_order_internal_to'] = PublicRequestSettingsService::validateDocumentRecipients($input['public_request_document_order_internal_to']);
        $fields = self::fields();
        (new MailFooterCatalog($pdo))->validateSelections($input);
        foreach (['public_request_request_internal_to'=>'Anfragen', 'public_request_order_internal_to'=>'Bestellungen'] as $key=>$label) {
            try {
                PublicRequestSettingsService::validateRecipient($input[$key] ?? '');
            } catch (InvalidArgumentException $error) {
                throw new InvalidArgumentException($label.': '.$error->getMessage());
            }
        }
                    $save = $pdo->prepare('INSERT INTO offer_settings (setting_key,setting_value,setting_type,label,description,is_active,created_at,updated_at) VALUES (:key,:value,:type,:label,:description,1,NOW(),NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),setting_type=VALUES(setting_type),label=VALUES(label),description=VALUES(description),is_active=1,updated_at=NOW()');
            foreach ($fields as $group) foreach ($group['fields'] as $key=>$meta) {
                if ($key === 'public_request_document_order_internal_to' && !array_key_exists($key, $input)) continue;
                if (MailFooterService::isSelection($key) && !array_key_exists($key, $input)) continue;
                if ((str_starts_with($key, 'tender_package_') || str_starts_with($key, 'cooperation_mail_')) && !array_key_exists($key, $input)) continue;
                $value = (string)($input[$key] ?? $meta['default']);
                if (($meta['kind'] ?? 'text') === 'textarea') { $value = \App\Services\MailEditorService::textareaValue($value);
                    if (in_array($key, ['tender_package_body','tender_package_notice'], true) && $value === '') $value = '{"blocks":[]}'; }
                if ($key === 'user_invitation_mail_body') { $value = \App\Services\UserInvitationTemplateService::templateSanitize($value); }
                if ($key === 'user_invitation_expires_days') { $value = (string)max(1,min(30,(int)$value)); }
                if ($key === 'public_request_customer_mail_logo_height') { $value = (string)max(28,min(140,(int)$value)); }
                if ($key === 'public_request_customer_mail_primary' && !preg_match('/^#[0-9a-fA-F]{6}$/',$value)) { $value='#82BC21'; }
                $save->execute(['key'=>$key,'value'=>trim($value),'type'=>$meta['type'] ?? (($meta['kind'] ?? '') === 'textarea' ? 'textarea' : 'text'),'label'=>$meta['label'],'description'=>$meta['description'] ?? 'Zentrale Mailvorlage.']);
            }
            Audit::log('offer.mail_templates.updated', $actorId, 'offer_settings', 'mail_templates');
            $pdo->commit();
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public static function validatedValues(array $input): array
    {
        $values=[];
        foreach(self::fields() as $group)foreach($group['fields'] as $key=>$meta){
            if($key==='public_request_document_order_internal_to'&&!array_key_exists($key,$input))continue;
            if(str_starts_with($key,'cooperation_mail_')&&!array_key_exists($key,$input))continue;
            if(MailFooterService::isSelection($key)&&!array_key_exists($key,$input))continue;
            if(!is_string($input[$key]??null))throw new InvalidArgumentException('Unvollständige Mailvorlagen. Bitte alle Eingaben prüfen.');
            $value=$input[$key];
            if(strlen($value)>1000000)throw new InvalidArgumentException('Mailvorlage zu lang: '.$meta['label']);
            if(($meta['kind']??'text')==='textarea'){
                $value=MailEditorService::textareaValue($value);
                if(in_array($key,['tender_package_body','tender_package_notice'],true)&&$value==='')$value='{"blocks":[]}';
            }
            elseif(str_contains($key,'subject')&&preg_match('/[\r\n\x00]/',$value))throw new InvalidArgumentException('Betreff darf keinen Zeilenumbruch enthalten.');
            if($key==='user_invitation_mail_body')$value=UserInvitationTemplateService::templateSanitize($value);
            if($key==='user_invitation_expires_days')$value=(string)max(1,min(30,(int)$value));
            if($key==='public_request_customer_mail_logo_height')$value=(string)max(28,min(140,(int)$value));
            if($key==='public_request_customer_mail_primary'&&!preg_match('/^#[0-9a-fA-F]{6}$/',$value))throw new InvalidArgumentException('Ungültige Akzentfarbe.');
            if(in_array($key,['public_request_request_internal_to','public_request_order_internal_to'],true))PublicRequestSettingsService::validateRecipient($value);
            if($key==='public_request_document_order_internal_to')$value=PublicRequestSettingsService::validateDocumentRecipients($value);
            $values[$key]=trim($value);
        }
        return $values;
    }

    public static function pageData(PDO $pdo, ?array $input = null): array
    {
        $groups = self::fields();
        foreach ($groups as &$group) foreach ($group['fields'] as $key=>&$meta) {
            $meta['value'] = $input === null ? OfferSettingStore::get($pdo, $key, $meta['default'])
                : (is_scalar($input[$key] ?? null) ? (string)$input[$key] : $meta['default']);
            if ($key === 'user_invitation_mail_body') { $meta['value'] = UserInvitationTemplateService::templateSanitize((string)$meta['value']); }
        }
        unset($group, $meta);
        return $groups;
    }

    public static function fields(): array
    {
        $tender=\App\Services\TenderMailService::finalDocumentsMailDefaults();
        $text=fn(string $label,string $default='',string $description=''):array=>compact('label','default','description')+['kind'=>'text'];
        $area=fn(string $label,string $default='',string $description=''):array=>compact('label','default','description')+['kind'=>'textarea'];
        return MailFooterService::fields([
            ['title'=>'Angebote','fields'=>[
                'offer_mail_default_subject'=>$text('PDF-Mail · Betreff','Ihr Angebot {offer.number}'), 'offer_mail_default_body'=>$area('PDF-Mail · Nachricht',"Sehr geehrte Damen und Herren,\n\nanbei erhalten Sie unser Angebot {offer.number} als PDF.\n\nFreundliche Grüße\n{user.name}"),
                'offer_mail_link_subject'=>$text('Link-Mail · Betreff','Ihr Angebot {offer.number}'), 'offer_mail_link_body'=>$area('Link-Mail · Nachricht',"{{customer_salutation_formal}},\n\nIhr Angebot {offer.number} finden Sie unter {offer.portal_url}.\n\nFreundliche Grüße\n{user.name}"),
                'offer_mail_internal_subject'=>$text('Interne Angebotsmail · Betreff','Angebot {offer.number} intern prüfen'), 'offer_mail_internal_body'=>$area('Interne Angebotsmail · Nachricht',"Hallo,\n\nbitte das Angebot {offer.number} intern prüfen.\n\n{offer.admin_url}"),
                'offer_sales_sent_notice_subject'=>$text('Kundenbetreuer nach Versand · Betreff','Angebot versendet: {offer.number} · {offer.title} · {customer.name}'), 'offer_sales_sent_notice_body'=>$area('Kundenbetreuer nach Versand · Nachricht',"Hallo {sales.name},\n\ndas Angebot {offer.number} – {offer.title} wurde soeben an den Kunden versendet.\n\nAngebotstitel: {offer.title}\nKunde: {customer.name}\nEmpfänger: {mail.to}\nVersendet von: {user.name}\n\nAngebot öffnen:\n{offer.admin_url}\n\nFreundliche Grüße\nWenzel WeConnect"),
            ]],
            ['title'=>'Kooperationsvereinbarungen','id'=>'cooperation-mail-settings','fields'=>[
                'cooperation_mail_subject'=>$text('Kooperationsvereinbarung · Betreff',CooperationMailTemplateService::SUBJECT),
                'cooperation_mail_body'=>$area('Kooperationsvereinbarung · Nachricht',CooperationMailTemplateService::BODY,'Textvorschlag für den PDF-Versand; vor jedem Versand bearbeitbar.'),
            ]],
            ['title'=>'Benutzer & Leads','fields'=>[
                'user_invitation_mail_subject'=>$text('Benutzer-Einladung · Betreff','Ihr Zugang zu Wenzel WeConnect'), 'user_invitation_mail_body'=>$area('Benutzer-Einladung · Nachricht',UserInvitationTemplateService::defaultBody()), 'user_invitation_expires_days'=>$text('Einladungslink gültig (Tage)','3')+['type'=>'number'],
                'lead_mail_internal_subject'=>$text('Lead intern · Betreff','Lead {lead.subject}'), 'lead_mail_internal_body'=>$area('Lead intern · Nachricht',"Hallo,\n\nbitte den Lead {lead.subject} bearbeiten.\n{lead.url}"),
                'lead_mail_external_subject'=>$text('Kundenmail aus Lead · Betreff','Nachricht zu {lead.subject}'), 'lead_mail_external_body'=>$area('Kundenmail aus Lead · Standardtext',"Guten Tag,\n\nanbei erhalten Sie meine Nachricht zu {lead.subject}."),
                'lead_responsible_update_subject'=>$text('Lead-Verantwortliche · Betreff','Neuerung bei Lead {lead.subject}'), 'lead_responsible_update_body'=>$area('Lead-Verantwortliche · Nachricht',"Hallo {responsible.name},\n\nÄnderung: {lead.change}\n{lead.url}"),
            ]],
            ['title'=>'Preisanfragen & Ausschreibungen','fields'=>[
                'spot_price_request_mail_subject'=>$text('Tagespreis-Preisanfrage · Betreff','Tagespreis-Preisanfrage {price_request.type} · {offer.number} {price_request.number}'), 'spot_price_request_mail_body'=>$area('Tagespreis-Preisanfrage · Nachricht',"Hallo,\n\n{price_request.summary}\n\nPreisantwort: {price_request.url}\nAblehnen: {price_request.reject_url}"),
                'tender_submission_mail_subject'=>$text('Ergebnisdokumente einreichen · Betreff','Ergebnisdokumente: {tender.title}'), 'tender_submission_mail_body'=>$area('Ergebnisdokumente einreichen · Nachricht',"{contact.salutation_formal},\n\nanbei erhalten Sie die Ergebnisdokumente zur Ausschreibung {tender.title} als ZIP-Datei.\n\nDie Dokumente stehen auch über diesen Kundenlink bereit:\n{download.url}\n\nDer Link ist gültig bis {download.expires_at}.\n\nFreundliche Grüße\n{user.name}"),
                'tender_final_documents_mail_subject'=>$text('Ergebnisdokumente · Betreff',$tender['subject'] ?? ''), 'tender_final_documents_mail_body'=>$area('Ergebnisdokumente · Nachricht',$tender['body'] ?? ''),
                // Nutzerauftrag 27.11.2026: Mail an die Prüfer bei Freigabeanforderung einer Ausschreibung.
                TenderApprovalMessage::SUBJECT_KEY=>$text('Freigabeanforderung Ausschreibung · Betreff',TenderApprovalMessage::DEFAULT_SUBJECT), TenderApprovalMessage::BODY_KEY=>$area('Freigabeanforderung Ausschreibung · Nachricht',TenderApprovalMessage::DEFAULT_BODY,'Geht an alle ausgewählten Prüfer. Der Link {approval.url} erscheint als Button „Freigabe prüfen“.'),
            ]],
            TenderPackageTemplateService::settingsGroup(),
            ['title'=>'Externes Formular','id'=>'external-form-settings','fields'=>[
                'public_request_request_internal_to'=>$text('Empfänger-Adresse für Anfragen','','Neue Anfragen werden an diese Adresse gesendet. Leer: bisherige gemeinsame Empfänger-Adresse, danach fixe Reply-To-Adresse bzw. technische Absenderadresse.')+['type'=>'email'],
                'public_request_order_internal_to'=>$text('Empfänger-Adresse für Bestellungen','','Neue Bestellungen werden an diese Adresse gesendet. Leer: bisherige gemeinsame Empfänger-Adresse, danach fixe Reply-To-Adresse bzw. technische Absenderadresse.')+['type'=>'email'],
                'public_request_document_order_internal_to'=>$text('Empfänger-Adressen für Dokumentbestellungen','','Mehrere Adressen mit Komma trennen. Leer: Empfänger-Adresse für Bestellungen und deren bisherige Ersatzadressen.')+['type'=>'email','multiple'=>true],
                'public_request_internal_subject'=>$text('Interner Betreff','Neue {request.kind}: {customer.name}'), 'public_request_customer_subject'=>$text('Kundenbestätigung · Betreff','Ihre {request.kind} bei Wenzel Logistics – {request.token}'), 'public_request_customer_body'=>$area('Kundenbestätigung · Nachricht','Vielen Dank für Ihre {request.kind}. Wir haben Ihre Daten erhalten.'),
                'public_request_customer_mail_logo_url'=>$text('Logo-URL',''), 'public_request_customer_mail_logo_height'=>$text('Logo-Höhe','64')+['type'=>'number'], 'public_request_customer_mail_primary'=>$text('Akzentfarbe','#82BC21'),
            ]],
            ['title'=>'Reminder & Freigabe','fields'=>[
                'offer_customer_reminder_subject'=>$text('Kunden-Reminder · Betreff','Erinnerung: Angebot {offer.number}'), 'offer_customer_reminder_body'=>$area('Kunden-Reminder · Nachricht',"Wir möchten Sie an unser Angebot {offer.number} erinnern.\n{offer.url}"),
                'offer_sales_reminder_subject'=>$text('Kundenbetreuer-Reminder · Betreff','Reminder: Angebot {offer.number} nachfassen'), 'offer_sales_reminder_body'=>$area('Kundenbetreuer-Reminder · Nachricht',"Hallo {sales.name},\n\nbitte Angebot {offer.number} nachfassen.\n{offer.url}"),
                'offer_approval_request_subject'=>$text('Freigabeanforderung · Betreff','Freigabe erforderlich: Angebot {offer.number}'), 'offer_approval_request_body'=>$area('Freigabeanforderung · Nachricht',"Für Angebot {offer.number} ist eine Freigabe erforderlich.\n{approval.url}"),
                'offer_approval_granted_subject'=>$text('Freigabe erteilt · Betreff','Freigabe erteilt: Angebot {offer.number}'), 'offer_approval_granted_body'=>$area('Freigabe erteilt · Nachricht',"Das Angebot {offer.number} wurde freigegeben.\n{approval.url}"),
                'system_mail_template_eyebrow'=>$text('Allgemeine Kopfzeile','WENZEL WeConnect'),
            ] + array_map(fn($meta)=>$text((string)$meta['label'],(string)$meta['default']), \App\Services\MailBadgeService::settings())],
        ]);
    }
}
