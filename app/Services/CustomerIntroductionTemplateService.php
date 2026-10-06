<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use App\Services\OfferSettingStore;

final class CustomerIntroductionTemplateService
{
    public static function values(PDO $pdo, ?int $actorId, array $contact, array $user): array {
        $baseUrl = rtrim((string)OfferSettingStore::get($pdo, 'app_base_url','https://weconnect.wenzel-logistics.com'), '/');
        $contactId = (int)($contact['id'] ?? 0);
        $customerId = (int)($contact['customer_id'] ?? 0);
        $userName = (string)($user['name'] ?? $user['username'] ?? '');
        $userEmail = (string)($user['email'] ?? '');
        $userSignature = \App\Services\OfferSignatureService::effectiveUserPlain($user, $actorId);
        return [
            '{customer.name}' => (string)($contact['customer_name'] ?? ''),
            '{customer.number}' => (string)($contact['main_customer_number'] ?? ''),
            '{customer.city}' => (string)($contact['customer_city'] ?? ''),
            '{customer.url}' => $customerId > 0 ? $baseUrl.'/system/customers/show?id='.$customerId : $baseUrl.'/system/customers',
            '{contact.name}' => \App\Services\CustomerContactNameService::display($contact),
            '{contact.first_name}' => (string)($contact['first_name'] ?? ''),
            '{contact.last_name}' => (string)($contact['last_name'] ?? ''),
            '{contact.email}' => (string)($contact['email'] ?? ''),
            '{contact.position}' => (string)($contact['position'] ?? ''),
            '{contact.department}' => (string)($contact['department'] ?? ''),
            '{contact.salutation_formal}' => \App\Services\CustomerContactNameService::formalSalutation($contact),
            '{contact.url}' => $contactId > 0 ? $baseUrl.'/system/customer-contact/edit?customer_id='.$customerId.'&id='.$contactId : $baseUrl.'/system/customer-contacts',
            '{user.name}' => $userName,
            ...UserPhoneVariableService::forUser($pdo, $user),
            '{user.email}' => $userEmail,
            '{user.signature}' => $userSignature,
        ];
    }

    public static function subject(PDO $pdo, ?int $actorId, string $template, array $contact, array $user): string {
        $subject = trim(strtr(\App\Services\MailEditorService::plain($template), \App\Services\CustomerIntroductionTemplateService::values($pdo, $actorId, $contact, $user)));
        return $subject !== '' ? $subject : 'Vorstellung Wenzel Logistics';
    }

    public static function html(PDO $pdo, ?int $actorId, string $template, array $contact, array $user): string {
        $template = \App\Services\MailEditorService::applyMap($template, \App\Services\CustomerIntroductionTemplateService::values($pdo, $actorId, $contact, $user));
        $body = \App\Services\MailEditorService::html($template);
        $html = '<div style="'.\App\Services\MailStyleService::base().'">'.$body.'</div>';
        return \App\Services\MailBadgeService::withBadge(\App\Services\MailSignatureService::apply($html, [], $user), \App\Services\MailBadgeService::value('lead_introduction_eyebrow'));
    }

    public static function defaults(): array {
        return [
            'subject' => 'Vorstellung Wenzel Logistics',
            'body' => "{contact.salutation_formal},\n\nmein Name ist {user.name}. Gerne möchte ich Ihnen Wenzel Logistics kurz vorstellen.\n\nWenzel Logistics unterstützt Unternehmen mit professionellen Logistiklösungen in den Bereichen Stückgut, Teil- und Komplettladungen sowie individuellen Transportkonzepten. Unser Ziel ist eine verlässliche, transparente und praxisnahe Betreuung Ihrer Transportanforderungen.\n\nIch freue mich, wenn wir bei Gelegenheit über mögliche Anforderungen und Optimierungspotenziale in Ihrer Logistik sprechen.\n\nFreundliche Grüße\n{user.name}",
        ];
    }
}
