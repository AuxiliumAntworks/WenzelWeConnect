<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';
function e(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
function csrf_field():string{return '<input type="hidden" name="csrf" value="synthetic">';}
$pdo=new PDO('sqlite::memory:');
$pdo->exec('CREATE TABLE tender_statuses(id INTEGER PRIMARY KEY,code TEXT,name TEXT,is_active INT,sort_order INT)');
$pdo->exec("INSERT INTO tender_statuses VALUES(1,'lost','Verloren – Entscheidung des Kunden für einen anderen Anbieter',1,110)");
if(empty($_GET['long']))$pdo->exec("UPDATE tender_statuses SET name='Verloren' WHERE code='lost'");
$tenant=1;$id=1;$embedded=true;$row=['status_code'=>in_array($_GET['state']??'', ['draft','submitted','lost','not_offered'],true)?$_GET['state']:'submitted'];
$statuses=(new App\Tenancy\TenantTenderStatus($pdo))->options($row);$fields=['context'=>'synthetic','signature'=>'synthetic'];
?>
<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Ausschreibungsstatus – isolierte Prüfung</title><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></head><body class="wc-design-system"><main class="uk-container w-container">
<?php require dirname(__DIR__,2).'/app/Views/tenancy/tender-status.php'; ?>
</main></body></html>
