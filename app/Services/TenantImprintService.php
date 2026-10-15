<?php
declare(strict_types=1);

namespace App\Services;

use App\Tenancy\TenantAccess;
use App\Tenancy\TenantCompanyContacts;
use App\Tenancy\TenantWorkspace;
use DomainException;
use PDO;

/** Read-only projection of the current workspace's maintained company details. */
final class TenantImprintService
{
    public function __construct(private readonly PDO $pdo) {}

    public function current(int $actor, array &$session): ?array
    {
        $state = (new TenantWorkspace($this->pdo))->state($actor, $session);
        $tenant = (int)($state['current']['id'] ?? 0);
        if ($tenant < 1) {
            return null;
        }

        // Recheck account, membership/global role and release in the data query itself.
        $statement = $this->pdo->prepare(
            'SELECT t.id,t.name,c.central_json FROM users u
             JOIN app_tenants t ON t.id=:tenant
             JOIN tenant_workspace_releases r ON r.tenant_id=t.id AND r.is_ready=1
             LEFT JOIN user_tenant_memberships m ON m.tenant_id=t.id AND m.user_id=u.id
             LEFT JOIN tenant_company_contacts c ON c.tenant_id=t.id
             WHERE u.id=:actor AND '.TenantAccess::ACTIVE_ACCESS_SQL
        );
        $statement->execute(['tenant'=>$tenant, 'actor'=>$actor]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new DomainException('Der Arbeitsmandant ist nicht mehr verfügbar.');
        }
        $values = $row['central_json'] !== null
            ? json_decode($row['central_json'], true, 32, JSON_THROW_ON_ERROR) : [];
        if (!is_array($values)) {
            throw new \UnexpectedValueException('Ungültige Mandanten-Firmendaten.');
        }
        $details = [];
        foreach (TenantCompanyContacts::CENTRAL as $key) {
            $details[$key] = is_string($values[$key] ?? null) ? trim($values[$key]) : '';
        }
        if (function_exists('editorjs_is_json') && \editorjs_is_json($details['legal_notes'])) {
            $details['legal_notes'] = \editorjs_plain_text($details['legal_notes']);
        }
        $details['country'] = CountryDisplayService::name($details['country']);
        $website = $details['website'];
        $websiteUrl = filter_var($website, FILTER_VALIDATE_URL)
            && in_array(strtolower((string)parse_url($website, PHP_URL_SCHEME)), ['http','https'], true)
            && !preg_match('/[\x00-\x20\x7f]/', $website) ? $website : '';
        $emailUrl = filter_var($details['email'], FILTER_VALIDATE_EMAIL)
            ? 'mailto:'.$details['email'] : '';

        return ['tenant_id'=>(int)$row['id'], 'tenant_name'=>(string)$row['name'],
            'details'=>$details, 'website_url'=>$websiteUrl, 'email_url'=>$emailUrl];
    }
}
