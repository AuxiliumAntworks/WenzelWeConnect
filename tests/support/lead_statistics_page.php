<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';

function page_back_action(string $href, string $label='Zurück'): void {
    $GLOBALS['statistics_back']=\App\Admin\Ui::button($label,$href,'secondary','arrow-left',['class'=>'wc-page-header__back']);
}
function page_start(string $title, string $subtitle=''): void {
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    foreach (['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $asset) echo '<link rel="stylesheet" href="/'.$asset.'">';
    echo '</head><body class="wc-design-system"><main class="uk-container w-container"><header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="wc-page-header__kicker">Leads</div><h1 class="wc-page-header__title">'.e($title).'</h1><p class="wc-page-header__subtitle">'.e($subtitle).'</p></div><div class="wc-page-header__actions">'.$GLOBALS['statistics_back'].'</div></header>';
}
function page_end(): void { echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/assets/admin/row-link.js"></script></body></html>'; }
$scenario=$argv[1]??$_GET['scenario']??'populated';
$tenant=$scenario==='tenant'||isset($_GET['tenant'])?7:null;
$filters=['from'=>'2026-09-01','to'=>'2026-09-30'];
$error='';
$report=['period'=>$filters,'total'=>7,'types'=>['phone'=>4,'appointment'=>2,'mail'=>0,'request'=>0,'comment'=>0,'introduction'=>0,'offer_sent'=>1],'employees'=>[
    ['id'=>1,'name'=>'Mustermitarbeiterin mit einem sehr langen Doppelnamen <script>unerlaubt</script>','total'=>5,'types'=>['phone'=>4,'offer_sent'=>1]],
    ['id'=>0,'name'=>'Nicht zugewiesen','total'=>2,'types'=>['appointment'=>2]],
]];
if ($scenario==='dense') {
    $report['employees']=[];
    for ($i=1;$i<=8;$i++) $report['employees'][]=['id'=>$i,'name'=>'Mustermitarbeiter '.$i,'total'=>28,'types'=>['phone'=>1,'appointment'=>2,'mail'=>3,'request'=>4,'comment'=>5,'introduction'=>6,'offer_sent'=>7]];
    $report['total']=224;
    $report['types']=['phone'=>8,'appointment'=>16,'mail'=>24,'request'=>32,'comment'=>40,'introduction'=>48,'offer_sent'=>56];
}
if ($scenario==='empty') $report=['period'=>$filters,'total'=>0,'types'=>[],'employees'=>[]];
if ($scenario==='error') { $report=null; $error='Das Bis-Datum darf nicht vor dem Von-Datum liegen.'; $filters['from']='2026-10-01'; }
if (str_ends_with(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '', '/statistics/companies') || $scenario === 'companies') {
    $_ENV['APP_ENV']='local'; $_ENV['TENANT_OFFER_READS']='0';
    $pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,name TEXT); CREATE TABLE customers(id INTEGER PRIMARY KEY,name TEXT,main_customer_number TEXT); CREATE TABLE leads(customer_id INT,responsible_user_id INT,lead_type_code TEXT,source TEXT,start_at TEXT,created_at TEXT,deleted_at TEXT)');
    $pdo->exec("INSERT INTO users VALUES(1,'Muster, Anna'); INSERT INTO customers VALUES(1,'Musterfirma mit einem sehr langen Unternehmensnamen und internationalen Niederlassungen GmbH','K001'),(2,'Zweite Musterfirma <script>unerlaubt</script>','K002'),(3,'Terminunternehmen','K003')");
    $insert=$pdo->prepare('INSERT INTO leads VALUES(?,?,?,?,?,?,NULL)');
    foreach ([[1,1,'phone','manual'],[1,1,'phone','manual'],[1,1,'phone','manual'],[2,1,'phone','manual'],[2,1,'mail','offer_mail'],[3,null,'appointment','manual'],[3,null,'appointment','manual']] as $row) $insert->execute([...$row,'2026-09-15 14:00:00','2026-09-01 12:00:00']);
    $tenant=isset($_GET['tenant'])?7:null;
    $report=null;
    try { $report=(new \App\Services\LeadStatisticsService($pdo))->companies($_GET+['from'=>'2026-09-01','to'=>'2026-09-30']); }
    catch (InvalidArgumentException $exception) { $error=$exception->getMessage(); }
    require __DIR__.'/../../app/Views/leads/statistics-companies.php';
} else {
    require __DIR__.'/../../app/Views/leads/statistics.php';
}
