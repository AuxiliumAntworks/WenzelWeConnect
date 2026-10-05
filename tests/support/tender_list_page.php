<?php
declare(strict_types=1);
require __DIR__.'/mail_communication_bootstrap.php';
function page_start(string $title,string $subtitle=''):void {echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><script src="/vendor/uikit/uikit.min.js" defer></script><script src="/vendor/uikit/uikit-icons.min.js" defer></script></head><body class="wc-design-system"><main class="uk-container w-container"><h1>'.e($title).'</h1>';}
function page_end():void {echo '</main><script src="/assets/admin/row-link.js"></script></body></html>';}
function db_table_exists(PDO $pdo,string $table):bool {return App\Core\DatabaseSchema::tableExists($pdo,$table);}
// Use the production pagination markup in this isolated view fixture.
mailFixture();parse_str($argv[1]??'',$_GET);$_SERVER['REQUEST_URI']='/system/tenders?'.http_build_query($_GET);
$query=(string)($_GET['q']??'');$status=(string)($_GET['status']??'');$sort=(string)($_GET['sort']??'created_desc');$customerId=(int)($_GET['customer_id']??0);
$categoryFilter=\App\Services\TenderCategoryService::filter($_GET['category_code']??'');$category=$categoryFilter['value'];
$signal = \App\Services\TenderSignalFilterService::filter($_GET['signal'] ?? '')['value'];
if ($signal === 'grey' && $status === '') $status = '_all';
$canViewTenderSalesPotential = !empty($_GET['sales_access']);
$rows=[];
for($id=1;$id<=80;$id++){
 $row=['category_code'=>[null,'annual','project'][$id%3],'id'=>$id,'title'=>($id%2?'Müller':'Özlem').' Transport '.$id,'customer_name'=>'Kunde '.$id,'customer_id'=>42,'status_code'=>$id%3?'draft':'won','created_at'=>'2026-09-09 12:00:00','submission_deadline'=>'2026-10-01 12:00:00','doc_count'=>0,'request_count'=>0,'open_request_count'=>0,'owner_name'=>'Jörg Müller','processor_name'=>'Özlem Groß','sales_name'=>'Anna Muster'];
 $deadlineOffset = $id%4===0 ? -86400 : ($id%4===1 ? 3*86400 : 10*86400);
 $row['submission_deadline']=date('Y-m-d H:i:s',time()+$deadlineOffset);
 if($signal!=='' && \App\Services\TenderRepository::ampel($row,['open_requests'=>0])[0]!==$signal)continue;
 if($category!=='' && ($category==='_none' ? $row['category_code']!==null : $row['category_code']!==$category))continue;
 if($status===''&&$row['status_code']==='won')continue;
 if($status!==''&&$status!=='_all'&&$status!==$row['status_code'])continue;
 if($customerId>0&&$customerId!==$row['customer_id'])continue;
 if($query!==''&&mb_stripos($row['title'],$query)===false)continue;
 $row += ['expected_revenue'=>'300000','expected_revenue_period'=>'year','closing_probability'=>25];
 $rows[]=$row;
}
if($sort==='created_desc')$rows=array_reverse($rows);
$total=count($rows);$pagination=\App\Services\PaginationService::state($_GET,$total,25);$rows=array_slice($rows,$pagination['offset'],$pagination['per_page']);
$sortOptions=['created_desc'=>'Erstellt – neueste zuerst','created_asc'=>'Erstellt – älteste zuerst'];
$statuses=['draft'=>'Entwurf','won'=>'Gewonnen'];$isSuperadmin=true;
$canTrash=($_GET['sysadmin']??'')==='1';
$tenant=(int)($_GET['tenant']??0);$canWrite=($_GET['read_only']??'')!=='1';
if (!empty($_GET['long']) && $rows) { $rows[0]['title']=str_repeat('Lange_Ausschreibung_mit_Transportrelation_',8);$rows[0]['customer_name']=str_repeat('Langer Firmenname ',12); }
echo (new App\Views\ViewRenderer())->render('tenders/index',compact('rows','query','category','status','customerId','sort','sortOptions','statuses','isSuperadmin','total','pagination','canViewTenderSalesPotential','signal','tenant','canWrite','canTrash'));
