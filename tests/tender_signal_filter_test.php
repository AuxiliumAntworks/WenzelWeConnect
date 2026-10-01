<?php
declare(strict_types=1);
namespace App\Services {
    final class TenderCatalogService {
        public static function finalStatuses(): array { return ['won','lost','done','cancelled','custom_final']; }
    }
}
namespace {
require __DIR__.'/../app/bootstrap.php';
use App\Services\{TenderSignalFilterService as Filter,TenderRepository};
$pdo = new PDO('sqlite::memory:');
$pdo->exec('CREATE TABLE tenders(id INTEGER PRIMARY KEY,status_code TEXT,submission_deadline TEXT)');
$pdo->exec('CREATE TABLE tender_price_requests(tender_id INTEGER,status_code TEXT)');
$now=time();
$cases=[['draft',-1,0],['draft',1,1],['draft',1,0],['draft',4,0],['draft',6,0],['draft',6,1],['draft',null,1],['draft',null,0],['won',-1,1],['lost',null,0],['custom_final',1,1],['draft',2,1],['draft',5,0],['review',10,0],['review',null,0]];
$expected=['red'=>[],'yellow'=>[],'green'=>[],'neutral'=>[],'grey'=>[]];
foreach ($cases as $index=>[$status,$days,$open]) {
    $id=$index+1;
    $deadline=$days===null?null:date('Y-m-d H:i:s',$now+$days*86400);
    $pdo->prepare('INSERT INTO tenders VALUES(?,?,?)')->execute([$id,$status,$deadline]);
    $pdo->prepare('INSERT INTO tender_price_requests VALUES(?,?)')->execute([$id,$open?'pending':'accepted']);
    $row=['status_code'=>$status,'submission_deadline'=>$deadline];
    $expected[TenderRepository::ampel($row,['open_requests'=>$open])[0]][]=$id;
}
if ($expected['neutral'] !== [5,8,15] || $expected['green'] !== [14]) throw new RuntimeException('Draft or missing deadline is still green');
foreach (Filter::LABELS as $value=>$label) {
    $filter=Filter::filter($value,$now);
    $stmt=$pdo->prepare('SELECT t.id FROM tenders t WHERE '.$filter['sql'].' ORDER BY t.id');
    $stmt->execute($filter['params']);
    if ($stmt->fetchAll(PDO::FETCH_COLUMN)!==$expected[$value]) throw new RuntimeException('SQL and visible signal differ: '.$label);
    $count=$pdo->prepare('SELECT COUNT(*) FROM tenders t WHERE '.$filter['sql']);
    $count->execute($filter['params']);
    if ((int)$count->fetchColumn()!==count($expected[$value])) throw new RuntimeException('Wrong filtered count');
}
foreach (['bad',[],null] as $bad) {
    try { Filter::filter($bad); throw new LogicException('Invalid signal accepted'); } catch (InvalidArgumentException) {}
}
if (Filter::filter('')['sql']!=='') throw new RuntimeException('Empty filter changes results');
$returnUrl = \App\Services\AdminFilterMemoryService::returnUrl([], '/system/tenders?signal=red&category_code=project&q=Transport', ['/system/tenders'], '/system/tenders');
parse_str((string)parse_url($returnUrl, PHP_URL_QUERY), $returnFilters);
if ($returnFilters !== ['signal'=>'red','category_code'=>'project','q'=>'Transport']) throw new RuntimeException('Return navigation loses combined filters');
echo "Tender signal filter: SQL matches displayed colors, deadlines, open requests, final statuses and counts.\n";
}
