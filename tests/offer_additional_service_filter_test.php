<?php
declare(strict_types=1);
namespace App\Services {
    function redirect(string $url): never { throw new \FilterSaveRedirect($url); }
    function current_user_id(): int { return 104; }
    final class OfferCompanyService { public static function assertOfferBlocksAllowed(\PDO $pdo,int $id,?array $candidate=null):void {} }
}
namespace {
require __DIR__.'/support/offer_service_options_fixture.php';
use App\Services\{OfferAdditionalServiceFilter as Filter,OfferServiceOptionsService as Options,OfferBlockDataService as Data,OfferBlockEditSaveService};
final class FilterSaveRedirect extends RuntimeException {}
function filterCheck(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
$p=$serviceOptionsPdo;
$p->exec('CREATE TABLE audit_logs (user_id INT,event_type TEXT,entity_type TEXT,entity_id TEXT,ip_address TEXT,user_agent TEXT,message TEXT,new_data TEXT,created_at TEXT)');
$p->query('ALTER TABLE offer_blocks ADD COLUMN group_code TEXT');
$p->query('ALTER TABLE offer_blocks ADD COLUMN default_display_number TEXT');
$columns=array_column($p->query("PRAGMA table_info('offer_block_instances')")->fetchAll(),'name');
foreach(['group_code','display_number','title','content','page_hint','edit_status','required_hint','updated_by','updated_at'] as $column){if(!in_array($column,$columns,true))$p->query('ALTER TABLE offer_block_instances ADD COLUMN '.$column.' TEXT');}
logisticsTestData(102,['freight_type'=>'piece_goods']);
$p->exec("UPDATE offer_service_options SET category_code='piece_goods',category_codes_json='[\"piece_goods\"]'");
$p->exec("UPDATE offer_service_options SET title='Paket AT',piece_goods_scope='parcel' WHERE id=3");
$p->exec("UPDATE offer_service_options SET title='Stückgut AT' WHERE id=4");
$p->exec("UPDATE offer_service_options SET piece_goods_scope='parcel' WHERE id IN (5,6)");
$insert->execute([20,'Beide Bereiche','additional_service','piece_goods','[]','12.50',1]);
$p->exec("UPDATE offer_service_options SET category_codes_json='[\"piece_goods\"]',piece_goods_scope='both' WHERE id=20");
logisticsTestBlock(12,'surcharge.additional_services',[],100,1,6);
$read=static fn(int $id=10)=>$p->query('SELECT * FROM offer_block_instances WHERE id='.$id)->fetch();
$save=static function(array $post)use($p,$read):array {
 $_POST=$post+['save_action'=>'save','edit_status'=>'open'];$_GET=[];
 try{(new OfferBlockEditSaveService())->handle($p,1,10,$read(),0);}catch(FilterSaveRedirect $e){filterCheck(str_contains($e->getMessage(),'saved=1'),'Save navigation lost');}
 return json_decode($read()['data_json'], true, 512, JSON_THROW_ON_ERROR);
};
$before=$p->query('SELECT * FROM offer_service_options ORDER BY id')->fetchAll();
$otherBefore=$read(12);
filterCheck(array_column(Options::additionalServicesSnapshotForBlock($read()),'title')===['Beide Bereiche','Stückgut AT'],'Automatic default changed');
$data=$save([Filter::KEY=>'parcel']);
filterCheck($data[Filter::KEY]==='parcel','Actual save/reload lost override');
$model=Options::formData([],'service',$read(),$data);
filterCheck(array_column($model['services'],'title')===['Beide Bereiche','Paket AT'],'Parcel filter allows wrong scope/country/active/type');
filterCheck($model['serviceFilters']['freight_override']==='parcel','UI did not retain selection');
$html=App\Views\OfferServiceOptionsRenderer::optionsFormHtml($model);
$doc=new DOMDocument();@$doc->loadHTML('<?xml encoding="UTF-8">'.$html);$xp=new DOMXPath($doc);
filterCheck($xp->query('//select[@name="additional_services_freight_filter" and not(@disabled)]/option[@selected and @value="parcel"]')->length===1,'Editable selected filter missing');
filterCheck($save([])[Filter::KEY]==='parcel','Older open form erased override');
filterCheck(array_column(Options::additionalServicesSnapshotForBlock($read(12)),'title')===['Beide Bereiche','Stückgut AT'],'Override leaked into sibling block');
filterCheck($read(12)['data_json']===$otherBefore['data_json'],'Sibling data changed');
// Existing takeover action must use the newly posted preference immediately.
$save([Filter::KEY=>'piece_goods']);
$data=$save([Filter::KEY=>'parcel','takeover_additional_services'=>'1']);
filterCheck(array_column($data['service_options'],'title')===['Beide Bereiche','Paket AT'],'Takeover used old automatic filter');
filterCheck($data[Filter::KEY]==='parcel','Takeover lost filter');
$post=[];
foreach($data['service_options'] as $i=>$item){
 foreach(['title','description','transit_time','price_mode','price_value','minimum_value','linked_service_option_id','price_note'] as $key)$post['service_'.$key][$i]=$item[$key];
 $post['service_price_texts'][$i]=json_encode($item['price_texts']);
 $post['service_category_codes_text'][$i]=implode(',',$item['category_codes']);
 $post['service_countries_text'][$i]=implode(',',$item['countries']);
}
$post['service_price_value'][1]='17,89';
$data=$save($post+[Filter::KEY=>'parcel']);
filterCheck($data['service_options'][1]['price_value']==='17.89','Individual price lost');
$p->exec("UPDATE offer_service_options SET title='Katalog geändert',price_value='999' WHERE id=3");
$items=Options::outputItems($read(),$data);
filterCheck(in_array('Paket AT',array_column($items,'title'),true),'Saved output reread catalog');
$pdf=App\Views\OfferServiceOptionsRenderer::pdfHtml($read(),$items,['AT'=>'Österreich']);
filterCheck(str_contains($pdf,'Paket AT')&&str_contains($pdf,'17,89')&&!str_contains($pdf,'Stückgut AT'),'PDF contents do not match selected parcel snapshot');
filterCheck($save([Filter::KEY=>''])[Filter::KEY]==='','Return to automatic lost');
$stored=$read();
foreach([['parcel'],'invalid',null,1] as $invalid){try{$save([Filter::KEY=>$invalid]);throw new LogicException('Invalid filter accepted');}catch(DomainException){filterCheck($read()===$stored,'Invalid input wrote data');}}
$transit=$read(11);$transit['data_json']=json_encode([Filter::KEY=>'parcel']);
filterCheck(Filter::value($transit)===''&&Filter::fromPost($transit,[Filter::KEY=>'parcel'])==='','Unrelated block adopted filter');
filterCheck($xp->query('//select[@data-service-filter="country" and @disabled]')->length===1,'Country filter became editable');
// Switching category must not erase copied rows that are no longer displayed.
$storedData=$data;
$storedData['service_options'][]=Options::normalizeItem(['title'=>'Verborgene FTL-Vereinbarung','price_value'=>'42','category_codes'=>['ftl']]);
$context=Filter::withData($read(),[Filter::KEY=>'parcel']);
$merged=Options::additionalOptionsFromPost($context,$storedData,$post+[Filter::KEY=>'parcel']);
filterCheck(in_array('Verborgene FTL-Vereinbarung',array_column($merged,'title'),true),'Saving visible rows deleted hidden agreement');
filterCheck(count($merged)===3,'Hidden agreement duplicated');
filterCheck($p->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn()>0,'Existing takeover audit missing');
echo "Additional-service filter: actual save/takeover/reload, parcel/standard/automatic, sibling isolation, old forms, invalid input, catalog constraints, individual price and PDF passed (authorization boundary unchanged/stubbed).\n";
}
