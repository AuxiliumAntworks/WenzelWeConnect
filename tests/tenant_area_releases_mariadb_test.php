<?php
declare(strict_types=1);

// Integration test for migration 477 and TenantAreaReleases. Connects ONLY to the isolated synthetic local instance.
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) { require_once $file; }
    }
});

use App\Tenancy\{TenantAreaReleases,PermissionConflict};

function areaAssert(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } }
function areaThrows(callable $call, string $class, string $message): string {
    try { $call(); } catch (Throwable $e) { areaAssert($e instanceof $class, $message.' (got '.get_class($e).': '.$e->getMessage().')'); return $e->getMessage(); }
    throw new RuntimeException($message.' (no exception)');
}
final class CountingPDO extends PDO {
    public int $statements = 0;
    public function prepare(string $query, array $options = []): PDOStatement|false { $this->statements++; return parent::prepare($query, $options); }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false { $this->statements++; return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$args); }
}

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
areaAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid, 'Local runtime ownership mismatch');
areaAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new CountingPDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT VERSION() version, @@datadir datadir, @@skip_networking socket_only')->fetch();
areaAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1, 'Server is not the isolated local instance');
$database = 'weconnect_area_release_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    foreach ([
        "CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,name VARCHAR(100),status VARCHAR(20)) ENGINE=InnoDB",
        "CREATE TABLE roles(id INT UNSIGNED PRIMARY KEY,code VARCHAR(50),name VARCHAR(50)) ENGINE=InnoDB",
        "CREATE TABLE user_roles(user_id INT UNSIGNED,role_id INT UNSIGNED) ENGINE=InnoDB",
        "CREATE TABLE app_tenants(id INT UNSIGNED PRIMARY KEY,code VARCHAR(32),name VARCHAR(190),access_enabled TINYINT(1) NOT NULL DEFAULT 0,revision INT UNSIGNED NOT NULL DEFAULT 0,entry_domain VARCHAR(253) NULL) ENGINE=InnoDB",
        "CREATE TABLE user_tenant_memberships(user_id INT UNSIGNED,tenant_id INT UNSIGNED,status ENUM('active','disabled') NOT NULL DEFAULT 'disabled',PRIMARY KEY(user_id,tenant_id)) ENGINE=InnoDB",
        "CREATE TABLE tenant_workspace_releases(tenant_id INT UNSIGNED PRIMARY KEY,is_ready TINYINT UNSIGNED NOT NULL DEFAULT 0) ENGINE=InnoDB",
        "CREATE TABLE tenant_permission_scopes(tenant_id INT UNSIGNED,scope_code VARCHAR(100),is_enabled TINYINT UNSIGNED NOT NULL DEFAULT 0,PRIMARY KEY(tenant_id,scope_code)) ENGINE=InnoDB",
        "CREATE TABLE tenant_roles(id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,tenant_id INT UNSIGNED,code VARCHAR(100),name VARCHAR(190),UNIQUE KEY(tenant_id,code)) ENGINE=InnoDB",
        "CREATE TABLE tenant_role_permissions(tenant_id INT UNSIGNED,role_id INT UNSIGNED,scope_code VARCHAR(100),access_level TINYINT UNSIGNED NOT NULL DEFAULT 0,PRIMARY KEY(tenant_id,role_id,scope_code)) ENGINE=InnoDB",
        "CREATE TABLE tenant_operation_primary(id TINYINT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED NOT NULL) ENGINE=InnoDB",
        // Different collations as found locally (legacy customers vs. migration 396 relations).
        "CREATE TABLE customers(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20) NULL,payment_terms_days INT NULL,internal_note TEXT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
        "CREATE TABLE customer_tenant_relations(tenant_id INT UNSIGNED,customer_id INT UNSIGNED,status VARCHAR(20) NULL,payment_terms_days INT NULL,internal_note TEXT NULL,PRIMARY KEY(tenant_id,customer_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE tenders(id BIGINT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED NULL) ENGINE=InnoDB",
        "CREATE TABLE tenant_action_policies(tenant_id INT UNSIGNED,scope_code VARCHAR(100),is_enabled TINYINT UNSIGNED NOT NULL DEFAULT 0,PRIMARY KEY(tenant_id,scope_code)) ENGINE=InnoDB",
        "CREATE TABLE tenant_role_action_permissions(tenant_id INT UNSIGNED,role_id INT UNSIGNED,scope_code VARCHAR(100),action_code VARCHAR(150),is_allowed TINYINT UNSIGNED NOT NULL,PRIMARY KEY(tenant_id,role_id,scope_code,action_code)) ENGINE=InnoDB",
        "CREATE TABLE tenant_number_ranges(tenant_id INT UNSIGNED,kind ENUM('offers','customers','cooperations'),PRIMARY KEY(tenant_id,kind)) ENGINE=InnoDB",
        // As migration 340 (FK to tenant_roles omitted like the other synthetic tables).
        "CREATE TABLE tenant_role_offer_scopes(tenant_id INT UNSIGNED NOT NULL,role_id INT UNSIGNED NOT NULL,scope_mode ENUM('own','all_read','all_write') NOT NULL,revision INT UNSIGNED NOT NULL DEFAULT 1,PRIMARY KEY(tenant_id,role_id)) ENGINE=InnoDB",
    ] as $sql) $pdo->exec($sql);
    // Synthetic copy of the production state read on 2026-11-02 (counts reduced).
    $pdo->exec("INSERT INTO users VALUES(1,'Sysadmin Eins','active'),(2,'Admin Zwei','active'),(3,'Gesperrt Drei','disabled'),(4,'Mitglied Vier','active')");
    $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'admin','Admin')");
    $pdo->exec("INSERT INTO user_roles VALUES(1,1),(2,2),(3,1)");
    $pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel Logistics GmbH',1,1,'weconnect.wenzel-logistics.com'),(2,'globalmind','GlobalMind',0,0,'weconnect.global-mind.at'),(3,'wecombi','WeCombi',0,1,'weconnect.wenzel-logistics.com')");
    $pdo->exec("INSERT INTO user_tenant_memberships VALUES(1,1,'active'),(4,1,'active'),(4,2,'active')");
    $pdo->exec("INSERT INTO tenant_workspace_releases VALUES(1,1)");
    $tenderScopes = array_keys(\App\Tenancy\TenantTenderPermissionCatalog::LABELS);
    foreach (array_merge(['customers','documents','offers','offers.delivery.reconcile'], $tenderScopes) as $scope) $pdo->prepare('INSERT INTO tenant_permission_scopes VALUES(1,?,1)')->execute([$scope]);
    $pdo->exec("INSERT INTO tenant_permission_scopes VALUES(2,'offers.delivery.reconcile',1),(3,'offers.delivery.reconcile',1)");
    $pdo->exec("INSERT INTO tenant_roles VALUES(10,1,'admin','Admin')");
    $pdo->exec("INSERT INTO tenant_role_permissions VALUES(1,10,'customers',3),(1,10,'offers',3),(1,10,'tenders',3)");
    $pdo->exec("INSERT INTO tenant_operation_primary VALUES(1,1)");
    $pdo->exec("INSERT INTO customers(id) VALUES(1),(2),(3)");
    $pdo->exec("INSERT INTO customer_tenant_relations(tenant_id,customer_id) VALUES(1,1),(1,2),(1,3)");
    $pdo->exec("INSERT INTO tenders VALUES(1,1),(2,1),(196,NULL)");
    $pdo->exec("INSERT INTO tenant_number_ranges VALUES(1,'offers'),(2,'offers')");

    // Migration 477: creates tables, takes over only the existing tender operation, repeatable.
    $migration = (string)file_get_contents(dirname(__DIR__).'/_database/migrations/477_tenant_area_releases.sql');
    foreach ([1,2] as $_) $pdo->exec($migration);
    $releases = $pdo->query('SELECT tenant_id,area,is_released FROM tenant_area_releases ORDER BY tenant_id,area')->fetchAll();
    areaAssert($releases === [['tenant_id'=>1,'area'=>'tenders','is_released'=>1]], 'Migration must release tenders only for the operating tenant: '.json_encode($releases));
    areaAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_area_release_audit WHERE action='migration'")->fetchColumn() === 1, 'Migration audit must be written once');
    areaThrows(static fn() => $pdo->exec("INSERT INTO tenant_area_releases(tenant_id,area) VALUES(2,'leads')"), PDOException::class, 'Unknown area must be rejected by schema');
    areaThrows(static fn() => $pdo->exec("INSERT INTO tenant_area_release_audit(tenant_id,area,actor_id,action,reason,after_json) VALUES(2,'offers',NULL,'release','x','{}')"), PDOException::class, 'Manual audit without actor must be rejected');

    // Production switches as read on 2026-11-02: tenders on; customers switch tested separately below.
    putenv('TENANT_TENDER_WORKFLOWS=1'); putenv('TENANT_CUSTOMER_READS'); putenv('TENANT_OFFER_READS');
    $service = new TenantAreaReleases($pdo);
    areaAssert(TenantAreaReleases::ready($pdo), 'Schema must be ready after migration');
    foreach ([2,3,4] as $actor) areaThrows(static fn() => $service->load($actor, 1), DomainException::class, 'Only active global sysadmin may load (actor '.$actor.')');

    // Wenzel: legacy owner, tenders released by migration; customers/offers implemented (Wenzel-Umschaltung 26.11.2026), data takeover still required.
    $w = $service->load(1, 1)['state'];
    areaAssert($w['workspace']['released'] && $w['workspace']['legacy_owner'], 'Wenzel workspace must be released legacy owner');
    areaAssert($w['areas']['tenders']['released'] && !$w['areas']['customers']['released'] && !$w['areas']['offers']['released'], 'Wenzel area state mismatch');
    areaAssert(!in_array('Mandantenweg für alle Funktionen umgesetzt', $w['areas']['offers']['missing'], true), 'Offers releasable for the legacy owner (Wenzel-Umschaltung W4/W9)');
    areaAssert(!in_array('Mandantenweg für alle Funktionen umgesetzt', $w['areas']['customers']['missing'], true), 'Customers releasable for the legacy owner (Wenzel-Umschaltung, Kundenansichten B-II-b)');
    areaAssert(in_array('Kundendaten freigeschaltet', $w['areas']['offers']['missing'], true), 'Offers must require customers');
    areaAssert($w['workspace']['block_blockers'] === ['zuerst Ausschreibungen sperren'], 'Workspace block must require released areas to be blocked first');

    // Global Mind: generic prerequisites, no tenant-specific code paths.
    $g = $service->load(1, 2)['state'];
    areaAssert(!$g['workspace']['released'] && !$g['workspace']['legacy_owner'] && $g['workspace']['missing'] === [], 'Global Mind workspace must be releasable');
    areaAssert(!in_array('Mandantenweg für alle Funktionen umgesetzt', $g['areas']['customers']['missing'], true), 'Customers implemented for further tenants (B-I)');
    areaAssert(in_array('Arbeitsbereich freigeschaltet', $g['areas']['tenders']['missing'], true), 'Tenders must require the workspace');
    $c = $service->load(1, 3)['state'];
    areaAssert($c['workspace']['missing'] === ['mindestens eine aktive Benutzerzuordnung'], 'WeCombi needs a member before release');

    // Reason validation, version conflict, non-sysadmin write, prerequisite refusal.
    areaThrows(static fn() => $service->change(1, 2, 'workspace', true, ' ab ', $g['version']), InvalidArgumentException::class, 'Short reason must be rejected');
    areaThrows(static fn() => $service->change(1, 2, 'workspace', true, 'Testbetrieb starten', 'stale'), PermissionConflict::class, 'Stale version must conflict');
    areaThrows(static fn() => $service->change(2, 2, 'workspace', true, 'Testbetrieb starten', $g['version']), DomainException::class, 'Admin without sysadmin must not write');
    areaThrows(static fn() => $service->change(1, 2, 'tenders', true, 'Testbetrieb starten', $g['version']), DomainException::class, 'Tenders without workspace must be refused');
    areaThrows(static fn() => $service->change(1, 2, 'unbekannt', true, 'Testbetrieb starten', $g['version']), InvalidArgumentException::class, 'Unknown area must be refused');
    // Leads (Nutzerauftrag 25.11.2026): eigener Fachbereich mit Voraussetzung Kundendaten und Notschalter TENANT_LEAD_WORKFLOWS.
    areaAssert(isset($g['areas']['leads']) && $g['areas']['leads']['label']==='Leads', 'Leads area listed');
    areaAssert(in_array('Kundendaten freigeschaltet', $g['areas']['leads']['missing'], true) && in_array('Globaler Schalter TENANT_LEAD_WORKFLOWS eingeschaltet', $g['areas']['leads']['missing'], true) && in_array('Rollen mit Lead-Rechten', $g['areas']['leads']['missing'], true), 'Leads prerequisites: '.json_encode($g['areas']['leads']['missing']));
    areaThrows(static fn() => $service->change(1, 2, 'leads', true, 'Testbetrieb starten', $g['version']), DomainException::class, 'Leads without prerequisites must be refused');

    // Emergency switch is a prerequisite: switched off it blocks the release even when all else is set.
    areaAssert(in_array('Globaler Schalter TENANT_CUSTOMER_READS eingeschaltet', $g['areas']['customers']['missing'], true), 'Customer switch must be a prerequisite');
    putenv('TENANT_TENDER_WORKFLOWS=0');
    areaAssert(in_array('Globaler Schalter TENANT_TENDER_WORKFLOWS eingeschaltet', $service->load(1, 2)['state']['areas']['tenders']['missing'], true), 'Tender switch off must block release');
    putenv('TENANT_TENDER_WORKFLOWS=1');
    $g = $service->load(1, 2)['state'];

    // Release workspace for tenant 2, then tenders are still missing scopes/roles (setup is a later step).
    $service->change(1, 2, 'workspace', true, 'Testbetrieb Global Mind starten', $g['version']);
    areaAssert((int)$pdo->query('SELECT access_enabled FROM app_tenants WHERE id=2')->fetchColumn() === 1 && (int)$pdo->query('SELECT is_ready FROM tenant_workspace_releases WHERE tenant_id=2')->fetchColumn() === 1, 'Workspace release must set both existing flags');
    $g = $service->load(1, 2)['state'];
    areaAssert($g['workspace']['released'] && in_array('Rollen mit Ausschreibungsrechten', $g['areas']['tenders']['missing'], true), 'Tenders need roles after workspace release');
    areaThrows(static fn() => $service->change(1, 2, 'workspace', true, 'Doppelt freischalten', $g['version']), PermissionConflict::class, 'Repeated release must conflict');

    // Provide generic tender prerequisites for tenant 2 and release tenders; then blocking order.
    foreach ($tenderScopes as $scope) $pdo->prepare('INSERT INTO tenant_permission_scopes VALUES(2,?,0)')->execute([$scope]);
    $pdo->exec("INSERT INTO tenant_roles VALUES(20,2,'admin','Admin')");
    $pdo->exec("INSERT INTO tenant_role_permissions VALUES(2,20,'tenders',3)");
    $g = $service->load(1, 2)['state'];
    areaAssert($g['areas']['tenders']['missing'] === [], 'Tenant 2 tenders must now be releasable: '.json_encode($g['areas']['tenders']['missing']));
    $service->change(1, 2, 'tenders', true, 'Ausschreibungen Global Mind starten', $g['version']);
    $g = $service->load(1, 2)['state'];
    areaThrows(static fn() => $service->change(1, 2, 'workspace', false, 'Arbeitsbereich sperren', $g['version']), DomainException::class, 'Workspace block must wait for released areas');
    $service->change(1, 2, 'tenders', false, 'Testbetrieb pausieren', $g['version']);
    $g = $service->load(1, 2)['state'];
    $service->change(1, 2, 'workspace', false, 'Testbetrieb beenden', $g['version']);
    areaAssert((int)$pdo->query('SELECT access_enabled FROM app_tenants WHERE id=2')->fetchColumn() === 0, 'Workspace block must reset access');
    areaAssert((int)$pdo->query('SELECT revision FROM tenant_area_releases WHERE tenant_id=2 AND area=\'tenders\'')->fetchColumn() === 2, 'Area revision must count changes');
    $history = $service->load(1, 2)['history'];
    areaAssert(array_column($history, 'action') === ['block','block','release','release'] && $history[0]['actor_name'] === 'Sysadmin Eins' && $history[0]['reason'] === 'Testbetrieb beenden', 'Audit history mismatch: '.json_encode($history));

    // Legacy owner data takeover prerequisites: tender without tenant blocks a tender re-release.
    $w = $service->load(1, 1)['state'];
    areaAssert(in_array('Bestandsausschreibungen zugeordnet (1 ohne Mandant)', array_column($w['areas']['tenders']['checks'], 0), true), 'Unassigned tender must be visible as legacy prerequisite');
    $service->change(1, 1, 'tenders', false, 'Prüfung Bestandsweg', $w['version']);
    $w = $service->load(1, 1)['state'];
    areaThrows(static fn() => $service->change(1, 1, 'tenders', true, 'Wieder freischalten', $w['version']), DomainException::class, 'Unassigned legacy tender must block release');
    $pdo->exec('UPDATE tenders SET tenant_id=1 WHERE id=196');
    $w = $service->load(1, 1)['state'];
    $service->change(1, 1, 'tenders', true, 'Wieder freischalten', $w['version']);
    $pdo->exec('DELETE FROM customer_tenant_relations WHERE customer_id=3');
    $w = $service->load(1, 1)['state'];
    areaAssert(in_array('Mandantenwerte der Bestandskunden vollständig übernommen (1 fehlend oder abweichend)', $w['areas']['customers']['missing'], true), 'Missing customer relation must block customers for legacy owner');
    // Production finding 2026-11-02: relation rows exist but only payment values were copied -> must not count as complete.
    $pdo->exec("INSERT INTO customer_tenant_relations(tenant_id,customer_id) VALUES(1,3)");
    $pdo->exec("UPDATE customers SET status='archived',payment_terms_days=30 WHERE id=1");
    $pdo->exec("UPDATE customer_tenant_relations SET payment_terms_days=30 WHERE customer_id=1");
    $w = $service->load(1, 1)['state'];
    areaAssert(in_array('Mandantenwerte der Bestandskunden vollständig übernommen (1 fehlend oder abweichend)', $w['areas']['customers']['missing'], true), 'Differing status must count as incomplete takeover');
    $pdo->exec("UPDATE customer_tenant_relations SET status='archived' WHERE customer_id=1");
    $w = $service->load(1, 1)['state'];
    areaAssert(!in_array('Mandantenwerte der Bestandskunden vollständig übernommen (1 fehlend oder abweichend)', $w['areas']['customers']['missing'], true), 'Equal values (NULL-safe) must count as complete');
    // Payment values are owned by the payment rollout (relation leads, customers column goes stale): not compared.
    $pdo->exec("UPDATE customer_tenant_relations SET payment_terms_days=45 WHERE customer_id=1");
    $w = $service->load(1, 1)['state'];
    areaAssert(in_array('Mandantenwerte der Bestandskunden vollständig übernommen (0 fehlend oder abweichend)', array_column($w['areas']['customers']['checks'], 0), true), 'Payment difference must not count as incomplete takeover');
    areaAssert($w['adoption'] === ['pending'=>0,'possible'=>false], 'Without active payment rollout no adoption is possible: '.json_encode($w['adoption']));

    // Sysadmin revoked between load and save: write must be refused inside the transaction.
    $w = $service->load(1, 1)['state'];
    $pdo->exec("UPDATE users SET status='disabled' WHERE id=1");
    areaThrows(static fn() => $service->change(1, 1, 'tenders', false, 'Nach Rollenentzug', $w['version']), DomainException::class, 'Disabled sysadmin must not write');
    areaAssert(!$pdo->inTransaction(), 'Refused write must roll back');
    $pdo->exec("UPDATE users SET status='active' WHERE id=1");

    // Migration 479 and generic base setup (decision B6) for tenant 3 (WeCombi), repeatable migration.
    foreach ([1,2] as $_) $pdo->exec((string)file_get_contents(dirname(__DIR__).'/_database/migrations/479_tenant_area_release_audit_setup.sql'));
    $setup = new App\Tenancy\TenantBaseSetup($pdo);
    $before = $setup->state(3);
    areaAssert(!$before['complete'] && $before['items'][0]['done'] === 0, 'WeCombi starts without base setup');
    $pdo->exec("INSERT INTO tenant_roles(tenant_id,code,name) VALUES(3,'viewer','Eigener Name')");
    $viewer = (int)$pdo->query("SELECT id FROM tenant_roles WHERE tenant_id=3 AND code='viewer'")->fetchColumn();
    $pdo->exec("INSERT INTO tenant_permission_scopes VALUES(3,'customers',0)");
    $pdo->exec("INSERT INTO tenant_role_permissions VALUES(3,$viewer,'customers',1)");
    $before = $setup->state(3);
    areaThrows(static fn() => $setup->apply(2, 3, 'Grundausstattung WeCombi', $before['version']), DomainException::class, 'Only sysadmin may run base setup');
    areaThrows(static fn() => $setup->apply(1, 3, 'Grundausstattung WeCombi', 'stale'), PermissionConflict::class, 'Stale setup version must conflict');
    $created = $setup->apply(1, 3, 'Grundausstattung WeCombi', $before['version']);
    areaAssert($created['roles'] === 4 && $setup->state(3)['complete'], 'Base setup must complete with four new roles: '.json_encode($created));
    areaAssert($pdo->query("SELECT name FROM tenant_roles WHERE id=$viewer")->fetchColumn() === 'Eigener Name' && (int)$pdo->query("SELECT access_level FROM tenant_role_permissions WHERE role_id=$viewer AND scope_code='customers'")->fetchColumn() === 1, 'Existing tenant values must stay unchanged');
    areaAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_permission_scopes WHERE tenant_id=3 AND is_enabled=1 AND (scope_code='customers' OR scope_code LIKE 'tenders%')")->fetchColumn() === 0 && (int)$pdo->query("SELECT is_enabled FROM tenant_action_policies WHERE tenant_id=3 AND scope_code='customers'")->fetchColumn() === 0, 'Scopes and policy must be created closed');
    areaAssert($pdo->query("SELECT COUNT(*) FROM user_tenant_memberships WHERE tenant_id=3")->fetchColumn() == 0 && $pdo->query("SELECT COUNT(*) FROM tenant_area_releases WHERE tenant_id=3")->fetchColumn() == 0, 'Setup must not assign users or release areas');
    areaThrows(static fn() => $setup->apply(1, 3, 'Zweites Mal', $setup->state(3)['version']), PermissionConflict::class, 'Complete setup must not run again');
    // Leads (Grundwert 25.11.2026): Bereich geschlossen angelegt, Rollenstufe wie Angebote (Leser 2, sonst 3).
    areaAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_permission_scopes WHERE tenant_id=3 AND scope_code='leads' AND is_enabled=0")->fetchColumn() === 1, 'Lead scope created closed');
    $leadLevels = $pdo->query("SELECT r.code,p.access_level FROM tenant_role_permissions p JOIN tenant_roles r ON r.id=p.role_id WHERE p.tenant_id=3 AND p.scope_code='leads' ORDER BY r.code")->fetchAll(PDO::FETCH_KEY_PAIR);
    areaAssert(array_map('intval',$leadLevels) === ['admin'=>3,'disponent'=>3,'sales_external'=>3,'sales_internal'=>3,'viewer'=>2], 'Lead role levels: '.json_encode($leadLevels));
    // Offers (2026-11-03): closed scope/policy, data tier, object scope (Kundenbetreuer/Leser all_read) and 39 actions per role as for the legacy owner.
    $offerScopes = $pdo->query("SELECT r.code,s.scope_mode FROM tenant_role_offer_scopes s JOIN tenant_roles r ON r.id=s.role_id WHERE s.tenant_id=3 ORDER BY r.code")->fetchAll(PDO::FETCH_KEY_PAIR);
    areaAssert($offerScopes === ['admin'=>'all_write','disponent'=>'all_write','sales_external'=>'all_read','sales_internal'=>'all_write','viewer'=>'all_read'], 'Offer object scopes: '.json_encode($offerScopes));
    // Price request and sales potential actions (own catalogs) are added by the base setup too; count the 39-action standard only.
    $offerCodes = implode(',', array_map(static fn(string $k): string => $pdo->quote('action.offers.'.$k), array_keys(\App\Tenancy\OfferActionCatalog::LABELS)));
    areaAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_role_action_permissions WHERE tenant_id=3 AND scope_code='offers' AND action_code IN ($offerCodes)")->fetchColumn() === 5 * count(\App\Tenancy\OfferActionCatalog::LABELS), 'All offer action values per role');
    areaAssert($pdo->query("SELECT CONCAT(s.is_enabled,p.is_enabled) FROM tenant_permission_scopes s JOIN tenant_action_policies p ON p.tenant_id=s.tenant_id AND p.scope_code=s.scope_code WHERE s.tenant_id=3 AND s.scope_code='offers'")->fetchColumn() === '00', 'Offer scope and policy created closed');
    areaAssert((int)$pdo->query("SELECT access_level FROM tenant_role_permissions p JOIN tenant_roles r ON r.id=p.role_id WHERE p.tenant_id=3 AND r.code='viewer' AND p.scope_code='offers'")->fetchColumn() === 2, 'Viewer offer data tier 2');
    areaAssert(in_array('setup', array_column($service->load(1, 3)['history'], 'action'), true), 'Setup must be audited');
    // Release opens the area scopes, block closes them; tender mail scopes stay untouched.
    $pdo->exec("INSERT INTO user_tenant_memberships VALUES(4,3,'active')");
    $pdo->exec("UPDATE tenant_permission_scopes SET is_enabled=1 WHERE tenant_id=3 AND scope_code='tenders.delivery'");
    $c = $service->load(1, 3)['state']; $service->change(1, 3, 'workspace', true, 'Arbeitsbereich WeCombi', $c['version']);
    $c = $service->load(1, 3)['state']; $service->change(1, 3, 'tenders', true, 'Ausschreibungen WeCombi', $c['version']);
    $enabled = $pdo->query("SELECT scope_code FROM tenant_permission_scopes WHERE tenant_id=3 AND is_enabled=1 ORDER BY scope_code")->fetchAll(PDO::FETCH_COLUMN);
    areaAssert(!in_array('customers', $enabled, true) && in_array('tenders', $enabled, true) && in_array('tenders.delivery', $enabled, true) && !in_array('tenders.delivery.reconcile', $enabled, true), 'Tender release must open tender scopes only: '.json_encode($enabled));
    $c = $service->load(1, 3)['state']; $service->change(1, 3, 'tenders', false, 'Ausschreibungen pausieren', $c['version']);
    $enabled = $pdo->query("SELECT scope_code FROM tenant_permission_scopes WHERE tenant_id=3 AND is_enabled=1 AND (scope_code='customers' OR scope_code LIKE 'tenders%')")->fetchAll(PDO::FETCH_COLUMN);
    areaAssert($enabled === ['tenders.delivery'], 'Block must close tender scopes but keep the mail activation: '.json_encode($enabled));
    areaAssert(in_array('Grundausstattung vollständig', array_column($service->load(1, 2)['state']['areas']['customers']['checks'], 0), true), 'Customers must require base setup');

    // B-II-a adoption (decision B9): migration 481 repeatable, legacy owner only, sysadmin in transaction, audited, repeatable.
    foreach ([1,2] as $_) $pdo->exec((string)file_get_contents(dirname(__DIR__).'/_database/migrations/481_tenant_area_release_audit_adopt.sql'));
    $pdo->exec("CREATE TABLE tenant_customer_payment_rollout(id TINYINT UNSIGNED PRIMARY KEY,enabled TINYINT UNSIGNED NOT NULL DEFAULT 0)");
    $pdo->exec("INSERT INTO tenant_customer_payment_rollout VALUES(1,1)");
    \App\Core\DatabaseSchema::forget($pdo);
    $pdo->exec("UPDATE customers SET status='blocked',internal_note='Notiz ä' WHERE id=2");
    $pdo->exec("DELETE FROM customer_tenant_relations WHERE customer_id=3");
    $w = $service->load(1, 1)['state'];
    areaAssert($w['adoption'] === ['pending'=>2,'possible'=>true], 'Two customers pending: '.json_encode($w['adoption']));
    areaThrows(static fn() => $service->adopt(2, 1, 'Bestandswerte übernehmen', $w['version']), DomainException::class, 'Only sysadmin may adopt');
    areaThrows(static fn() => $service->adopt(1, 1, 'Bestandswerte übernehmen', 'stale'), PermissionConflict::class, 'Stale adoption must conflict');
    areaThrows(static fn() => $service->adopt(1, 1, 'ab', $w['version']), InvalidArgumentException::class, 'Adoption needs a reason');
    areaThrows(static fn() => $service->adopt(1, 2, 'Bestandswerte übernehmen', $service->load(1, 2)['state']['version']), DomainException::class, 'Further tenants have no legacy values');
    areaAssert($service->adopt(1, 1, 'Bestandswerte übernehmen', $w['version']) === 2, 'Adoption must copy the two pending customers');
    $rows = $pdo->query('SELECT customer_id,status,internal_note,payment_terms_days FROM customer_tenant_relations WHERE tenant_id=1 AND customer_id IN (1,2,3) ORDER BY customer_id')->fetchAll();
    areaAssert($rows === [['customer_id'=>1,'status'=>'archived','internal_note'=>null,'payment_terms_days'=>45],['customer_id'=>2,'status'=>'blocked','internal_note'=>'Notiz ä','payment_terms_days'=>null],['customer_id'=>3,'status'=>null,'internal_note'=>null,'payment_terms_days'=>null]], 'Adopted values mismatch (payment untouched): '.json_encode($rows));
    $w = $service->load(1, 1)['state'];
    areaAssert($w['adoption']['pending'] === 0 && in_array('adopt', array_column($service->load(1, 1)['history'], 'action'), true), 'Adoption must complete and be audited');
    areaThrows(static fn() => $service->adopt(1, 1, 'Zweites Mal', $w['version']), PermissionConflict::class, 'Complete adoption must not run again');
    areaAssert(!in_array('Mandantenweg für alle Funktionen umgesetzt', $w['areas']['customers']['missing'], true), 'Customers implemented for the legacy owner after B-II-b');

    // Performance: fixed number of statements for one page load, independent of data volume.
    $pdo->statements = 0; $service->load(1, 1); $small = $pdo->statements;
    $pdo->exec('INSERT INTO customers(id) SELECT seq+100 FROM seq_1_to_2000');
    $pdo->exec('INSERT INTO customer_tenant_relations(tenant_id,customer_id) SELECT 1,seq+100 FROM seq_1_to_2000');
    areaAssert(\App\Tenancy\TenantLegacyCustomerMirror::pending($pdo, 1) === 0, 'Bulk rows equal');
    $pdo->exec('INSERT INTO tenders SELECT seq+1000,1 FROM seq_1_to_2000');
    $pdo->statements = 0; $service->load(1, 1); $large = $pdo->statements;
    $pdo->statements = 0; $service->load(1, 2); $other = $pdo->statements;
    areaAssert($small === $large, 'Statement count must not grow with data volume: '.$small.' -> '.$large);
    echo "PASS: migration 477 takeover/idempotence/constraints; sysadmin-only read/write incl. revocation in transaction; generic prerequisites and dependency order for tenants 1-3; legacy-owner takeover checks; audit history; statements per load legacy owner {$small} -> {$large} with +2000 customers/tenders, other tenant {$other} (uncached schema checks on plain PDO).\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
