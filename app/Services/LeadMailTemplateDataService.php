<?php
declare(strict_types=1);

namespace App\Services;


final class LeadMailTemplateDataService
{
    public static function values(array $lead, array $user, string $comment = ''): array {
        $userName = (string)($user['name'] ?? $user['username'] ?? '');
        $userEmail = (string)($user['email'] ?? '');
        $pdo=\App\Core\Database::optionalPdo();
        // Rendering a queued message must not trigger schema DDL inside its transaction.
        $userSignature = $pdo && \App\Core\DatabaseSchema::hasColumn($pdo,'users','signature_text')
            ? \App\Services\OfferSignatureService::effectiveUserPlain($user, (int)($user['id'] ?? (function_exists('current_user_id') ? \current_user_id() : 0)))
            : \App\Services\OfferSignatureService::userPlain($user);
        $responsibleName = (string)($lead['user_name'] ?? $lead['responsible_user_name'] ?? '');
        $responsibleEmail = (string)($lead['user_email'] ?? $lead['responsible_user_email'] ?? '');
        $leadId = (int)($lead['id'] ?? 0);
        $baseUrl = rtrim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'app_base_url','https://weconnect.wenzel-logistics.com'), '/');
        $leadUrl = $leadId > 0 ? $baseUrl.'/system/leads/show?id='.$leadId : $baseUrl.'/system/leads';
        if(\App\Tenancy\LeadTenantMode::enabled() && (int)($lead['tenant_id']??0)>0)$leadUrl.=(str_contains($leadUrl,'?')?'&':'?').'tenant='.(int)$lead['tenant_id'];
        return [
            '{lead.id}' => (string)$leadId,
            '{lead.subject}' => (string)($lead['subject'] ?? ''),
            '{lead.type}' => \App\Services\LeadCatalogService::typeLabel((string)($lead['lead_type_code'] ?? '')),
            '{lead.status}' => \App\Services\LeadCatalogService::statusLabel(\App\Core\Database::pdo(), (string)($lead['status_code'] ?? '')),
            '{lead.url}' => $leadUrl,
            '{lead.admin_url}' => $leadUrl,
            '{lead.comment}' => $comment,
            '{lead.change}' => $comment,
            '{customer.name}' => (string)($lead['customer_name'] ?? ''),
            '{customer.number}' => (string)($lead['main_customer_number'] ?? ''),
            '{customer.contact_name}' => (string)($lead['contact_name'] ?? ''),
            '{customer.email}' => (string)($lead['contact_email'] ?? ''),
            '{offer.number}' => (string)($lead['offer_number'] ?? ''),
            '{responsible.name}' => $responsibleName,
            '{responsible.email}' => $responsibleEmail,
            '{user.name}' => $userName,
            ...UserPhoneVariableService::forUser(\App\Core\Database::optionalPdo(), $user),
            '{user.email}' => $userEmail,
            '{user.signature}' => $userSignature,
        ] + MailCompanyVariableService::values(\App\Core\Database::optionalPdo(), $lead);
    }
}
