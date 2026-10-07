<?php
declare(strict_types=1);
require dirname(__DIR__, 2).'/vendor/autoload.php';
function e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES); }
function csrf_field(): string { return ''; }
$mode = $argv[1] ?? $_GET['mode'] ?? 'rows';
$rows = $mode === 'empty' ? [] : [[
    'id'=>1, 'subject'=>str_repeat('Langer Leadbetreff ', 10), 'lead_type_code'=>'mail',
    'status_code'=>'open', 'customer_id'=>1, 'customer_name'=>'Beispielunternehmen',
    'offer_number'=>'A-100', 'user_name'=>'Muster, Maria', 'list_date_kind'=>'activity',
]];
if ($mode === 'unassigned') { $rows[0]['user_name'] = ''; }
if ($mode === 'special-name') { $rows[0]['user_name'] = 'Öster <Test> & Partner; Team, Änne'; }
$prepared = App\Services\LeadListPeriodService::prepare($rows);
$rows = $prepared['rows'];
$leadPeriodCounts = $prepared['counts'];
$leadTodayStart = $prepared['today'];
$leadTomorrowStart = $prepared['tomorrow'];
$leadPeriodMeta = [];
foreach (['current'=>'Aktuell / heute', 'future'=>'Zukünftig', 'past'=>'Vergangen'] as $key=>$label) {
    $leadPeriodMeta[$key] = ['label'=>$label, 'description'=>'Aktivitäten', 'icon'=>'calendar'];
}
$leadStatusLabels = ['open'=>'Offen'];
if ($mode === 'long-status') { $leadStatusLabels['open'] = 'Kunde nicht erreicht'; }
$showDeleted = $mode === 'deleted';
$leadListReturnParam = '';
$leadAccess=isset($argv[2])?new App\Tenancy\LeadRecordAccess(new PDO('sqlite::memory:'),1,(int)$argv[2]):null;
$leadUrl=static fn(string $url):string=>App\Tenancy\LeadRequestContext::urlFor($url,$leadAccess);
$source = file_get_contents(dirname(__DIR__, 2).'/app/Views/leads/index.php');
preg_match('~<section.*?</section>~s', $source, $match);
echo '<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
foreach (['vendor/uikit/uikit.min.css', 'assets/admin/admin-pro.css', 'assets/design-system/wc-design-system.css', 'assets/admin/leads.css'] as $asset) {
    echo '<link rel="stylesheet" href="/'.$asset.'">';
}
echo '<body class="wc-design-system"><main class="uk-container w-container"><header class="wc-page-header"><h1>Leads</h1></header>';
eval('use App\\Admin\\Ui; ?>'.$match[0]);
echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/assets/admin/responsive-admin.js"></script><script src="/assets/admin/row-link.js"></script></body></html>';
