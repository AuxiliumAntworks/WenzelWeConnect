<?php
declare(strict_types=1);

namespace App\Services;


final class LeadMailTemplateDataService
{
    public static function values(array $lead, array $user, string $comment = ''): array {
        $userName = (string)($user['name'] ?? $user['username'] ?? '');
        $userEmail = (string)($user['email'] ?? '');
        $userSignature = \App\Services\OfferSignatureService::effectiveUserPlain($user, \current_user_id());
        $responsibleName = (string)($lead['user_name'] ?? $lead['responsible_user_name'] ?? '');
        $responsibleEmail = (string)($lead['user_email'] ?? $lead['responsible_user_email'] ?? '');
        $leadId = (int)($lead['id'] ?? 0);
        $baseUrl = rtrim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'app_base_url','https://weconnect.wenzel-logistics.com'), '/');
        $leadUrl = $leadId > 0 ? $baseUrl.'/system/leads/show?id='.$leadId : $baseUrl.'/system/leads';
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
