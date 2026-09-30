<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\MailOfferNoteService as Notes;
function noteCheck(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);}
$document=['time'=>1790708533652,'blocks'=>[
    ['id'=>'p1','type'=>'paragraph','data'=>['text'=>'KI-Auswertung der Kundenanfrage<br>Transport &amp; Rückfragen {unverändert}.']],
    ['id'=>'p2','type'=>'paragraph','data'=>['text'=>'Ursprungsmail<br>Von: fixture@example.invalid']],
    ['id'=>'list1','type'=>'list','data'=>['style'=>'unordered','items'=>['Ware A','Ware B']]],
    ['id'=>'table1','type'=>'table','data'=>['withHeadings'=>false,'content'=>[['Maße','120 × 80']]]],
],'version'=>'2.31.6'];
$raw=json_encode($document,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
$template=['id'=>2,'name'=>'Standard Spot'];
$saved=Notes::withTemplate($raw,$template);$decoded=json_decode($saved,true,512,JSON_THROW_ON_ERROR);
noteCheck(array_slice($decoded['blocks'],0,4)===$document['blocks'],'Editor content/formatting/IDs were changed');
noteCheck($decoded['time']===$document['time']&&$decoded['version']===$document['version'],'Editor metadata lost');
noteCheck($decoded['blocks'][4]['data']['text']==='Angebotsvorlage: Standard Spot (#2)','Template is not an editor paragraph');
$text=editorjs_plain_text($saved);
noteCheck(str_contains($text,"KI-Auswertung der Kundenanfrage\nTransport & Rückfragen")&&str_contains($text,'Ursprungsmail')&&str_contains($text,'Angebotsvorlage: Standard Spot (#2)'),'Readable note or original mail missing');
noteCheck(!str_contains($text,'"blocks"')&&!str_contains($text,'<br>'),'Raw JSON/HTML remains visible');
foreach(["\n", "\r\n", "\n&#x20;       ", "\n&nbsp; "] as $separator){
    $broken=$raw.$separator.'Angebotsvorlage: Standard Spot (#2)';
    $repaired=Notes::normalize($broken);
    noteCheck(json_decode($repaired,true)===$decoded,'Known broken stored note not recovered');
    noteCheck(Notes::normalize($repaired)===$repaired,'Repeated reads duplicate or mutate note');
    noteCheck(!str_contains(editorjs_plain_text($repaired),'&#x20;'),'Escaped whitespace remains in display');
}
foreach([$raw,'Normale Notiz <wörtlicher Text>','{"key":"value"}' . "\nAngebotsvorlage: Standard Spot (#2)",$raw."\nAndere Ergänzung",'{invalid json}' . "\nAngebotsvorlage: Standard Spot (#2)"] as $other){
    noteCheck(Notes::normalize($other)===$other,'Unrelated/corrupt stored content changed');
}
$hostile=Notes::withTemplate($raw,['id'=>2,'name'=>'<img src=x onerror=alert(1)> & Test']);
noteCheck(str_contains(json_decode($hostile,true)['blocks'][4]['data']['text'],'&lt;img'),'Template name becomes HTML');
noteCheck(!str_contains(editorjs_html($hostile),'<img src=x'),'Unsafe template HTML rendered');
noteCheck(Notes::withTemplate("Notiz\nzweite Zeile",$template)==="Notiz\nzweite Zeile\n\nAngebotsvorlage: Standard Spot (#2)",'Plain note fallback changed');
echo "Mail offer notes: valid editor storage, complete blocks/metadata, readable text, exact legacy repair, idempotence, plaintext and escaping passed.\n";
