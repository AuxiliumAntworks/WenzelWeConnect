<?php
declare(strict_types=1);
// Paket B-II-b Kundenansichten, Teilpaket 3 (26.11.2026): the customer lead area uses one presentation for the previous
// and the tenant path; tenant links carry the tenant, create follows the tenant right, the company presentation stays
// locked until the newsletter tenant mode opens its route. Source-level checks; rendering in the browser test.
$root=dirname(__DIR__);
$show=(string)file_get_contents($root.'/app/Views/customers/show.php');
$fail=static function(string $why):never{fwrite(STDERR,$why.PHP_EOL);exit(1);};
if(is_file($root.'/app/Views/customers/tenant-leads.php')||str_contains($show,'tenant-leads.php'))$fail('Separate tenant lead view must be gone');
foreach([
    "\$customerLeadTenantSuffix = \$offerContext!==null ? '&tenant='.(int)\$offerContext['tenant'] : '';"=>'tenant suffix',
    "/system/leads/show?id='.(int)\$leadRow['id'].\$customerLeadTenantSuffix.'"=>'detail link with tenant',
    "/system/leads?customer_id='.(int)\$id.\$customerLeadTenantSuffix.'"=>'list link with tenant',
    "!empty(\$canCreateTenantLead)"=>'create by tenant right',
    "\$tenantOpen('/system/newsletters/company-presentation/customer')"=>'presentation route boundary',
    "disabled title=\"'.\$tenantClosed.'\"><span uk-icon=\"mail\"></span> Vorstellung senden</button>"=>'locked presentation',
] as $needle=>$why) if(!str_contains($show,$needle))$fail('Missing: '.$why);
$leads=(string)file_get_contents($root.'/app/Tenancy/TenantCustomerLeads.php');
foreach(['responsible_user_id','u.name AS user_name','start_at','NULL AS offer_number'] as $needle) if(!str_contains($leads,$needle))$fail('Tenant fallback rows miss '.$needle);
echo "Customer lead area: one presentation, tenant links, tenant create right, locked presentation until newsletter tenant mode and fallback row data passed.\n";
