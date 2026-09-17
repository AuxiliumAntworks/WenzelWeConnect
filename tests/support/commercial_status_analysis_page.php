<?php
require __DIR__.'/commercial_status_analysis_bootstrap.php';
parse_str($argv[1] ?? '',$_GET);
$kind=$_GET['kind'] ?? 'offers';
$pdo->exec('PRAGMA query_only=OFF');
$pdo->exec("UPDATE tenders SET category_code='annual' WHERE id=1; UPDATE tenders SET category_code='project' WHERE id IN (2,3);");
$pdo->exec('PRAGMA query_only=ON');
$_GET+=['from'=>'2026-09-01','to'=>'2026-09-30'];
if (isset($_GET['wide'])) {
    $pdo->exec('PRAGMA query_only=OFF');
    $pdo->exec("UPDATE customers SET name='Müller & Söhne Internationale Transportgesellschaft mit besonders langem Unternehmensnamen' WHERE id=1");
    $insert=$pdo->prepare('INSERT INTO offers(id,customer_id,status,offer_date) VALUES(?,1,?,?)');
    foreach (App\Services\OfferStatusService::defaults() as $i=>$status) {
        $insert->execute([100+$i,$status[0],'2026-09-15']);
    }
    $pdo->exec("INSERT INTO offer_statuses VALUES('custom_long','Rückmeldung der zuständigen Bereichsleitung ausständig',200,1)");
    $insert->execute([200,'custom_long','2026-09-15']);
    $pdo->exec('PRAGMA query_only=ON');
}
echo (new App\Http\Controller\CommercialStatusAnalysisController())->$kind();
