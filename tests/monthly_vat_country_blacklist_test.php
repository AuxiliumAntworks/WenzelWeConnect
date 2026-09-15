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
    use App\Services\MonthlyVatCountryPolicyService as Policy;
    use App\Services\MonthlyVatCheckService as Runs;
    use App\Services\VatRegistryService as Registry;

    $pdo = packageFixture();
    $sql = file_get_contents(__DIR__.'/../_database/migrations/173_monthly_vat_check_reports.sql');
    preg_match_all('/CREATE TABLE IF NOT EXISTS monthly_vat_check_.*?;/s', $sql, $matches);
    foreach ($matches[0] as $statement) { $pdo->exec($statement); }
    $pdo->exec('DELETE FROM customers');
    $insert = $pdo->prepare("INSERT INTO customers (id,name,uid_number,country_code) VALUES (?, 'Test GmbH', ?, ?)");
    foreach ([[1,'gb 123456789','AT'],[2,'DE136695976','GB'],[3,'CHE123456789','DE'],[4,'EL123456789','AT'],[5,'123456789','GB'],[6,'UK123456789','AT'],[7,'XI123456789','GB']] as $row) { $insert->execute($row); }
    mailSame([], Policy::excluded($pdo), 'Missing setting preserves previous behavior');
    mailSame(7, Policy::candidateCount($pdo), 'Default includes all countries');
    Policy::save($pdo, ['gb','CH','UK','GB']);
    mailSame(['CH','GB'], Policy::excluded($pdo), 'Aliases, case and duplicates normalized');
    mailSame(['GR'], Policy::normalize(['EL','GR']), 'Greek aliases share the same exclusion');
    mailThrows(static fn()=>Policy::normalize('GB'), 'Liste');
    mailThrows(static fn()=>Policy::normalize([['GB']]), 'Ungültiger');
    mailThrows(static fn()=>Policy::normalize(['<script>']), 'Länderkennzeichen');
    mailSame(3, Policy::candidateCount($pdo), 'UID prefix wins over company country; numeric UID uses fallback');
    $ui = Policy::pageData($pdo);
    mailSame(3, $ui['counts']['GB'], 'Country counts include normalized prefixes and fallback');
    mailCheck(isset($ui['options']['XI']), 'Northern Ireland independently selectable');
    mailCheck(in_array('GR',$ui['eu'],true) && !in_array('GB',$ui['eu'],true) && !in_array('XI',$ui['eu'],true), 'EU quick selection is distinct from VIES territory support');

    $runId = Runs::startManualRun($pdo)['run_id'];
    mailSame(3, Runs::progress($pdo,$runId)['total'], 'Excluded companies are not pending checks');
    Runs::processBatch($pdo,$runId,1);
    mailSame(['DE136695976'], Registry::$calls, 'Batch skips excluded customers before registry access');
    Policy::save($pdo,['GB','CH','DE']);
    mailSame(3, Runs::progress($pdo,$runId)['total'], 'Historical result plus eligible pending candidates');
    Runs::processBatch($pdo,$runId,5);
    mailSame(['DE136695976','EL123456789','XI123456789'], Registry::$calls, 'Remaining allowed countries checked exactly once');
    mailSame(100, Runs::progress($pdo,$runId)['percent'], 'Finished progress is correct');
    mailSame(3, (int)$pdo->query('SELECT COUNT(*) FROM monthly_vat_check_rows')->fetchColumn(), 'No fabricated invalid or unsupported records for excluded customers');
    mailSame([2,4,7], App\Services\VatCheckStore::$calls, 'Excluded customers do not receive a new latest check');

    Policy::save($pdo,['GB','CH','DE','GR','XI']);
    $emptyId = Runs::startManualRun($pdo)['run_id'];
    $result = Runs::processBatch($pdo,$emptyId,1);
    mailSame(true,$result['done'],'All excluded completes immediately');
    mailSame(0,$result['total'],'No false remaining work');
    mailSame(3,count(Registry::$calls),'Empty run makes no registry request');

    // A technical failure from an earlier policy must not retry a now excluded country.
    $retryId = Runs::startManualRun($pdo)['run_id'];
    $pdo->prepare("INSERT INTO monthly_vat_check_rows (run_id,customer_id,customer_name,uid_input,check_status,checked_at,created_at,raw_json) VALUES (?,1,'Test GmbH','GB123456789','unavailable',NOW(),NOW(),'{}')")->execute([$retryId]);
    Runs::processBatch($pdo,$retryId,1);
    mailSame(3,count(Registry::$calls),'Excluded technical failure does not reach the registry again');
    mailSame('unavailable',$pdo->query('SELECT check_status FROM monthly_vat_check_rows WHERE run_id='.$retryId)->fetchColumn(),'Historical result retained');
    mailSame(100,Runs::progress($pdo,$retryId)['percent'],'Historic excluded result counted once');
    App\Services\OfferSettingStore::save($pdo,'monthly_vat_check_enabled','1');
    App\Services\OfferSettingStore::save($pdo,'monthly_vat_check_day','1');
    $cron = Runs::run($pdo,'cron',0,true);
    mailSame(0,$cron['processed_now'],'Cron respects the same exclusions');
    mailSame(3,count(Registry::$calls),'Cron with only excluded customers sends no requests');
    Policy::save($pdo,['GB']);
    for ($id=1000;$id<1250;$id++) { $insert->execute([$id,'GB123456789','GB']); }
    $insert->execute([1250,'DE136695976','DE']);
    $candidate=Policy::firstAllowed($pdo,'SELECT id,uid_number,country_code FROM customers WHERE id>=:start ORDER BY id',[':start'=>1000]);
    mailSame(1250,(int)$candidate['id'],'Candidate lookup crosses bounded pages of excluded customers');
    $pdo->prepare('UPDATE offer_settings SET setting_value=? WHERE setting_key=?')->execute(['broken',Policy::SETTING]);
    mailThrows(static fn()=>Policy::excluded($pdo), 'Syntax error');
    echo "monthly VAT country blacklist tests passed\n";
}
