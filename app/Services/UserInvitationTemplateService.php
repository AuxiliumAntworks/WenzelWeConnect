<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use App\Services\OfferSettingStore;

final class UserInvitationTemplateService
{
    public static function defaultBody(): string {
        return "Hallo {user.name},\n\nfür Sie wurde ein Zugang zum Wenzel Angebots- und Kalkulationstool angelegt.\n\nBitte aktivieren Sie Ihren Zugang über folgenden Link. Die Anmeldung erfolgt anschließend über Ihr freigegebenes Microsoft-365-Konto (O365); ein separates WeConnect-Passwort ist nicht erforderlich:\n{invite.link}\n\nDer Link ist {invite.expires_days} Tage gültig.\n\nFreundliche Grüße\nWenzel Logistics";
    }

    public static function subject(PDO $pdo, array $user): string {
        return PhoneClearLineService::replace((string)OfferSettingStore::get($pdo, 'user_invitation_mail_subject', 'Ihr Zugang zum Wenzel Angebots- und Kalkulationstool'), [
            '{user.name}' => (string)($user['name'] ?? ''),
            ...UserPhoneVariableService::forUser($pdo, $user),
            '{user.email}' => (string)($user['email'] ?? ''),
            '{user.username}' => (string)($user['username'] ?? ''),
            '{invite.expires_days}' => (string)\App\Services\UserInvitationTemplateService::expiresDays($pdo),
        ] + MailCompanyVariableService::values($pdo));
    }

    public static function expiresDays(PDO $pdo): int {
        return max(1, min(30, (int)OfferSettingStore::get($pdo, 'user_invitation_expires_days', '3')));
    }

    public static function templateSanitize(string $template): string {
        $template = trim($template);
        if ($template === '') { return ''; }
        // Upgrade the shipped legacy instructions without replacing custom greetings/layouts.
        $template = str_replace([
            'Bitte öffnen Sie folgenden Link und legen Sie Ihr Passwort fest:',
            'Bitte legen Sie Ihr Passwort fest:',
        ], 'Bitte aktivieren Sie Ihren Zugang über folgenden Link. Die Anmeldung erfolgt anschließend über Ihr freigegebenes Microsoft-365-Konto (O365); ein separates WeConnect-Passwort ist nicht erforderlich:', $template);
        $template = (string)preg_replace('/\[[^\]]+\]\((https?:\/\/[^)\s]+\/(?:admin|system)\/login\/invite\?token=[A-Za-z0-9_\-=]+)\)/u', '{invite.link}', $template);
        $template = (string)preg_replace('~https?://[^\s<>()]+/system/login/invite\?token=[A-Za-z0-9_\-=]+~u', '{invite.link}', $template);
        return trim($template);
    }

    public static function templateMap(PDO $pdo, array $user, string $link): array {
        $expiresDays = \App\Services\UserInvitationTemplateService::expiresDays($pdo);
        return [
            '{user.name}' => (string)($user['name'] ?? ''),
            ...UserPhoneVariableService::forUser($pdo, $user),
            '{user.email}' => (string)($user['email'] ?? ''),
            '{user.username}' => (string)($user['username'] ?? ''),
            '{invite.link}' => $link,
            '{invite.expires_days}' => (string)$expiresDays,
            '{system.name}' => TenantMailTemplateStore::active($pdo)&&TenantMailTemplateStore::tenant($pdo)!==(int)(TenantMailTemplateStore::binding($pdo)['legacy_tenant_id']??0)?'WeConnect':'Wenzel Angebots- und Kalkulationstool',
        ] + MailCompanyVariableService::values($pdo);
    }

    public static function bodyHtml(PDO $pdo, array $user, string $link): string {
        $template = self::templateSanitize((string)OfferSettingStore::get($pdo, 'user_invitation_mail_body', self::defaultBody()));
        $template = str_replace('Der Link ist 7 Tage gültig.', 'Der Link ist {invite.expires_days} Tage gültig.', $template);
        $template = \App\Services\MailEditorService::applyMap($template, \App\Services\UserInvitationTemplateService::templateMap($pdo, $user, $link));
        return MailFooterService::attach(\App\Services\MailBadgeService::withBadge('<div style="'.\App\Services\MailStyleService::base().'">'.\App\Services\MailEditorService::html($template).'</div>', \App\Services\MailBadgeService::value('user_invitation_mail_eyebrow')), 'user_invitation_mail', null, $pdo);
    }

    public static function body(PDO $pdo, array $user, string $link): string {
        $html = self::bodyHtml($pdo, $user, $link);
        $footer = MailFooterService::extract($html);
        $plain = MailEditorService::plainFromHtml($html);
        return $plain . (!empty($footer['plain']) ? "\n\n".$footer['plain'] : '');
    }
}
