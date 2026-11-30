<?php
// Paket C-II-d, D8 (12.11.2026): "Kundenbetreuer übernehmen" per tenant. Runs inside tenant_offer_workflow_mariadb_test.php
// (isolated synthetic database). Tenants: $w = legacy owner (Wenzel), $g = further tenant.
$sd = static function(bool $ok, string $message): void { if (!$ok) throw new RuntimeException('sales defaults: '.$message); };
$pdo->exec('ALTER TABLE wenzel_contacts ADD is_sales TINYINT NOT NULL DEFAULT 0');
$pdo->exec('INSERT INTO wenzel_contacts(id,is_active,is_sales) VALUES(13,1,1),(14,0,1)');
$pdo->exec('UPDATE wenzel_contacts SET is_sales=1 WHERE id IN (11,12)');
$pdo->exec("INSERT INTO tenant_internal_contacts VALUES($g,13),($g,14)");
$pdo->exec('CREATE TABLE IF NOT EXISTS offer_contact_assignments(id INT AUTO_INCREMENT PRIMARY KEY,offer_id INT,contact_id INT,assignment_role VARCHAR(40),show_on_pdf INT,show_on_offer INT,sort_order INT,created_at DATETIME NULL)');
$pdo->exec('ALTER TABLE customers ADD default_sales_contact_id INT UNSIGNED NULL');
$pdo->exec('ALTER TABLE customer_tenant_relations ADD default_sales_contact_id INT UNSIGNED NULL');
$pdo->exec("CREATE TABLE IF NOT EXISTS audit_logs(id INT AUTO_INCREMENT PRIMARY KEY,user_id INT NULL,event_type VARCHAR(100),entity_type VARCHAR(100) NULL,entity_id VARCHAR(100) NULL,ip_address VARCHAR(64) NULL,user_agent TEXT NULL,message TEXT NULL,new_data TEXT NULL,created_at DATETIME NULL)");
// Master data: Wenzel value 11 on the customer; Global Mind relation value 13; customer 1 also related to $g with no value.
$pdo->exec('UPDATE customers SET default_sales_contact_id=CASE id WHEN 1 THEN 11 WHEN 2 THEN 11 ELSE NULL END');
$pdo->exec("UPDATE customer_tenant_relations SET default_sales_contact_id=13 WHERE tenant_id=$g AND customer_id=2");
// GM-5 (28.11.2026): Wenzel reads its customer relation, which mirrors the customers column live (TenantLegacyCustomerMirror).
$pdo->exec("INSERT INTO customer_tenant_relations(tenant_id,customer_id,default_sales_contact_id) VALUES($w,1,11),($w,2,11) ON DUPLICATE KEY UPDATE default_sales_contact_id=VALUES(default_sales_contact_id)");
$sd((int)$pdo->query("SELECT COUNT(*) FROM customer_tenant_relations WHERE tenant_id=$w AND customer_id IN (1,2)")->fetchColumn() === 2, 'fixture: Wenzel relations exist');
// Offer 3 (Wenzel) already has an active sales contact; offer 7 (Global Mind) gets an inactive one only.
$pdo->exec("INSERT INTO offers (id,customer_id,offer_number,title,status,hidden_at,tenant_id) VALUES (7,2,'G-SECOND','Second','draft',NULL,$g),(8,2,'G-THIRD','Third','draft',NULL,$g)");
$pdo->exec("INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role) VALUES(3,12,'sales'),(7,14,'sales')");
$pdo->exec("INSERT INTO tenant_role_action_permissions VALUES ($w,1,'offers','action.offers.sales_defaults.apply',1)");
$state = static fn(): array => $pdo->query('SELECT offer_id,contact_id FROM offer_contact_assignments WHERE assignment_role="sales" ORDER BY offer_id,contact_id')->fetchAll(PDO::FETCH_NUM);
$audit = static fn(int $tenant): int => (int)$pdo->query('SELECT COUNT(*) FROM tenant_offer_workflow_audit WHERE action_code="sales_defaults" AND tenant_id='.$tenant)->fetchColumn();
$service = new App\Tenancy\TenantOfferSalesDefaults($pdo);

// 1. Without the action right nothing is written.
$before = $state();
$denied = false;
try { $service->apply(2, $w); } catch (DomainException) { $denied = true; }
$sd($denied && $state() === $before && $audit($w) === 0, 'user without action right must be rejected without writes');
$denied = false;
try { $service->apply(1, $g); } catch (DomainException) { $denied = true; }
$sd($denied && $state() === $before, 'Global Mind without action right must be rejected');

// 2. Legacy owner, user 1 with object scope "own": only offers 1 and 2; offer 3 keeps its contact; Global Mind untouched.
//    The former customers column is not read any more (set to a different value during the run).
$pdo->exec('UPDATE customers SET default_sales_contact_id=12 WHERE id IN (1,2)');
$result = $service->apply(1, $w);
$pdo->exec('UPDATE customers SET default_sales_contact_id=11 WHERE id IN (1,2)');
$sd($result === ['missing'=>2, 'assigned'=>2, 'without_default'=>0], 'legacy owner result '.json_encode($result));
$sd($state() === [[1,11],[2,11],[3,12],[7,14]], 'legacy owner writes only its in-scope offers: '.json_encode($state()));
$sd($audit($w) === 2 && $audit($g) === 0, 'one atomic workflow audit row per assigned offer');

// 3. Further tenant with write level and action right: relation value 13; offer 7 has only an inactive contact.
$pdo->exec("UPDATE tenant_role_permissions SET access_level=3 WHERE tenant_id=$g AND role_id=3");
$pdo->exec("INSERT INTO tenant_role_offer_scopes VALUES ($g,3,'all_write',1)");
$pdo->exec("INSERT INTO tenant_role_action_permissions VALUES ($g,3,'offers','action.offers.view',1),($g,3,'offers','action.offers.sales_defaults.apply',1)");
$result = $service->apply(1, $g);
$sd($result['assigned'] === 3 && $result['without_default'] === 0, 'Global Mind result '.json_encode($result));
$sd($state() === [[1,11],[2,11],[3,12],[4,13],[7,13],[7,14],[8,13]], 'Global Mind uses its relation value, never the Wenzel value: '.json_encode($state()));
$sd($audit($g) === 3 && $audit($w) === 2, 'Global Mind audit rows');
$again = $service->apply(1, $g);
$sd($again === ['missing'=>0, 'assigned'=>0, 'without_default'=>0], 'repeat run is idempotent');

// 4. A relation value that is not released for the tenant counts as "without default".
$pdo->exec("INSERT INTO offers (id,customer_id,offer_number,title,status,hidden_at,tenant_id) VALUES (9,2,'G-FOURTH','Fourth','draft',NULL,$g)");
$pdo->exec("UPDATE customer_tenant_relations SET default_sales_contact_id=11 WHERE tenant_id=$g AND customer_id=2");
$result = $service->apply(1, $g);
$sd($result === ['missing'=>1, 'assigned'=>0, 'without_default'=>1], 'contact of another tenant is not assigned: '.json_encode($result));

// 5. Global Sysadmin without membership: full access in the tenant (rule "Globale Sysadmin-Berechtigung").
$pdo->exec("UPDATE customer_tenant_relations SET default_sales_contact_id=13 WHERE tenant_id=$g AND customer_id=2");
$pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin');INSERT INTO user_roles VALUES(3,90)");
$result = $service->apply(3, $g);
$sd($result['assigned'] === 1, 'sysadmin without membership: '.json_encode($result));

// 6. Locked account: rejected even with the role in place.
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");
$pdo->exec("INSERT INTO offers (id,customer_id,offer_number,title,status,hidden_at,tenant_id) VALUES (10,2,'G-FIFTH','Fifth','draft',NULL,$g)");
$denied = false;
try { $service->apply(1, $g); } catch (DomainException) { $denied = true; }
$sd($denied, 'locked account must be rejected');
$pdo->exec("UPDATE users SET status='active' WHERE id=1");

// 7. Previous path (offer mode off) limited to the legacy owner: offer 10 of Global Mind stays without contact.
$pdo->exec("INSERT INTO offers (id,customer_id,offer_number,title,status,hidden_at,tenant_id) VALUES (11,1,'W-NEW','New','draft',NULL,$w)");
$legacy = (new App\Services\OfferSalesAssignmentService())->assignCustomerDefaultsToOffersWithoutSales($pdo, $w);
$assignedOffers = array_column($state(), 0);
$sd(in_array(11, $assignedOffers, true) && !in_array(10, $assignedOffers, true), 'previous path assigns only legacy owner offers: '.json_encode($legacy));
echo "tenant_offer_sales_defaults_mariadb_test: OK\n";
