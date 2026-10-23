<?php

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class PublicRequestMailService
{
    public static function customerLogoUrl(): string {
        $configured = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'public_request_customer_mail_logo_url', ''));
        if ($configured !== '') { return $configured; }
        $signatureLogo = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_signature_logo_url', ''));
        if ($signatureLogo !== '') { return $signatureLogo; }
        $base = rtrim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'app_base_url', 'https://weconnect.wenzel-logistics.com'), '/');
        return $base.'/asset/portal-logo';
    }

    public static function customerSummaryHtml(array $r): string {
        if (isset($r['transport_order_parts'])) return \App\Views\TransportOrderMailSummary::render($r).CustomerTimeSlotBookingLinks::snapshotHtml($r['booking_link']??null,true);
        if (isset($r['transport_order_summary'])) return '<h3>Transportauftrag</h3><p>'.nl2br(e((string)$r['transport_order_summary'])).'</p>'.CustomerTimeSlotBookingLinks::snapshotHtml($r['booking_link']??null,true);

        $fmt=static fn($v,$dec=2)=>$v!==null&&$v!==''?number_format((float)$v,$dec,',','.'):'';
        $row=static function(string $label, mixed $value): string {
            $value = trim((string)$value);
            if ($value === '') { return ''; }
            return '<tr><th style="width:38%;padding:8px 10px;text-align:left;color:#657084;font-size:12px;text-transform:uppercase;letter-spacing:.04em;border-bottom:1px solid #e5e9ef;">'.e($label).'</th><td style="padding:8px 10px;color:#111429;font-weight:600;border-bottom:1px solid #e5e9ef;">'.nl2br(e($value)).'</td></tr>';
        };
        $box=static function(string $title, array $rows) use ($row): string {
            $body='';
            foreach($rows as $label=>$value){ $body.=$row((string)$label,$value); }
            if($body===''){ return ''; }
            return '<tr><td style="padding:8px 0;"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #dfe5ec;border-radius:12px;border-collapse:separate;overflow:hidden;background:#ffffff;"><tr><td colspan="2" style="padding:11px 12px;background:#f7f9fb;color:#111429;font-weight:800;border-bottom:1px solid #dfe5ec;">'.e($title).'</td></tr>'.$body.'</table></td></tr>';
        };
        $pickupAddress=trim((string)($r['pickup_street']??'')."\n".trim((string)($r['pickup_zip']??'').' '.(string)($r['pickup_city']??''))."\n".(string)($r['pickup_country']??''));
        $deliveryAddress=trim((string)($r['delivery_street']??'')."\n".trim((string)($r['delivery_zip']??'').' '.(string)($r['delivery_city']??''))."\n".(string)($r['delivery_country']??''));
        $dimensions=[]; foreach(['length_cm'=>'L','width_cm'=>'B','height_cm'=>'H'] as $k=>$label){ if(($r[$k]??'')!=='')$dimensions[]=$label.' '.$fmt($r[$k]).' cm'; }
        $boxes=[
            $box('Kontakt', ['Art'=>\App\Services\PublicRequestFormatter::kindLabel((string)($r['request_kind']??'request')),'Firma'=>$r['company_name']??'','Ansprechpartner'=>$r['contact_name']??'','E-Mail'=>$r['email']??'','Telefon'=>$r['phone']??'']),
            $box('Absender', ['Warenrückholung'=>!empty($r['goods_return'])?'Ja':'','Leistung'=>\App\Services\PublicRequestFormatter::serviceLabel((string)($r['service_type']??'')),'Firma / Standort'=>$r['pickup_company']??'','Adresse'=>$pickupAddress,'Termin'=>\App\Services\PublicRequestFormatter::datetimeLines($r['pickup_date']??'', $r['pickup_time_window']??''),'Ausstattung'=>\App\Services\PublicRequestFormatter::equipmentLabel((string)($r['pickup_equipment']??''))]),
            $box('Empfänger', ['Empfängerart'=>\App\Services\PublicRequestFormatter::customerTypeLabel((string)($r['delivery_customer_type']??'company')),'Firma / Standort'=>$r['delivery_company']??'','Telefon'=>$r['delivery_phone']??'','Aviso'=>\App\Services\PublicRequestFormatter::avisoLabel($r),'Adresse'=>$deliveryAddress,'Termin'=>(($r['delivery_date_mode']??'specific')==='regular' ? 'Regellaufzeit'.(!empty($r['delivery_time_window'])?"\n".(string)$r['delivery_time_window']:'') : \App\Services\PublicRequestFormatter::datetimeLines($r['delivery_date']??'', $r['delivery_time_window']??'')),'Ausstattung'=>\App\Services\PublicRequestFormatter::equipmentLabel((string)($r['delivery_equipment']??''))]),
            $box('Sendung', ['Fotos für Fahrerinstruktionen'=>implode("\n", $r['driver_photo_names'] ?? []),'Lademittel'=>trim((string)($r['package_count']??'').' '.\App\Services\PublicRequestFormatter::packageLabel((string)($r['package_type']??''))),'Gewicht'=>$fmt($r['weight_kg']??'').' kg','Stapelbar'=>['yes'=>'Ja','no'=>'Nein','unknown'=>'Unbekannt'][(string)($r['stackable']??'unknown')]??'Unbekannt','Gefahrgut'=>!empty($r['dangerous_goods'])?'Ja':'Nein','Maße'=>implode(' · ',$dimensions),'Lademeter'=>$fmt($r['loading_meter']??'',3),'Volumen'=>($r['volume_m3']??'')!==''?$fmt($r['volume_m3'],3).' m³':'','Warenwert'=>($r['goods_value']??'')!==''?$fmt($r['goods_value']).' EUR':'','Ware'=>$r['goods_description']??'']),
            $box('Zusatzinfos', ['Regelmäßigkeit'=>\App\Services\PublicRequestFormatter::frequencyLabel((string)($r['frequency']??'')),'Zielpreis / Budget'=>$r['target_price']??'','Aktueller Dienstleister'=>$r['current_forwarder']??'','Telefonkontakt'=>!empty($r['phone_contact_requested'])?'Ja':'Nein','Bemerkung'=>$r['notes']??'']),
        ];
        if (!empty($r['load_items'])) { $boxes[]=$box('Ladungspositionen',['Positionen'=>PublicRequestFormatter::loadItemsText((array)$r['load_items']),'Gesamtgewicht'=>$fmt($r['weight_kg']??0).' kg']); }
        if (!empty($r['selected_services'])) { $boxes[]=$box('Gewählte Leistungen',['Leistungen'=>PublicRequestFormatter::selectedServicesText((array)$r['selected_services']),'Gesamt'=>$fmt($r['selected_service_total']??0).' '.(string)($r['selected_service_currency']??'EUR')]); }
        $html='<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;">';
        foreach($boxes as $boxHtml){ $html.=$boxHtml; }
        return $html.'</table>';
    }

    public static function customerHtml(array $data, string $token): string {
        $primary = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'public_request_customer_mail_primary', '#82BC21'));
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $primary)) { $primary = '#82BC21'; }
        $logoUrl = \App\Services\PublicRequestMailService::customerLogoUrl();
        $logoHeight = max(28, min(140, (int)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'public_request_customer_mail_logo_height', '64')));
        $eyebrow = strtr(trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'public_request_customer_mail_eyebrow', 'Referenz {request.token}')), ['{request.token}'=>$token, '{request.kind}'=>\App\Services\PublicRequestFormatter::kindLabel((string)($data['request_kind']??'request'))]);
        $bodyTemplate = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'public_request_customer_body', 'Sehr geehrte Damen und Herren,<br><br>vielen Dank für Ihre {request.kind}. Wir haben Ihre Daten erhalten und prüfen die Transportdetails.<br><br>Ihre übermittelten Angaben finden Sie unten zusammengefasst.'));
        $map=['{request.token}'=>$token,'{request.kind}'=>\App\Services\PublicRequestFormatter::kindLabel((string)($data['request_kind']??'request')),'{lead.url}'=>'','{lead.admin_url}'=>'','{customer.name}'=>(string)($data['company_name']??''),'{customer.contact_name}'=>(string)($data['contact_name']??''),'{customer.email}'=>(string)($data['email']??''),'{customer.phone}'=>(string)($data['phone']??''),'{request.service}'=>\App\Services\PublicRequestFormatter::serviceLabel((string)($data['service_type']??''))];
        $map += MailCompanyVariableService::values(\App\Core\Database::optionalPdo());
        $body = \App\Services\MailEditorService::html(\App\Services\MailEditorService::applyMap($bodyTemplate, $map));
        $summary = \App\Services\PublicRequestMailService::customerSummaryHtml($data);
        $requestKind = PublicRequestFormatter::kindLabel((string)($data['request_kind'] ?? 'request'));
        $footer = MailFooterService::resolve('public_request_customer');
        return \App\Views\PublicRequestMailRenderer::customerHtml(compact('primary', 'logoUrl', 'logoHeight', 'eyebrow', 'body', 'summary', 'token', 'requestKind', 'footer'));
    }

    public static function internalHtml(array $data, string $token, string $leadUrl): string {
        $requestKind = \App\Services\PublicRequestFormatter::kindLabel((string)($data['request_kind']??'request'));
        $summary = \App\Services\PublicRequestMailService::customerSummaryHtml($data);
        $eyebrow = strtr(trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'public_request_internal_mail_eyebrow', '{request.token}')), ['{request.token}'=>$token, '{request.kind}'=>$requestKind]);
        $footer = MailFooterService::resolve('public_request_internal');
        return \App\Views\PublicRequestMailRenderer::internalHtml(compact('requestKind', 'summary', 'eyebrow', 'leadUrl', 'footer'));
    }

    public static function senderContext(): array {
        $fromEmail = \App\Services\MailAddressService::validOrEmpty((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_from_email', 'angebote@wenzel-logistics.com'));
        $fromName = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_from_name', 'Wenzel Logistics')) ?: 'Wenzel Logistics';
        $replyTo = \App\Services\MailAddressService::validOrEmpty((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_reply_to_email', ''));
        if ($replyTo === '') { $replyTo = $fromEmail; }
        $transport = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_transport', 'php_mail'));
        if (in_array($transport, ['microsoft_graph_system', 'microsoft_graph_delegated'], true)) {
            // Systemmails müssen vom tatsächlich verbundenen Graph-Postfach kommen.
            // Ein abweichender frei konfigurierter From-Header führt bei Microsoft zu
            // SendAsDenied und ließ bisher beide Formularmails unbemerkt ausfallen.
            $connectedEmail = \App\Services\MailAddressService::validOrEmpty((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_m365_connected_email', ''));
            if ($connectedEmail === '') {
                throw new RuntimeException('Microsoft Graph ist für Systemmails nicht vollständig verbunden.');
            }
            $fromEmail = $connectedEmail;
        }
        if ($fromEmail === '') { throw new RuntimeException('Technische Absenderadresse für Formularmails fehlt.'); }
        return [$fromEmail, $fromName, $replyTo];
    }

    public static function sendNotification(PDO $pdo, int $leadId, string $kind, string $to, string $subject, string $body, string $bcc = '', string $replyToOverride = '', array $attachments = []): bool {
        if ($kind === 'internal') {
            $to=UserNotificationPreferenceService::filterEmails($pdo,$to,'public_request');
            if ($to==='') { \App\Core\Audit::log('public_request.notification.disabled',null,'lead',(string)$leadId); return true; }
        }
        $status = 'failed';
        $error = '';
        $fromEmail = '';
        try {
            [$fromEmail, $fromName, $replyTo] = \App\Services\PublicRequestMailService::senderContext();
            $replyToOverride = \App\Services\MailAddressService::validOrEmpty($replyToOverride);
            if ($replyToOverride !== '') { $replyTo = $replyToOverride; }
            if (!\App\Services\MailDeliveryService::attachments($to, $subject, $body, $fromEmail, $fromName, $replyTo, $attachments, '', $bcc, true)) {
                throw new RuntimeException('Mailtransport hat die Nachricht nicht übernommen.');
            }
            $status = 'sent';
        } catch (Throwable $exception) {
            $error = $exception->getMessage();
            error_log('public request '.$kind.' mail failed for lead '.$leadId.': '.$error);
        }
        try {
            if ($leadId > 0 && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'lead_mail_log')) {
                $statement = $pdo->prepare('INSERT INTO lead_mail_log (lead_id,sent_by,to_email,cc_email,subject,body,attachment_names,status,error_message,sender_connection_id,sender_mailbox_id,from_email,created_at) VALUES (:lead_id,NULL,:to_email,"",:subject,:body,:attachments,:status,:error,NULL,NULL,:from_email,NOW())');
                $statement->execute([
                    ':lead_id'=>$leadId,
                    ':to_email'=>$to,
                    ':subject'=>$subject,
                    ':body'=>$body,
                    ':attachments'=>$attachments ? implode(', ',array_column($attachments,'name')) : 'public_request_'.$kind,
                    ':status'=>$status,
                    ':error'=>$error,
                    ':from_email'=>$fromEmail,
                ]);
            }
        } catch (Throwable $logException) {
            error_log('public request '.$kind.' mail log failed for lead '.$leadId.': '.$logException->getMessage());
        }
        return $status === 'sent';
    }
}
