<?php
declare(strict_types=1);
require __DIR__.'/mail_communication_bootstrap.php';
function page_start(string $title,string $subtitle=''):void {echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"></head><body class="wc-design-system"><main class="uk-container w-container"><h1>'.e($title).'</h1>';}
function page_end():void {echo '</main></body></html>';}
function db_table_exists(PDO $pdo,string $table):bool {return App\Core\DatabaseSchema::tableExists($pdo,$table);}
// Use the production pagination markup in this isolated view fixture.
$source=file_get_contents(__DIR__.'/../../public/index.php');$start=strpos($source,'function wenzel_admin_pagination_state(');$end=strpos($source,'function wenzel_admin_server_live_search_script(',$start);eval(substr($source,$start,$end-$start));
$start=strpos($source,'function wenzel_admin_pagination_controls(');$end=strpos($source,"\n/**",$start);eval(substr($source,$start,$end-$start));
mailFixture();parse_str($argv[1]??'',$_GET);$_SERVER['REQUEST_URI']='/admin/tenders?'.http_build_query($_GET);
$query=(string)($_GET['q']??'');$status=(string)($_GET['status']??'');$sort=(string)($_GET['sort']??'created_desc');$customerId=(int)($_GET['customer_id']??0);
$rows=[];
for($id=1;$id<=80;$id++){
 $row=['id'=>$id,'title'=>($id%2?'Müller':'Özlem').' Transport '.$id,'customer_name'=>'Kunde '.$id,'customer_id'=>42,'status_code'=>$id%3?'draft':'won','created_at'=>'2026-09-09 12:00:00','submission_deadline'=>'2026-10-01 12:00:00','doc_count'=>0,'request_count'=>0,'open_request_count'=>0,'owner_name'=>'Jörg Müller','processor_name'=>'Özlem Groß','sales_name'=>'Anna Muster'];
 if($status===''&&$row['status_code']==='won')continue;
 if($status!==''&&$status!=='_all'&&$status!==$row['status_code'])continue;
 if($customerId>0&&$customerId!==$row['customer_id'])continue;
 if($query!==''&&mb_stripos($row['title'],$query)===false)continue;
 $rows[]=$row;
}
if($sort==='created_desc')$rows=array_reverse($rows);
$total=count($rows);$pagination=wenzel_admin_pagination_state($total,25);$rows=array_slice($rows,$pagination['offset'],$pagination['per_page']);
$sortOptions=['created_desc'=>'Erstellt – neueste zuerst','created_asc'=>'Erstellt – älteste zuerst'];
$statuses=['draft'=>'Entwurf','won'=>'Gewonnen'];$isSuperadmin=false;
echo (new App\Views\ViewRenderer())->render('tenders/index',compact('rows','query','status','customerId','sort','sortOptions','statuses','isSuperadmin','total','pagination'));
