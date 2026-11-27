<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;

/**
 * WeMail in every tenant (Nutzerentscheidung 26.11.2026): reading, composing, moving and deleting in the user's own Microsoft
 * mailboxes is a basic function like the personal mail accounts (route permissions unchanged). Follow-up actions only where
 * their business area is released in the working tenant and their tenant path is active; otherwise they are shown locked
 * (decision D12). Without a tenant context or for the legacy owner nothing changes.
 */
final class TenantWeMail
{
    /** Basic WeMail paths: inbox, design media, attachment download, compose/reply, folders, move, delete. */
    public const BASIC = [
        '/mail', '/system/wemail', '/mail/design-media', '/mail/attachment', '/mail/compose',
        '/mail/folders/ensure-done', '/mail/move', '/mail/delete',
        // Assignment pages: the target (lead/customer) is checked per request with requireAction().
        '/mail/assign', '/mail/attachments/assign', '/mail/assign/search',
    ];
    /** Follow-up action => business area. */
    public const ACTIONS = ['lead'=>'leads', 'customer'=>'customers', 'offer'=>'offers', 'tender'=>'tenders'];
    public const LOCKED = 'Im aktuellen Mandanten noch nicht freigegeben';

    public static function basic(string $path): bool
    {
        return in_array($path, self::BASIC, true);
    }

    public static function actionOpen(string $action): bool
    {
        if (!isset(self::ACTIONS[$action])) return false;
        $context = TenantRequestContext::current();
        if ($context === null || $context['legacy_owner']) return true;
        if (!($context['areas'][self::ACTIONS[$action]] ?? false)) return false;
        // The tenant path of the action must be active; otherwise the previous path would write without tenant.
        return match ($action) {
            'lead' => LeadTenantMode::enabled(),
            'customer' => TenantCustomerDocumentMode::selected(),
            'offer' => OfferReadMode::enabled(),
            'tender' => TenantTenderMode::enabled(),
        };
    }

    public static function requireAction(string $action): void
    {
        if (!self::actionOpen($action)) throw new DomainException('Diese WeMail-Aktion ist im aktuellen Mandanten noch nicht freigegeben.');
    }
}
