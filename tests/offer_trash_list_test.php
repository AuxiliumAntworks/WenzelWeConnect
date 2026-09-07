<?php
declare(strict_types=1);
require __DIR__.'/support/offer_trash_bootstrap.php';
use App\Services\OfferTrashService as Trash;

$pdo = trashFixture();
$pdo->exec("UPDATE offers SET hidden_at='2026-09-05 10:00:00',hidden_by=7 WHERE id=11");
$pdo->exec("UPDATE offers SET hidden_at='2026-09-06 10:00:00',hidden_by=9 WHERE id=12");
$pdo->exec("INSERT INTO offers (id,customer_id,offer_number,title,project_name,status,hidden_at,hidden_by) VALUES (13,999,'Orphan','','','draft','2026-09-07 10:00:00',7),(14,1,'Tie A','','','draft','2026-09-06 10:00:00',999),(15,1,'Tie B','','','draft','2026-09-06 10:00:00',NULL),(16,1,'Active','Lieferung Süd','Straße','draft',NULL,7)");
trashSame(4, Trash::count($pdo), 'Only hidden offers with existing customer');
trashSame([15,14,12,11], array_column(Trash::forPage($pdo, '', '', 25, 0), 'id'), 'Newest first, ID breaks ties');
foreach (['A-Ö-001','Lieferung Süd','Straße','Größe & Süd','00123'] as $q) {
    $expected = in_array($q, ['Größe & Süd','00123'], true) ? [15,14,11] : [11];
    $rows = Trash::forPage($pdo, $q, '', 25, 0);
    trashSame($expected, array_column($rows, 'id'), 'Search field: '.$q);
    trashSame(count($expected), Trash::count($pdo, $q), 'Same count filters: '.$q);
}
trashSame([12], array_column(Trash::forPage($pdo, '', 'sent', 25, 0), 'id'), 'Status filter');
trashSame([11], array_column(Trash::forPage($pdo, 'Straße', 'draft', 25, 0), 'id'), 'Combined search/status');
trashSame(0, Trash::count($pdo, 'Straße', 'sent'), 'Combined filters are conjunctive');
trashSame(0, Trash::count($pdo, '', 'unknown'), 'Unknown status does not disable filter');
trashSame(0, Trash::count($pdo, "' OR 1=1 --"), 'Search parameter remains data');
trashSame(4, Trash::count($pdo, '%'), 'Existing LIKE wildcard behavior');
$rows = Trash::forPage($pdo, '', '', 25, 0);
trashSame([null,null,'Österreich','Müller & Söhne'], array_column($rows, 'hidden_by_name'), 'Missing/deleted actors do not suppress offers');
trashSame('Größe & Süd', $rows[3]['customer_name'], 'Prepared customer values preserve UTF-8');

$insert = $pdo->prepare("INSERT INTO offers (id,customer_id,offer_number,status,hidden_at) VALUES (:id,1,:number,'draft','2026-09-01 10:00:00')");
for ($id = 100; $id < 160; $id++) { $insert->execute([':id'=>$id, ':number'=>'A-'.$id]); }
$all = array_column(Trash::forPage($pdo, '', '', 100, 0), 'id');
trashSame(64, Trash::count($pdo), 'Full filtered total');
$pages = [];
foreach ([0,25,50] as $offset) { $pages[] = array_column(Trash::forPage($pdo, '', '', 25, $offset), 'id'); }
trashSame([25,25,14], array_map('count', $pages), 'Page sizes');
trashSame($all, array_merge(...$pages), 'Pagination has no duplicates or missing rows');
trashSame([], Trash::forPage($pdo, '', '', 25, 100), 'Offset after final page');
trashSame([], Trash::forPage($pdo, 'No match', '', 25, 0), 'Empty search');
$pdo->failure = 'SELECT COUNT(*)';
trashThrows(fn() => Trash::count($pdo), 'Test database failure');
$pdo->failure = 'SELECT o.*';
trashThrows(fn() => Trash::forPage($pdo, '', '', 25, 0), 'Test database failure');
echo "offer trash list test passed\n";
