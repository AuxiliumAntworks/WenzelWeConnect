<?php
declare(strict_types=1);

namespace App\Services {
    final class VatRegistryService {
        public static array $calls = [];
        public static function check(\PDO $pdo, string $uid, string $country): array {
            self::$calls[] = $uid;
            return ['ok'=>true,'valid'=>true,'uid'=>$uid,'name'=>'Test GmbH','address'=>'Straße 1, 8010 Graz','message'=>'Testregister','company_data_available'=>true];
        }
    }
    final class VatCheckStore {
        public static array $calls = [];
        public static function store(mixed ...$args): void { self::$calls[] = $args[2]; }
    }
}
namespace {
    require __DIR__.'/support/mail_calendar_customer_bootstrap.php';
    use App\Services\{MonthlyVatCustomerPolicyService as Customers, MonthlyVatCountryPolicyService as Countries, MonthlyVatCheckService as Runs, VatRegistryService as Registry, OfferSettingStore as Settings};

    $pdo = packageFixture();
    preg_match_all('/CREATE TABLE IF NOT EXISTS monthly_vat_check_.*?;/s', (string)file_get_contents(__DIR__.'/../_database/migrations/173_monthly_vat_check_reports.sql'), $tables);
    foreach ($tables[0] as $sql) $pdo->exec($sql);
    $pdo->exec('DELETE FROM customers');
    $insert = $pdo->prepare("INSERT INTO customers (id,name,status,uid_number,country_code) VALUES (?,'Test GmbH',?,?,?)");
    foreach ([[1,'active','ATU12345678','AT'],[2,'inactive','ATU12345679','AT'],[3,'blocked','ATU12345680','AT'],[4,'archived','ATU12345681','AT'],[5,null,'ATU12345682','AT'],[6,'active','DE136695976','DE'],[7,'active',' ','AT'],[8,'active','ATU12345683','AT']] as $row) $insert->execute($row);

    mailSame(false, Customers::activeOnly($pdo), 'Missing setting preserves existing selection.');
    mailSame(7, Countries::candidateCount($pdo), 'Default includes every status with a UID.');
    mailSame(null, Customers::fromInput([]), 'Older open forms preserve the stored setting.');
    mailSame(false, Customers::fromInput(['vat_customer_policy_present'=>'1']), 'Unchecked checkbox can disable the option.');
    mailSame(true, Customers::fromInput(['vat_customer_policy_present'=>'1','vat_active_only'=>'1']), 'Checked input enables the option.');
    mailThrows(fn()=>Customers::fromInput(['vat_customer_policy_present'=>'1','vat_active_only'=>['1']]), 'Ungültige Auswahl');
    mailThrows(fn()=>Customers::fromInput(['vat_customer_policy_present'=>'1','vat_active_only'=>'yes']), 'Ungültige Auswahl');
    Customers::save($pdo, true);
    mailSame(true, Customers::activeOnly($pdo), 'Setting saved and read.');
    mailSame(3, Countries::candidateCount($pdo), 'Only active companies with a UID count.');
    $data = Countries::pageData($pdo);
    mailSame(2, $data['counts']['AT'], 'Country display counts eligible active companies.');
    mailSame(1, $data['counts']['DE'], 'Other countries retain eligible counts.');
    Countries::save($pdo, ['DE']);
    $runId = Runs::startManualRun($pdo)['run_id'];
    mailSame(2, Runs::progress($pdo, $runId)['total'], 'Country and customer filters combine.');
    Runs::processBatch($pdo, $runId, 1);
    mailSame(['ATU12345678'], Registry::$calls, 'Only first active customer reaches registry.');
    Customers::save($pdo, false);
    mailSame(6, Runs::progress($pdo, $runId)['total'], 'Disabling affects remaining candidates of a running check.');
    Customers::save($pdo, true);
    mailSame(2, Runs::progress($pdo, $runId)['total'], 'Re-enabling is read without stale configuration cache.');
    $pdo->exec("UPDATE customers SET status='inactive' WHERE id=8");
    $result = Runs::processBatch($pdo, $runId, 5);
    mailSame(true, $result['done'], 'Deactivated pending company no longer blocks completion.');
    mailSame(1, $result['total'], 'Total is previous results plus eligible pending work.');
    mailSame([1], App\Services\VatCheckStore::$calls, 'Excluded companies receive no new latest result.');
    mailSame(1, (int)$pdo->query('SELECT COUNT(*) FROM monthly_vat_check_rows')->fetchColumn(), 'No artificial failure records for skipped customers.');

    Customers::save($pdo, false);
    $allId = Runs::startManualRun($pdo)['run_id'];
    do { $all = Runs::processBatch($pdo, $allId, 5); } while (!$all['done']);
    mailSame(6, $all['checked'], 'Inactive, blocked, archived and unknown statuses are included when disabled.');
    $historicCount = (int)$pdo->query('SELECT COUNT(*) FROM monthly_vat_check_rows')->fetchColumn();
    Customers::save($pdo, true);
    mailSame(6, Runs::progress($pdo, $allId)['total'], 'Finished report totals remain intact.');
    mailSame($historicCount, (int)$pdo->query('SELECT COUNT(*) FROM monthly_vat_check_rows')->fetchColumn(), 'Enabling never deletes historical results.');

    // A company deactivated after a failed request must not get a technical retry.
    $retryId = Runs::startManualRun($pdo)['run_id'];
    $pdo->prepare("INSERT INTO monthly_vat_check_rows (run_id,customer_id,customer_name,uid_input,check_status,checked_at,created_at,raw_json) VALUES (?,1,'Test GmbH','ATU12345678','unavailable',NOW(),NOW(),'{}')")->execute([$retryId]);
    $pdo->exec("UPDATE customers SET status='inactive' WHERE id=1");
    $beforeCalls = count(Registry::$calls);
    Runs::processBatch($pdo, $retryId, 5);
    mailSame($beforeCalls, count(Registry::$calls), 'Inactive technical failures are not retried.');
    mailSame('unavailable', $pdo->query('SELECT check_status FROM monthly_vat_check_rows WHERE run_id='.$retryId)->fetchColumn(), 'Existing failed result remains visible.');
    $emptyId = Runs::startManualRun($pdo)['run_id'];
    $empty = Runs::processBatch($pdo, $emptyId, 1);
    mailSame(true, $empty['done'], 'Empty selection finishes.');
    mailSame(0, $empty['total'], 'Empty selection has zero total.');
    mailSame($beforeCalls, count(Registry::$calls), 'Empty selection makes no registry call.');

    // Both legacy cron and country-plan scheduling use the same selection.
    Settings::save($pdo, 'monthly_vat_check_enabled', '1');
    Settings::save($pdo, 'monthly_vat_check_day', '1');
    Runs::run($pdo, 'cron', 0, true);
    mailSame($beforeCalls, count(Registry::$calls), 'Legacy cron does not check inactive companies.');
    preg_match_all('/ADD COLUMN ([^,;]+)/', (string)file_get_contents(__DIR__.'/../_database/migrations/330_monthly_vat_country_scopes.sql'), $columns);
    foreach ($columns[1] as $column) $pdo->exec('ALTER TABLE monthly_vat_check_runs ADD COLUMN '.trim($column));
    $pdo->exec("UPDATE customers SET status='active' WHERE id=8");
    $scheduled = Runs::startScheduledRun($pdo, 'at');
    mailSame(1, Runs::progress($pdo, $scheduled)['total'], 'Scheduled country plan counts only active companies.');
    Runs::processBatch($pdo, $scheduled, 5);
    mailSame($beforeCalls + 1, count(Registry::$calls), 'Scheduled plan checks exactly one active company.');
    mailSame('ATU12345683', Registry::$calls[array_key_last(Registry::$calls)], 'Correct active company selected by plan.');

    foreach ([false,true] as $vatActiveOnly) {
        ob_start(); require __DIR__.'/../app/Views/system/monthly-vat-customer-policy.php'; $html = ob_get_clean();
        $document = new DOMDocument(); @$document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        $xpath = new DOMXPath($document);
        mailSame($vatActiveOnly ? 1 : 0, $xpath->query('//input[@name="vat_active_only"][@checked]')->length, 'Form reflects saved choice.');
        mailSame(1, $xpath->query('//input[@name="vat_customer_policy_present"]')->length, 'Unchecked form still submits its presence.');
        mailCheck(str_contains($html,'Nur aktive Unternehmen prüfen'), 'Unicode label rendered.');
    }
    $otherPdo = packageFixture();
    mailSame(false, Customers::activeOnly($otherPdo), 'Settings do not leak between connections.');
    $pdo->prepare('UPDATE offer_settings SET setting_value=? WHERE setting_key=?')->execute(['broken', Customers::SETTING]);
    mailThrows(fn()=>Customers::activeOnly($pdo), 'Ungültige Einstellung');
    $pdo->exec('DROP TABLE offer_settings');
    mailThrows(fn()=>Customers::activeOnly($pdo), 'no such table');
    echo "monthly VAT active-only tests passed\n";
}
