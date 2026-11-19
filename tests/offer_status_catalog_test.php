<?php
declare(strict_types=1);
require __DIR__.'/support/offer_status_bootstrap.php';
use App\Services\OfferStatusService as Status;
use App\Services\OfferStatusSchemaService as Schema;
use App\Views\OfferStatusRenderer as Renderer;

$aliases=['angenommen'=>'accepted',' Abgelehnt '=>'rejected','canceled'=>'cancelled','mail_sent'=>'sent','Freigabe'=>'approved','warte auf freigabe'=>'approval_pending','Prüfung'=>'review','änderung_angefordert'=>'change_requested','Eigen / Süd'=>'eigen_s_d',''=>''];
foreach ($aliases as $raw=>$key) { trashSame($key, Status::key($raw), 'Historical key '.$raw); }
foreach (['draft','Entwurf','Kalkulation','Prüfung','prepared','Vorbereitet','In Vorbereitung'] as $key) { trashSame(false, Status::isEditLocked($key), 'Editable status '.$key); }
foreach (['created','sent','accepted','rejected','unknown',''] as $key) { trashSame(true, Status::isEditLocked($key), 'Locked status '.$key); }
foreach (['review','Prüfung','In Prüfung'] as $raw) {
    trashSame('In Prüfung',Status::selection(['draft'=>'Entwurf'],$raw)['label'],'Review label without catalog entry');
    trashSame('In Prüfung',Status::selection(['review'=>'review'],$raw)['options']['review'],'Technical labels normalized');
    trashSame('<span class="uk-label w-badge-locked" style="background-color:#f59e0b;color:#000000">In Prüfung</span>',Renderer::badge($raw,['sent'=>'Gesendet']),'Review badge with old catalog');
}
$missing = statusFixture(false);
$fallback = Status::options($missing);
trashSame(['draft','calculation','review','approval_pending','sent','accepted','rejected','expired','cancelled','archived'], array_keys($fallback), 'Missing table uses historical selection fallback');
$pdo = statusFixture(); $options = Status::options($pdo);
trashSame(16, count($options), 'Empty table receives 16 defaults');
trashSame('Vorbereitet', $options['prepared'] ?? null, 'Prepared default label');
trashSame('Änderung angefordert', $options['change_requested'], 'UTF-8 default label');
trashSame(false, isset($options['calculation']), 'Seed and legacy fallback intentionally differ');
$before = Status::rows($pdo); Schema::seed($pdo); trashSame($before, Status::rows($pdo), 'Seeding is idempotent');
$pdo->exec("UPDATE offer_statuses SET is_active=0 WHERE status_key='accepted'");
$pdo->exec("UPDATE offer_statuses SET label=' Freigabe & Prüfung ' WHERE status_key='approved'");
$pdo->exec("UPDATE offer_statuses SET label=' ' WHERE status_key='created'");
$options = Status::options($pdo);
trashSame(false, isset($options['accepted']), 'Inactive entries excluded from selection');
trashSame('created', $options['created'], 'Blank label uses key');
trashSame('Freigabe & Prüfung', $options['approved'], 'Catalog labels trimmed');
trashSame('<span class="uk-label w-badge-active" style="background-color:#82bc21;color:#000000">Freigabe &amp; Prüfung</span>', Renderer::badge('freigegeben', $options), 'Badge uses prepared custom label');
trashSame('<span class="uk-label w-badge-active" style="background-color:#82bc21;color:#000000">angenommen</span>', Renderer::badge('angenommen', $options), 'Inactive status retains raw historical label fallback');
trashSame('<span class="uk-label w-badge-inactive" style="background-color:#d1d5db;color:#000000">&lt;b&gt;Ö&lt;/b&gt;</span>', Renderer::badge('<b>Ö</b>', $options), 'Unknown label escaped');
trashSame('<span class="uk-label w-badge-inactive" style="background-color:#d1d5db;color:#000000">—</span>', Renderer::badge('', $options), 'Empty status');
$selection = Status::selection($options, 'angenommen');
trashSame('accepted', array_key_first($selection['options']), 'Unknown current selection prepended');
trashSame('angenommen', $selection['label'], 'Original label of inactive current status');
$queries = $pdo->queries; Renderer::rows([['status'=>'sent'],['status'=>'Prüfung']], $options); trashSame($queries, $pdo->queries, 'Renderer has no DB operations');
$pdo->exec('UPDATE offer_statuses SET is_active=0'); trashSame($fallback, Status::options($pdo), 'Entirely inactive catalog uses fallback');
$pdo->failure = 'SELECT status_key,label'; trashSame($fallback, Status::options($pdo), 'Read failure fallback');
$pdo->failure = 'SHOW TABLES'; trashSame($fallback, Status::options($pdo), 'Metadata failure fallback');
trashSame($fallback, Status::options($missing), 'No cross-connection table cache');

$pdo = statusFixture();
Status::save($pdo, ['status_key'=>['Gesendet','','sent','skip'], 'label'=>['Alt','Neue Prüfung','Neu & Süd',''], 'sort_order'=>[-9,5,4], 'is_active'=>[0=>1,1=>1], 'is_final'=>[2=>1], 'reminder_sales_enabled'=>[1=>1]]);
$rows = Status::rows($pdo);
trashSame(['sent','neue_pr_fung'], array_column($rows, 'status_key'), 'Normalized duplicate keys update existing row; blank key derived');
trashSame(['Neu & Süd',4,0,1,0,0], array_values(array_intersect_key($rows[0], array_flip(['label','sort_order','is_active','is_final','reminder_customer_enabled','reminder_sales_enabled']))), 'Last duplicate values and checkbox indices');
$before = $rows; $pdo->failure='INSERT INTO offer_statuses';
trashThrows(fn()=>Status::save($pdo,['status_key'=>['draft'],'label'=>['Entwurf']]), 'Test database failure');
$pdo->failure=''; trashSame($before, Status::rows($pdo), 'Write preparation failure leaves rows');
trashSame(false, $pdo->inTransaction(), 'Catalog service does not change transaction ownership');
echo "offer status catalog test passed\n";
