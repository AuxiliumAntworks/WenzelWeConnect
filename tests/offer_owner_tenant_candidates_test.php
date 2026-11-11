<?php
declare(strict_types=1);

// Nutzerauftrag 10.11.2026: Besitzer-Dropdown nur mit aktiven Benutzern des Angebotsmandanten.
require __DIR__.'/../app/bootstrap.php';

use App\Services\OfferOwnerCandidates;

function owner_assert(bool $condition, string $message): void
{
    if (!$condition) { fwrite(STDERR, 'FAIL: '.$message.PHP_EOL); exit(1); }
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, status TEXT)');
$pdo->exec('CREATE TABLE app_tenants (id INTEGER PRIMARY KEY, code TEXT, name TEXT)');
$pdo->exec('CREATE TABLE user_tenant_memberships (user_id INTEGER, tenant_id INTEGER, status TEXT, PRIMARY KEY(user_id, tenant_id))');
$pdo->exec('CREATE TABLE offers (id INTEGER PRIMARY KEY, tenant_id INTEGER, created_by INTEGER)');
$pdo->exec("INSERT INTO app_tenants VALUES (1,'wenzel','Wenzel Logistics GmbH'),(3,'wecombi','WeCombi')");
$pdo->exec("INSERT INTO users VALUES
    (1,'Wenzel Aktiv','a@example.test','active'),
    (2,'WeCombi Aktiv','b@example.test','active'),
    (3,'Wenzel Inaktiv','c@example.test','disabled'),
    (4,'Wenzel Mitgliedschaft gesperrt','d@example.test','active'),
    (5,'Sysadmin ohne Mitgliedschaft','e@example.test','active'),
    (6,'Beide Mandanten','f@example.test','active'),
    (7,'Fremder Altbesitzer','g@example.test','active')");
$pdo->exec("INSERT INTO user_tenant_memberships VALUES
    (1,1,'active'),(2,3,'active'),(3,1,'active'),(4,1,'disabled'),(6,1,'active'),(6,3,'active'),(7,3,'active')");

$ids = static fn(array $rows): array => array_map(static fn(array $row): int => (int)$row['id'], $rows);

// Wenzel offer: only active members of tenant 1; the current owner stays listed.
$wenzelOffer = ['id' => 10, 'tenant_id' => 1, 'created_by' => 1];
$list = $ids(OfferOwnerCandidates::forOffer($pdo, $wenzelOffer));
sort($list);
owner_assert($list === [1, 6], 'Wenzel candidates are active tenant members only: '.json_encode($list));
owner_assert(OfferOwnerCandidates::tenantName($pdo, $wenzelOffer) === 'Wenzel Logistics GmbH', 'tenant name for hint');

// Current owner outside the tenant (or inactive) stays visible, but is not a new candidate elsewhere.
$legacyOwner = ['id' => 11, 'tenant_id' => 1, 'created_by' => 7];
$list = $ids(OfferOwnerCandidates::forOffer($pdo, $legacyOwner));
sort($list);
owner_assert($list === [1, 6, 7], 'current owner remains listed: '.json_encode($list));

// WeCombi offer gets only WeCombi members.
$list = $ids(OfferOwnerCandidates::forOffer($pdo, ['id' => 12, 'tenant_id' => 3, 'created_by' => 2]));
sort($list);
owner_assert($list === [2, 6, 7], 'WeCombi candidates: '.json_encode($list));

// Server-side check for a new owner.
owner_assert(OfferOwnerCandidates::allows($pdo, $wenzelOffer, 6), 'active member allowed');
owner_assert(!OfferOwnerCandidates::allows($pdo, $wenzelOffer, 2), 'member of another tenant rejected');
owner_assert(!OfferOwnerCandidates::allows($pdo, $wenzelOffer, 3), 'inactive user rejected');
owner_assert(!OfferOwnerCandidates::allows($pdo, $wenzelOffer, 4), 'disabled membership rejected');
owner_assert(!OfferOwnerCandidates::allows($pdo, $wenzelOffer, 5), 'user without membership (e.g. sysadmin) rejected');
owner_assert(!OfferOwnerCandidates::allows($pdo, $wenzelOffer, 0), 'empty id rejected');

// Tenancy schema present but offer without tenant: fail closed, only the current owner is shown.
$noTenant = ['id' => 13, 'tenant_id' => null, 'created_by' => 1];
owner_assert($ids(OfferOwnerCandidates::forOffer($pdo, $noTenant)) === [1], 'offer without tenant lists only current owner');
owner_assert(!OfferOwnerCandidates::allows($pdo, $noTenant, 6), 'offer without tenant rejects new owner');
owner_assert(OfferOwnerCandidates::tenantName($pdo, $noTenant) === '', 'no tenant name without tenant');

// Installation without tenant administration keeps the previous behaviour (all active users).
$plain = new PDO('sqlite::memory:');
$plain->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$plain->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, status TEXT)');
$plain->exec('CREATE TABLE offers (id INTEGER PRIMARY KEY, created_by INTEGER)');
$plain->exec("INSERT INTO users VALUES (1,'A','active'),(2,'B','disabled'),(3,'C','active')");
$list = $ids(OfferOwnerCandidates::forOffer($plain, ['id' => 1, 'created_by' => 2]));
sort($list);
owner_assert($list === [1, 2, 3], 'pre-tenancy fallback unchanged: '.json_encode($list));
owner_assert(OfferOwnerCandidates::allows($plain, ['id' => 1], 3) && !OfferOwnerCandidates::allows($plain, ['id' => 1], 2), 'pre-tenancy status check');

// Wiring: form data, save service and view use the shared rule.
$root = dirname(__DIR__);
$data = (string)file_get_contents($root.'/app/Services/OfferFormDataService.php');
$save = (string)file_get_contents($root.'/app/Services/OfferFormSaveService.php');
$view = (string)file_get_contents($root.'/app/Views/offers/form.php');
owner_assert(str_contains($data, 'OfferOwnerCandidates::forOffer($pdo,$offer)'), 'form data uses tenant candidates');
owner_assert(str_contains($data, "'ownerTenantName'=>"), 'form data passes tenant name');
owner_assert(str_contains($save, '!OfferOwnerCandidates::allows($pdo,$offer,$requestedOwnerId)'), 'save rejects non-members');
owner_assert(str_contains($view, 'Auswählbar sind aktive Benutzer des Mandanten'), 'hint names tenant');

echo "offer owner tenant candidates test passed\n";
