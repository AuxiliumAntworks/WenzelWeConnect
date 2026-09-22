<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
function page_start(string $title,string $subtitle=''):void {echo '<h1>'.e($title).'</h1>';}
function page_end():void {}
$tenant=1;$query='<script>query</script>';$status='open';$after=100;$canCreate=false;$statuses=['open'=>'Offen'];
$page=['count'=>75,'rows'=>[['id'=>5,'subject'=>'<script>bad()</script>','customer_name'=>'<img src=x>','main_customer_number'=>'001','status_code'=>'open','lead_type_code'=>'request','activity_at'=>null]],'more'=>true,'next'=>5];
ob_start();require dirname(__DIR__).'/app/Views/tenancy/leads.php';$html=ob_get_clean();
foreach(['75 sichtbare Treffer','1 auf dieser Seite','&lt;script&gt;bad()','&lt;img','Offen','tenant=1&amp;q=','status=open&amp;after=5','/system/leads/show?id=5&amp;tenant=1'] as $expected)if(!str_contains($html,$expected))throw new RuntimeException('Missing list output: '.$expected);
foreach(['<script>','<img src=x>','/system/leads/create','/system/leads/calendar','/system/leads/delete'] as $forbidden)if(str_contains($html,$forbidden))throw new RuntimeException('Unsafe list output: '.$forbidden);
$canCreate=true;$page=['count'=>0,'rows'=>[],'more'=>false,'next'=>null];$after=0;
ob_start();require dirname(__DIR__).'/app/Views/tenancy/leads.php';$html=ob_get_clean();
if(!str_contains($html,'Keine sichtbaren Leads')||!str_contains($html,'/system/leads/create?tenant=1')||str_contains($html,'Weitere Leads'))throw new RuntimeException('Empty/create state incorrect');
echo "Tenant lead list: escaping, scoped links, search/status pagination, count, empty state and create permission passed.\n";
