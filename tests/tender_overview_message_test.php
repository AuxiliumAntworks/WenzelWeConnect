<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
require dirname(__DIR__).'/app/Helpers/helpers.php';
require __DIR__.'/support/tender_overview_fixture.php';
function checkMessage(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$report=tenderOverviewFixture();$report['tender']['customer_name']='<script>Customer</script> & Co';
$editor=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'<b>Hallo</b> {customer.name} – {tender.title}<br>{tender.deadline}<script>alert(1)</script> <a href="javascript:alert(1)">bad</a> <a href="https://example.invalid/info">Information</a> <a href="mailto:test@example.invalid">Mail</a>']],['type'=>'list','data'=>['style'=>'unordered','items'=>[['content'=>'{documents.count} Dateien','items'=>[]]]]]]],JSON_THROW_ON_ERROR);
$content=App\Services\TenderOverviewMessage::render('Übersicht {tender.id}',$editor,$report);
checkMessage($content['subject']==='Übersicht 125'&&$content['html'],'Subject or HTML mode');
foreach(['<b>Hallo</b>','&lt;script&gt;Customer&lt;/script&gt;','09.10.2026 12:00 Uhr','3 Dateien','Ausschreibung in WeConnect öffnen'] as $needle)checkMessage(str_contains($content['body'],$needle),'Missing rendered content '.$needle);
checkMessage(!str_contains($content['body'],'<script>')&&!str_contains($content['body'],'javascript:'),'Unsafe editor HTML');
$dom=new DOMDocument();@$dom->loadHTML($content['body']);
checkMessage($dom->getElementsByTagName('a')->length===3,'Safe editor links were lost');
foreach($dom->getElementsByTagName('a') as $a){if(str_starts_with($a->getAttribute('href'),'mailto:'))checkMessage(!$a->hasAttribute('style'),'Mailto rewritten');else checkMessage(str_contains($a->getAttribute('style'),'display:inline-block'),'Link not styled as button');}
$plain=App\Services\TenderOverviewMessage::render('Plain','<b>literal</b> {tender.id}',$report);checkMessage(str_contains($plain['body'],'&lt;b&gt;literal&lt;/b&gt; 125'),'Plain fallback interpreted HTML');
foreach([['{tender.title}',str_repeat('a',260),''],['Valid','Title',str_repeat('a',10001)]] as [$subject,$title,$body]){try{$r=$report;$r['tender']['title']=$title;App\Services\TenderOverviewMessage::render($subject,$body,$r);throw new RuntimeException('Length limit accepted');}catch(InvalidArgumentException){}}
if(isset($argv[1]))file_put_contents($argv[1],$content['body']);
echo "Overview message: shared rich editor, variables, formatting, list, escaping, unsafe links, mail buttons, plain fallback and resolved limits passed.\n";
