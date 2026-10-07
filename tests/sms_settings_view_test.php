<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Admin/Ui.php';
require dirname(__DIR__).'/app/Services/LinkMobilitySmsClient.php';
function e(string $value):string{return htmlspecialchars($value,ENT_QUOTES,'UTF-8');}
function page_back_action(...$args):void{}
function page_start(...$args):void{}
function page_end():void{}
function csrf_field():string{return '<input type="hidden" name="_csrf" value="synthetic">';}
function icon(...$args):string{return '';}
function verify(bool $value,string $message):void{if(!$value)throw new RuntimeException($message);}
foreach(['alphanumeric','international'] as $type){
 $values=['enabled'=>1,'test_mode'=>1,'endpoint'=>'https://api.linkmobility.eu','has_token'=>true,'sender'=>'','sender_type'=>$type,'max_segments'=>3];
 $tenant=1;$contexts=[['id'=>1,'name'=>'Synthetic Tenant']];$fields=['context'=>'synthetic','signature'=>'synthetic'];$error='';$_GET=[];
 ob_start();require dirname(__DIR__).'/app/Views/sms/settings.php';$html=ob_get_clean();
 $doc=new DOMDocument();libxml_use_internal_errors(true);$doc->loadHTML('<?xml encoding="utf-8" ?>'.$html);$xpath=new DOMXPath($doc);
 $sender=$xpath->query('//*[@id="sms-sender"]')->item(0);
 verify($sender->hasAttribute('required')===($type==='international'),'Server rendered wrong sender requirement');
 $options=$xpath->query('//*[@id="sms-sender-type"]/option');
 verify($options->length===2&&trim($options->item(0)->textContent)==='Dynamischer Absender'&&trim($options->item(1)->textContent)==='Rufnummer','Sender choices mismatch');
 $selected=$xpath->query('//*[@id="sms-sender-type"]/option[@selected]')->item(0);
 verify($selected->getAttribute('value')===$type,'Saved selection lost');
 $script=$xpath->query('//script[@defer]')->item(0);$hash=substr(hash_file('sha256',dirname(__DIR__).'/public/assets/admin/sms-settings.js'),0,16);
 verify($script->getAttribute('src')==='/assets/admin/sms-settings.js?v='.$hash,'Missing asset content hash');
 verify($xpath->query('//input[@name="token"]')->item(0)->getAttribute('value')==='','View exposes token');
}
echo "SMS settings view: both choices, initial requirement, selected mode, token omission and asset hash passed.\n";
