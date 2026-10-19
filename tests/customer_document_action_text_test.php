<?php
declare(strict_types=1);
$root=dirname(__DIR__);$loader=require $root.'/vendor/autoload.php';$loader->setPsr4('App\\',$root.'/app');require $root.'/app/Helpers/helpers.php';
use App\Services\CustomerDocumentActionText as Text;
$checks=[];$assert=static function(bool $ok,string $name)use(&$checks){if(!$ok)throw new RuntimeException($name);$checks[]=$name;};
$doc=['customer_name'=>'Kunde <Nord> & Süd {offer.number}','offer_number'=>'AN-1','document_number'=>'DOC-1','title'=>'Titel','document_date'=>'2026-10-16'];
$plain=static function(array $blocks,string $action='approve')use($doc):array{return Text::input(['document_text_format'=>Text::FORMAT,'document_action'=>$action,'comment'=>json_encode(['blocks'=>$blocks])],$doc);};
foreach(['Text\nweitere Zeile','  Text  ','{"blocks":[{"type":"paragraph","data":{"text":"wörtliches JSON"}}]}','{customer.name}'] as $value){$input=['comment'=>$value,'mail_message'=>$value,'document_action'=>'approve'];$assert(Text::input($input,$doc)===$input,'unmarked legacy input '.$value);}
$assert($plain([['type'=>'paragraph','data'=>['text'=>'Erste <b>Zeile</b><br>Zweite &amp; dritte']],['type'=>'header','data'=>['text'=>'Überschrift']]])['comment']==="Erste Zeile\nZweite & dritte\n\nÜberschrift",'inline text, explicit line break and paragraph');
$assert($plain([['type'=>'paragraph','data'=>['text'=>'{customer.name} / {{document.number}} / {unknown}']]])['comment']==='Kunde <Nord> & Süd {offer.number} / DOC-1 / {unknown}','resolved values literal and single pass; unknown unchanged');
$assert($plain([['type'=>'list','data'=>['style'=>'ordered','meta'=>['start'=>3],'items'=>[['content'=>'Drei','items'=>[['content'=>'Unterpunkt','items'=>[]]]],['content'=>'Vier','items'=>[]]]]]])['comment']==="3. Drei\n  1. Unterpunkt\n4. Vier",'ordered nested list and starting number');
$assert($plain([['type'=>'list','data'=>['style'=>'checklist','items'=>[['content'=>'Erledigt','meta'=>['checked'=>true]],['content'=>'Offen']]]]])['comment']==="☑ Erledigt\n☐ Offen",'checklist state');
$assert($plain([['type'=>'list','data'=>['style'=>'unordered','items'=>['Alt','Zwei']]]])['comment']==="• Alt\n• Zwei",'legacy list data');
foreach([['blocks'=>'bad'],['blocks'=>[['type'=>'image','data'=>['url'=>'https://example.invalid']]]],['blocks'=>[['type'=>'paragraph','data'=>['text'=>[]]]]]] as $invalid){$failed=false;try{Text::input(['document_text_format'=>Text::FORMAT,'comment'=>json_encode($invalid)],$doc);}catch(RuntimeException){$failed=true;}$assert($failed,'malformed or unsupported blocks rejected');}
foreach(['release_and_send','send_contact'] as $action){$failed=false;try{Text::input(['document_text_format'=>Text::FORMAT,'document_action'=>$action,'mail_message'=>'{"blocks":[]}'],$doc);}catch(RuntimeException){$failed=true;}$assert($failed,'empty required message '.$action);}
$assert($plain([])['comment']==='','optional comment can remain empty');
$assert(Text::input(['document_text_format'=>Text::FORMAT,'mail_message'=>'Plain fallback {document.number}'],$doc)['mail_message']==='Plain fallback DOC-1','no-JS fallback');
foreach(['{"blocks":[]}', '{customer.name}', '<b>Wörtlicher Text</b> & Zeile'."\n".'Zwei'] as $value) {
 $recovery=new App\Views\CustomerDocumentRecoveryInput(['document_action'=>'send_internal','mail_message'=>$value]);
 $result=Text::input(['document_text_format'=>$recovery->format('send_internal'),'document_action'=>'send_internal','mail_message'=>$recovery->editor('send_internal','mail_message')],$doc);
 $assert($result['mail_message']===$value,'recovered literal editor roundtrip '.$value);
}
$catalog=Text::catalog();$tokens=array_column($catalog,'token');$assert(in_array('{customer.name}',$tokens,true)&&in_array('{document.number}',$tokens,true),'document variable selection');
$assert(!array_intersect($tokens,['{user.name}','{user.signature}','{page.break}','{document.place}']),'unsupported context values excluded');
$assert(count(array_diff($tokens,array_keys(App\Services\CustomerDocumentService::templateVariables($doc))))===0,'every offered variable has resolver');
echo json_encode(['count'=>count($checks),'passed'=>$checks],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
