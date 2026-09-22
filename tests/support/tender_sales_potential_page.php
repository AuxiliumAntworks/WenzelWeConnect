<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';
require __DIR__.'/tender_sales_permission_fixture.php';
function page_start(string $title,string $subtitle=''): void { echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><script src="/vendor/uikit/uikit.min.js" defer></script><script src="/vendor/uikit/uikit-icons.min.js" defer></script></head><body><main class="uk-container"><h1>'.e($title).'</h1>'; }
function page_end(): void { echo '</main></body></html>'; }
$pdo = new Pdo\Sqlite('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
$pdo->createFunction('NOW',fn()=>'2026-09-22 12:00:00');
tenderSalesPermissionFixture($pdo);
$pdo->exec('CREATE TABLE tenders(id INTEGER PRIMARY KEY,title TEXT,status_code TEXT)');
$pdo->exec(file_get_contents(__DIR__.'/../../_database/migrations/338_tender_sales_potential.sql'));
$pdo->exec("INSERT INTO tenders(id,title,status_code) VALUES(1,'Testausschreibung','won')");
$post=[]; parse_str($argv[1] ?? '', $post);
$error='';
if ($post) {
    try { (new App\Services\TenderSalesPotentialService())->save($pdo,1,$post); }
    catch (DomainException $e) { $error=$e->getMessage(); }
}
$tender=$pdo->query('SELECT * FROM tenders WHERE id=1')->fetch();
$tenderSalesPotential=App\Services\TenderSalesPotentialService::formData($pdo,$error!==''?array_replace($tender,$post):$tender);
echo (new App\Views\ViewRenderer())->render('tenders/sales-potential-edit',compact('tender','tenderSalesPotential','error'));
