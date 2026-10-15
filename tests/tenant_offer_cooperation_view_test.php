<?php
declare(strict_types=1);
namespace App\Views {
 final class PaginationRenderer {public static function render(array $query,string $uri,array $pagination):string{return '<nav aria-label="Seiten">1</nav>';}}
}
namespace {
 $back=[];
 function page_back_action(string $url,string $label):void{global $back;$back[]=[$url,$label];}
 function page_start(string $title,string $subtitle=''):void{echo '<main><h1>'.e($title).'</h1>';}
 function page_end():void{echo '</main>';}
 function csrf_field():string{return '<input type="hidden" name="_csrf" value="synthetic">';}
 function e(string $value):string{return htmlspecialchars($value,ENT_QUOTES,'UTF-8');}
 $assert=static function(bool $okay,string $message):void{if(!$okay)throw new \RuntimeException($message);};
 $view=dirname(__DIR__).'/app/Views/offers/cooperations.php';
 $q='';$total=3;$pagination=[];$canDeleteCooperations=true;
 $base=['id'=>1,'offer_id'=>12,'agreement_number'=>'KV-001','original_offer_number'=>'O-1',
  'offer_number'=>'O-1','offer_title'=>'Test','customer_name'=>'Synthetic','main_customer_number'=>'C-1',
  'customer_signatory_name'=>'A','wenzel_signatory_name'=>'B','created_at'=>'2026-10-15 08:00:00','created_by_name'=>'C'];
 $agreements=[['id'=>1,'can_delete'=>true]+$base,['id'=>2,'agreement_number'=>'KV-002','can_delete'=>false]+$base,
  ['id'=>3,'agreement_number'=>'KV-003']+$base];
 $_GET=[];$_SERVER['REQUEST_URI']='/system/offers/cooperations';
 ob_start();require $view;$html=ob_get_clean();
 $assert($back===[['/system/offers','Angebote']],'Back action is not solely in the common page header');
 $assert(!str_contains($html,'href="/system/offers"'),'Back action was duplicated in the action bar');
 $assert(substr_count($html,'action="/system/offers/cooperation-delete"')===2,
  'Tenant row delete rights or legacy form compatibility changed');
 $assert(str_contains($html,'KV-001')&&str_contains($html,'KV-002')&&str_contains($html,'KV-003')
  && str_contains($html,'/system/offers/cooperation-pdf?number=KV-001'),
  'Visible data or PDF action changed');
 $canDeleteCooperations=false;$back=[];
 ob_start();require $view;$readOnly=ob_get_clean();
 $assert(!str_contains($readOnly,'action="/system/offers/cooperation-delete"')
  && count($back)===1,'Global edit denial exposed a delete control or duplicated back action');
 echo "Offer cooperation view: same rows/actions, per-row delete rights and approved shared-header back action passed.\n";
}
