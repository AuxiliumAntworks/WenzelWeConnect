<?php
declare(strict_types=1);
require __DIR__.'/commercial_status_analysis_bootstrap.php';
$pdo->exec('PRAGMA query_only=OFF');
$pdo->exec('CREATE TABLE tender_categories(code TEXT PRIMARY KEY,name TEXT,sort_order INTEGER,is_active INTEGER)');
$insert=$pdo->prepare('INSERT INTO tender_categories VALUES(?,?,?,1)');
foreach (App\Services\TenderCategoryService::CATEGORIES as $code=>$name) { $insert->execute([$code,$name,100]); }
$pdo->exec('PRAGMA query_only=ON');
App\Auth\Auth::$allowed=['tenders.view','tenders.edit','offers.templates'];
$_SERVER['REQUEST_METHOD']='GET';$_GET=[];
echo (new App\Http\Controller\TenderCategorySettingsController())->index();
