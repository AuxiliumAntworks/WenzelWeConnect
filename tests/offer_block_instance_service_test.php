<?php
declare(strict_types=1);
require __DIR__.'/support/offer_block_instance_bootstrap.php';

use App\Services\OfferBlockInstanceService as Instances;

$pdo = instanceTestPdo();
$ambientBefore = instanceTestRows($contactPdo);
$GLOBALS['pdfGenerationActor'] = 999;
$template = instanceTestTemplate([],['custom'=>['unicode'=>'Grüße & Süd','zero'=>0,'enabled'=>false]]);
Instances::create($pdo,$template,10,110,77,'ab Seite 3');
$row = instanceTestRows($pdo)[0];
$data = json_decode($row['data_json'],true,flags:JSON_THROW_ON_ERROR);
orderingAssertSame([10,5,'custom.text','Größe & Grüße','ab Seite 3',110,345,77,77],array_map(fn($k)=>$row[$k],['offer_id','block_id','block_code','title','page_hint','sort_order','document_sort_order','created_by','updated_by']),'Instance identity, ordering, title fallback or explicit actor changed.');
orderingAssertSame(['general','general','logistics','2.3','open',1,0],array_map(fn($k)=>$row[$k],['structure_area','group_code','sector_code','display_number','edit_status','page_break_before','page_break_after']),'Optional template metadata changed.');
orderingAssertSame(['unicode'=>'Grüße & Süd','zero'=>0,'enabled'=>false],$data['custom'],'Unknown nested template data was lost.');
orderingAssertSame(['right','before',false],[$data['text_align'],$data['page_break_mode'],$data['keep_together']],'Default alignment/page flow changed.');
orderingAssertSame($ambientBefore,instanceTestRows($contactPdo),'Instance creation used the ambient database.');

$explicit = instanceTestTemplate(['id'=>6,'default_title'=>'Eigener Titel'],['text_align'=>'center','page_break_mode'=>'after','keep_together'=>false]);
Instances::create($pdo,$explicit,11,120,78);
$otherBefore = instanceTestRows($pdo)[1];
$explicitData = Instances::data($pdo,(int)$otherBefore['id']);
orderingAssertSame(['center','after',false],[$explicitData['text_align'],$explicitData['page_break_mode'],$explicitData['keep_together']],'Explicit JSON layout values were overwritten by template columns.');
Instances::setValue($pdo,(int)$row['id'],'dimension',['length'=>'125,5','width'=>null]);
$updated = Instances::data($pdo,(int)$row['id']);
orderingAssertSame($data['custom'],$updated['custom'],'A single-field write erased unrelated data.');
orderingAssertSame(['length'=>'125,5','width'=>null],$updated['dimension'],'A JSON write changed decimal text or null values.');
orderingAssertSame($otherBefore,instanceTestRows($pdo)[1],'A JSON write changed another instance/offer.');
orderingAssertSame(77,instanceTestRows($pdo)[0]['updated_by'],'The historical single-field write unexpectedly changed its actor metadata.');
$before = instanceTestRows($pdo);
Instances::setValue($pdo,0,'ignored','value');
Instances::setValue($pdo,(int)$row['id'],'','value');
Instances::setValue($pdo,9999,'missing','value');
orderingAssertSame($before,instanceTestRows($pdo),'Invalid IDs or an empty key changed storage.');
foreach (['', 'not-json', 'null', '42'] as $raw) {
    $pdo->prepare('UPDATE offer_block_instances SET data_json=? WHERE id=?')->execute([$raw,$row['id']]);
    orderingAssertSame([],Instances::data($pdo,(int)$row['id']),'Malformed/scalar historical JSON did not read as empty data.');
    Instances::setValue($pdo,(int)$row['id'],'value','Österreich');
    orderingAssertSame(['value'=>'Österreich'],Instances::data($pdo,(int)$row['id']),'Writing malformed historical JSON did not retain the new value.');
}

foreach ([
    ['logistics.payment_terms','free_text','complete','customer_payment_terms'],
    ['wenzel.contact_group','contact_group','complete',null],
    ['wenzel.contact_placeholder','contact_placeholder','complete','company_contact'],
    ['wenzel.booking_contact_placeholder','contact_placeholder','complete','booking_contact'],
    ['wenzel.contact_persons_placeholder','contact_placeholder','open','contact_persons'],
] as [$code,$editor,$status,$source]) {
    $block = instanceTestTemplate(['code'=>$code,'name'=>$code],['contact_child_ids'=>[12,13],'contact_child_ids_touched'=>false]);
    Instances::create($pdo,$block,10,200,79);
    $created = array_slice(instanceTestRows($pdo),-1)[0];
    $values = json_decode($created['data_json'],true,flags:JSON_THROW_ON_ERROR);
    orderingAssertSame($editor,$values['editor'],'A special block acquired the wrong editor.');
    orderingAssertSame($status,$created['edit_status'],'A special block acquired the wrong edit status.');
    if ($code==='logistics.payment_terms') {
        orderingAssertSame('{offer.payment_terms_content}',$created['content'],'Payment terms no longer use the current customer terms placeholder.');
        orderingAssertSame(['customer_payment_terms','variables','complete',true],[$values['system_content'],$values['content_mode'],$values['default_edit_status'],$values['loaded_from_block']],'Payment terms lost their system flags.');
    } elseif ($editor==='contact_group') {
        orderingAssertSame([[12,13],false,true],[$values['contact_child_ids'],$values['contact_child_ids_touched'],$values['loaded_from_block']],'Contact group selection changed.');
    } else {
        orderingAssertSame([true,$source,true],[$values['is_locked'],$values['placeholder_source'],$values['loaded_from_block']],'Contact placeholder lost its lock/source flags.');
    }
}

$legacy = instanceTestPdo(false);
Instances::create($legacy,$template,20,50,null);
$legacyRow = instanceTestRows($legacy)[0];
orderingAssertSame([20,'custom.text',50,null,null],array_map(fn($k)=>$legacyRow[$k],['offer_id','block_code','sort_order','created_by','page_hint']),'Legacy schema or nullable actor stopped working.');
contactRoleAssert(!array_key_exists('edit_status',$legacyRow),'Optional columns were silently created.');
$before = instanceTestRows($pdo);
$pdo->beginTransaction();
Instances::create($pdo,$template,10,999,80);
Instances::setValue($pdo,(int)$row['id'],'rollback',true);
contactRoleAssert($pdo->inTransaction(),'Instance service committed the caller transaction.');
$pdo->rollBack();
orderingAssertSame($before,instanceTestRows($pdo),'Caller rollback did not undo instance writes.');
$missing = new ContactTestPdo();
orderingAssertSame([],Instances::data($missing,1),'Read failure no longer returns empty data.');
Instances::setValue($missing,1,'test','value');
$thrown = false;
try { Instances::create($missing,$template,10,1,80); } catch (PDOException) { $thrown = true; }
contactRoleAssert($thrown,'Creation must propagate a database failure to its caller.');
echo "offer block instance service test passed\n";
