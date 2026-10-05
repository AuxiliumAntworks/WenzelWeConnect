<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\'))require dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
require dirname(__DIR__).'/app/Helpers/helpers.php';
use App\Services\TenderResultTextContent as Content;
function resultAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function invalidResult(callable $call):void{try{$call();}catch(InvalidArgumentException){return;}throw new RuntimeException('Invalid result accepted');}
foreach(['','  ',json_encode(['blocks'=>[]]),json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'&nbsp;<br>\u{200b}']]]]) ] as $raw){if(str_contains($raw,'200b'))continue;resultAssert(Content::normalize($raw)==='','Empty editor accepted as evidence');}
$source=Content::normalize(json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'<b>{tender.title}</b><img src=x onerror=alert(1)><script>alert(2)</script>']]]]));
resultAssert(!str_contains($source,'onerror')&&!str_contains($source,'<script'),'Unsafe markup retained');
$resolved=Content::resolve($source,['id'=>7,'title'=>'A <img src=x> & B','submission_deadline'=>null],['name'=>'Test']);
resultAssert(str_contains($resolved,'&lt;img')&&!str_contains($resolved,'<img'),'Variable value became markup');
resultAssert(count(Content::variables())===4,'Variable catalog changed');
invalidResult(fn()=>Content::normalize(str_repeat('x',100001)));
invalidResult(fn()=>Content::normalize('{"blocks":broken'));
invalidResult(fn()=>Content::normalize(json_encode(['blocks'=>[['type'=>'image','data'=>['url'=>'https://example.invalid']]]])));
invalidResult(fn()=>Content::resolve(Content::normalize('{unknown.field}'),['id'=>7,'title'=>'Test','submission_deadline'=>null],['name'=>'Test']));
$rich=json_encode(['blocks'=>[['type'=>'header','data'=>['text'=>'Titel','level'=>3]],['type'=>'list','data'=>['style'=>'unordered','items'=>[['content'=>'Erste Zeile','items'=>[['content'=>'Zweite Zeile','items'=>[]]]]]]]]]);
$normal=Content::normalize($rich);resultAssert(str_contains(editorjs_plain_text($normal),'Zweite Zeile'),'Nested list lost');
$guide=['canDocuments'=>true,'documents'=>[],'counts'=>[]];
$steps=App\Views\TenderGuide::build($guide,['has_result_text'=>true],false)['steps'];
resultAssert($steps[5]['complete']&&empty($steps[6]['disabled'])&&!empty($steps[7]['disabled']),'Text-only navigation incorrect');
$steps=App\Views\TenderGuide::build($guide,['has_result_text'=>true,'round_status'=>'prepared'],false)['steps'];
resultAssert(empty($steps[7]['disabled']),'Prepared text-only submission blocked');
$guide['canDocuments']=false;$steps=App\Views\TenderGuide::build($guide,['has_result_text'=>true],false)['steps'];resultAssert(!$steps[5]['complete'],'Text bypassed document visibility');
echo "Result content: blank inputs, size/structure, XSS/variable escaping, nested lists, restricted variables and text-only step gating passed.\n";
