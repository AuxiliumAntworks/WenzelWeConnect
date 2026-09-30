<?php
declare(strict_types=1);
namespace App\Tenancy;

/** Predicate refers only to trusted alias o; parameters are bound by the caller. */
final class OfferObjectScope
{
    public const SQL = "EXISTS (SELECT 1 FROM users u WHERE u.id=:scope_user AND u.status='active' AND (
        ".\App\Auth\SysadminAccess::USER_SQL." OR EXISTS (
        SELECT 1 FROM tenant_user_roles scope_ur
        JOIN tenant_role_offer_scopes scope_role ON scope_role.tenant_id=scope_ur.tenant_id AND scope_role.role_id=scope_ur.role_id
        WHERE scope_ur.user_id=u.id AND scope_ur.tenant_id=o.tenant_id
        AND (scope_role.scope_mode='all_write'
          OR (scope_role.scope_mode='all_read' AND :scope_level=2)
          OR EXISTS (SELECT 1 FROM tenant_offer_assignments own_offer WHERE own_offer.tenant_id=o.tenant_id AND own_offer.offer_id=o.id AND own_offer.user_id=scope_ur.user_id)
          OR EXISTS (SELECT 1 FROM tenant_offer_creators creator WHERE creator.tenant_id=o.tenant_id AND creator.offer_id=o.id AND creator.user_id=scope_ur.user_id))
    )))";
}
