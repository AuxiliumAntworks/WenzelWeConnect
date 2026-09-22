<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use App\Core\DatabaseSchema as Schema;
use App\Services\SettingsReader as Settings;
use App\Services\AdminFilterMemoryService as Filters;
use App\Services\PaginationService as Pages;
function infrastructureCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
$a = new PDO('sqlite::memory:'); $b = new PDO('sqlite::memory:');
foreach ([$a,$b] as $pdo) { $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $pdo->exec('CREATE TABLE offer_settings(setting_key TEXT PRIMARY KEY, setting_value TEXT, is_active INTEGER)'); }
$a->exec("INSERT INTO offer_settings VALUES('title','Österreich',1),('empty','',1),('inactive','hidden',0)");
$b->exec("INSERT INTO offer_settings VALUES('title','Deutschland',1)");
infrastructureCheck(Settings::offer($a,'title') === 'Österreich' && Settings::offer($b,'title') === 'Deutschland', 'Settings isolated per PDO');
foreach (['missing','empty','inactive'] as $key) { infrastructureCheck(Settings::offer($a,$key,'fallback') === 'fallback', 'Missing/empty/inactive fallback: '.$key); }
infrastructureCheck(Settings::offer(null,'title','offline') === 'offline', 'Unavailable database uses default');
infrastructureCheck(Settings::design($a,'title','design') === 'design', 'Separate design table');
$a->exec('CREATE TABLE isolated(id INTEGER, name TEXT)');
infrastructureCheck(Schema::cachedTableExists($a,'isolated') && !Schema::cachedTableExists($b,'isolated'), 'Metadata isolated per PDO');
infrastructureCheck(isset(Schema::cachedColumns($a,'isolated')['name']) && Schema::cachedColumns($b,'isolated') === [], 'Column caches isolated');
$a->exec('ALTER TABLE isolated ADD COLUMN updated TEXT');
infrastructureCheck(isset(Schema::cachedColumns($a,'isolated',true)['updated']), 'Explicit column refresh');
$session = [];
Filters::resolve(['scope'=>'mine','q'=>'Müller','page'=>'2'], $session, 'GET', '/system/offers');
Filters::resolve(['scope'=>'all','q'=>'Andere'], $session, 'GET', '/system/offers');
$r = Filters::resolve(['scope'=>'mine'], $session, 'GET', '/system/offers');
infrastructureCheck(($r['status'] ?? 0) === 303 && str_contains($r['location'],'M%C3%BCller') && !str_contains($r['location'],'Andere'), 'Offer scopes retain independent filters');
$r = Filters::resolve(['scope'=>'mine','_filter_reset'=>'1'], $session, 'GET', '/system/offers');
infrastructureCheck($r['location'] === '/system/offers?scope=mine' && isset($session['admin_filter_memory']['/system/offers|scope=all']), 'Reset only selected scope');
$r = Filters::resolve(['q'=>'Test','_filter_state_only'=>'1'], $session, 'GET', '/system/customers');
infrastructureCheck($r === ['status'=>204], 'Background persistence has no page response');
infrastructureCheck(Filters::resolve(['q'=>'Changed'], $session, 'POST', '/system/customers') === [], 'POST does not mutate filter state');
$url = Filters::returnUrl($session,'https://external.invalid/system/customers?q=bad',['/system/customers'],'/system/customers');
infrastructureCheck($url === '/system/customers?q=Test', 'External return URL rejected and stored filter used');
infrastructureCheck(Filters::sanitize([['nested'],' x ','']) === [1=>'x'], 'Nested and empty filters removed');
$page = Pages::state(['page'=>99,'per_page'=>25], 51);
infrastructureCheck($page['page'] === 3 && $page['offset'] === 50, 'Page clamped to last result');
infrastructureCheck(Pages::url('/system/customers?old=1',['q'=>'Müller','page'=>2],['page'=>null]) === '/system/customers?q=M%C3%BCller', 'Query URLs retain Unicode and remove requested values');
echo "Shared infrastructure services tests passed.\n";
