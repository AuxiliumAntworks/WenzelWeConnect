<?php
declare(strict_types=1);
require __DIR__.'/support/offer_communication_bootstrap.php';
use App\Services\PhoneClearLineService as CL;
$values=['{user.phone}'=>'','{user.mobile}'=>'+43 664 123'];
$cases=[
 ['A\nTelefon: {user.phone.cl}\nB','A\nB'],
 ['Telefon: {user.phone.cl}\nB','B'],
 ['A\nTelefon: {user.phone.cl}','A'],
 ['Telefon: {user.phone.cl}',''],
 ['A\nTelefon: {user.phone.cl}\nMobil: {user.mobile.cl}\nB','A\nMobil: {user.mobile}\nB'],
 ['<p>A</p><p>Telefon: <b>{user.phone.cl}</b></p><p>B</p>','<p>A</p><p>B</p>'],
 ['<div>A<br>Telefon: <b>{user.phone.cl}</b><br>B</div>','<div>A<br>B</div>'],
 ['<div>A<br>Telefon: {user.phone.cl}</div>','<div>A</div>'],
 ['<div>Telefon: {user.phone.cl}<br>B</div>','<div>B</div>'],
 ['<div><span>A<br>Telefon: {user.phone.cl}<br>B</span></div>','<div><span>A<br>B</span></div>'],
 ['<p>Tel: <a href="tel:{user.phone.cl}">{user.phone}</a></p><p>B</p>','<p>B</p>'],
 ['<table><tr><td>Telefon:</td><td>{user.phone.cl}</td><td>Behalten</td></tr></table>','<table><tr><td>Telefon:</td><td></td><td>Behalten</td></tr></table>'],
 ['<table><tr><td>A<br>T: {user.phone.cl}<br>B</td><td>Bleibt</td></tr></table>','<table><tr><td>A<br>B</td><td>Bleibt</td></tr></table>'],
 ['<p>Telefon: {user.phone}</p>','<p>Telefon: {user.phone}</p>'],
 ['<p>Mobil: {user.mobile.cl}</p>','<p>Mobil: {user.mobile}</p>'],
 ['<p>A {user.phone.cl} / {user.mobile.cl}</p>',''],
 ['<p>{{user.phone.cl}}</p><p>{{user.mobile.cl}}</p>','<p>{user.mobile}</p>'],
];
foreach($cases as [$input,$expected])mailSame(str_replace('\\n',"\n",$expected),CL::prepare(str_replace('\\n',"\n",$input),$values),'Clear line: '.$input);
mailSame('Tel: {user.phone.cl}',CL::prepare('Tel: {user.phone.cl}',[]),'Unknown user context preserved');
mailSame('Tel: {user.phone}',CL::prepare('Tel: {user.phone.cl}',['{user.phone}'=>'0']),'Zero is a value');
mailSame('',CL::prepare('Tel: {user.phone.cl}',['{user.phone}'=>" \t\u{a0}"]),'Whitespace counts as empty');
$editor=['time'=>42,'blocks'=>[
 ['id'=>'keep','type'=>'paragraph','data'=>['text'=>'A']],
 ['id'=>'remove','type'=>'paragraph','data'=>['text'=>'Telefon: {user.phone.cl}']],
 ['id'=>'list','type'=>'list','data'=>['style'=>'unordered','items'=>['A','T: {user.phone.cl}',['content'=>'T: {user.phone.cl}','items'=>['Kind behalten']],'B']]],
 ['id'=>'table','type'=>'table','data'=>['content'=>[['Telefon:','{user.phone.cl}','B']]]],
]];
$result=json_decode(CL::prepare(json_encode($editor),$values),true);
mailSame(42,$result['time'],'Editor metadata preserved');mailSame(['keep','list','table'],array_column($result['blocks'],'id'),'Empty paragraph removed');
mailSame(['A','Kind behalten','B'],$result['blocks'][1]['data']['items'],'List line removed and children retained');
mailSame([['Telefon:','','B']],$result['blocks'][2]['data']['content'],'Table shape preserved');
echo "Phone clear-line plain/HTML/Editor.js contract: passed\n";
$tpl=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Vorher']],['type'=>'paragraph','data'=>['text'=>'Telefon: {user.phone.cl}']],['type'=>'paragraph','data'=>['text'=>'Nachher']]]]);
mailSame("Vorher\n\nNachher",App\Services\MailEditorService::plainWithMap($tpl,$values,true),'Editor plain mail removes entire paragraph without extra gap');
$html=App\Services\MailEditorService::htmlWithMap($tpl,$values);
mailCheck(!str_contains($html,'Telefon:') && !str_contains($html,'.cl}') && str_contains($html,'Nachher'),'Editor HTML mail clears line');
$signature=App\Views\UserSignatureRenderer::html(['phone'=>'','mobile'=>'+43 664 123'],'<div>T: {user.phone.cl}<br>M: {user.mobile.cl}<br>E: person@example.invalid</div>');
mailSame('<div>M: +43 664 123<br>E: person@example.invalid</div>',$signature,'Personal signature preserves remaining lines');
$rich=new ReflectionMethod(App\Services\NewsletterService::class,'renderRichText');
$newsletter=(new ReflectionClass(App\Services\NewsletterService::class))->newInstanceWithoutConstructor();
foreach([true,false] as $signatureContext){
 $html=$rich->invoke($newsletter,'<p>T: {user.phone.cl}</p><p>M: {user.mobile.cl}</p>',['signature_values'=>['phone'=>'','mobile'=>'+43 664 123']],$signatureContext);
 mailCheck(!str_contains($html,'T:')&&str_contains($html,'M: +43 664 123'),'Newsletter clears line in text/signature context');
}
$pdo=communicationFixture();
App\Services\SignatureTemplateService::saveTemplateHtml($pdo,'<p>T: {user.phone.cl}</p><p>M: {user.mobile.cl}</p>');
mailSame('<p style="margin:0 0 8px 0; line-height:1.45;">M: +43 664 123</p>',App\Services\SignatureTemplateService::renderHtml($pdo,['phone'=>'','mobile'=>'+43 664 123']),'Saved and reloaded signature respects clear line');
echo "Clear-line mail, signature, newsletter and persisted template integration: passed\n";

$submission=App\Services\TenderSubmissionMessage::values([],[],[],['phone'=>'','mobile'=>'+43 664 123'],[],[],$pdo);
mailSame('+43 664 123',$submission['{user.mobile}'],'Submission mail shares canonical mobile variable');
mailSame('Mobil: +43 664 123',CL::replace("Telefon: {user.phone.cl}\nMobil: {user.mobile.cl}",$submission),'Submission phone clear-line map');
mailSame('A' . "\r\n" . 'B',CL::prepare("A\r\nTel: {user.phone.cl}\r\nB",$values),'CRLF lines retained');
$editor=['blocks'=>[['type'=>'list','data'=>['items'=>[]]],['type'=>'paragraph','data'=>['text'=>'{user.phone.cl}']]]];
$cleared=json_decode(CL::prepare(json_encode($editor),$values),true);
mailSame([['type'=>'list','data'=>['items'=>[]]]],$cleared['blocks'],'Unrelated empty list is preserved');
