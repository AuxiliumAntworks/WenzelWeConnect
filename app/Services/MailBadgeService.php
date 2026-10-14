<?php
declare(strict_types=1);

namespace App\Services;


final class MailBadgeService
{
    public static function withBadge(string $body, string $eyebrow): string {
        $eyebrow = trim($eyebrow);
        if ($eyebrow === '') { return $body; }
        return '<!--wenzel-mail-eyebrow:'.base64_encode($eyebrow).'-->'.$body;
    }

    public static function withoutBadge(string $body): string {
        return '<!--wenzel-mail-eyebrow:'.base64_encode('__WENZEL_NO_BADGE__').'-->'.$body;
    }

    public static function extract(string &$body): string {
        $eyebrow = '';
        $body = (string)preg_replace_callback('/<!--wenzel-mail-eyebrow:([A-Za-z0-9+\/=]+)-->/u', static function (array $m) use (&$eyebrow): string {
            $decoded = base64_decode((string)$m[1], true);
            if (is_string($decoded) && trim($decoded) !== '') { $eyebrow = trim($decoded); }
            return '';
        }, $body, 1);
        return $eyebrow;
    }

    public static function value(string $key, string $fallback = '', ?int $tenant = null, ?\PDO $pdo = null): string {
        $pdo ??= \App\Core\Database::optionalPdo();
        $fallback = trim($fallback);
        if ($fallback === '') { $fallback = (string)\App\Services\SettingsReader::offer($pdo, 'system_mail_template_eyebrow', 'WENZEL WeConnect', $tenant); }
        return trim((string)\App\Services\SettingsReader::offer($pdo, $key, $fallback, $tenant));
    }

    public static function settings(): array {
        return [
            'user_invitation_mail_eyebrow' => ['label'=>'Badge Benutzer-Einladung', 'default'=>'WENZEL WeConnect'],
            'offer_mail_default_eyebrow' => ['label'=>'Badge PDF senden', 'default'=>'Angebot'],
            'offer_mail_link_eyebrow' => ['label'=>'Badge Link senden', 'default'=>'Angebotslink'],
            'offer_mail_internal_eyebrow' => ['label'=>'Badge Intern senden', 'default'=>'Interne Prüfung'],
            'offer_sales_sent_notice_eyebrow' => ['label'=>'Badge Kundenbetreuer nach Versand', 'default'=>'Neues Angebot'],
            'lead_mail_internal_eyebrow' => ['label'=>'Badge Lead intern senden', 'default'=>'Lead'],
            'lead_mail_external_eyebrow' => ['label'=>'Badge Kundenmail aus Lead', 'default'=>'Kundenmail'],
            'lead_responsible_update_eyebrow' => ['label'=>'Badge Lead-Neuerung', 'default'=>'Lead Update'],
            'spot_price_request_mail_eyebrow' => ['label'=>'Badge Tagespreis-Preisanfrage', 'default'=>'Preisanfrage'],
            'public_request_internal_mail_eyebrow' => ['label'=>'Badge Formular intern', 'default'=>'{request.token}'],
            'public_request_customer_mail_eyebrow' => ['label'=>'Badge Formular Kundenbestätigung', 'default'=>'Referenz {request.token}'],
            'tender_final_documents_mail_eyebrow' => ['label'=>'Badge Ausschreibung Ergebnisdokumente', 'default'=>'Ergebnisdokumente'],
            'offer_customer_reminder_eyebrow' => ['label'=>'Badge Kunden-Reminder', 'default'=>'Reminder'],
            'offer_sales_reminder_eyebrow' => ['label'=>'Badge Kundenbetreuer-Reminder', 'default'=>'Kundenbetreuer'],
            'offer_approval_request_eyebrow' => ['label'=>'Badge Freigabeanforderung', 'default'=>'Freigabe'],
            'offer_approval_granted_eyebrow' => ['label'=>'Badge Freigabe erteilt', 'default'=>'Freigabe erteilt'],
        ];
    }

    public static function offerMode(string $mailMode, ?int $tenant=null, ?\PDO $pdo=null): string {
        return match ($mailMode) {
            'link' => \App\Services\MailBadgeService::value('offer_mail_link_eyebrow', '', $tenant, $pdo),
            'internal' => \App\Services\MailBadgeService::value('offer_mail_internal_eyebrow', '', $tenant, $pdo),
            default => \App\Services\MailBadgeService::value('offer_mail_default_eyebrow', '', $tenant, $pdo),
        };
    }
}
