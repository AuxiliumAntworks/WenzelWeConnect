<?php
declare(strict_types=1);
require dirname(__DIR__, 2).'/vendor/autoload.php';
function e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES); }
function csrf_field(): string { return ''; }
$rows = ($argv[1] ?? '') === 'empty' ? [] : [[
    'id'=>1, 'subject'=>str_repeat('Langer Leadbetreff ', 10), 'lead_type_code'=>'mail',
    'status_code'=>'open', 'customer_id'=>1, 'customer_name'=>'Beispielunternehmen',
    'offer_number'=>'A-100', 'user_name'=>'Muster, Maria', 'list_date_kind'=>'activity',
]];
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
$showDeleted = false;
$leadListReturnParam = '';
$source = file_get_contents(dirname(__DIR__, 2).'/app/Views/leads/index.php');
preg_match('~<section.*?</section>~s', $source, $match);
echo '<!doctype html><html lang="de"><meta charset="utf-8"><body class="wc-design-system"><main class="uk-container w-container"><header class="wc-page-header"><h1>Leads</h1></header>';
eval('use App\\Admin\\Ui; ?>'.$match[0]);
echo '</main></body></html>';
