<?php
declare(strict_types=1);

namespace App\Database;

/** Fixed rollout package; never include unrelated pending migrations. */
final class LeadMigrationPackage
{
    public const FILES = [
        '386_lead_tenant_ownership.sql',
        '387_user_primary_tenant.sql',
        '388_lead_microsoft_bindings.sql',
        '389_lead_microsoft_runtime_context.sql',
        '390_lead_mail_source_context.sql',
        '391_lead_newsletter_ownership.sql',
        '392_lead_microsoft_unicode.sql',
    ];
}
