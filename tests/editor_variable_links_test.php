<?php
declare(strict_types=1);
require __DIR__.'/support/offer_communication_bootstrap.php';
use App\Services\{EditorLinkService as Links,MailEditorService,NewsletterService,SignatureTemplateService};
$map=['{company.website}'=>'www.example.test','{company.url}'=>'https://www.example.test/path?a=1&b=2','{user.mobile}'=>'+43 664 123-45'];
$source='<p><a href="{company.url}">{company.website}</a><br><a href="tel:{user.mobile}">{user.mobile}</a></p>';
foreach([$source,json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>$source]]]])] as $template){
 $html=MailEditorService::htmlWithMap($template,$map);
 mailCheck(str_contains($html,'href="https://www.example.test/path?a=1&amp;b=2"'),'Company URL survives replacement and escaping');
 mailCheck(str_contains($html,'href="tel:+4366412345"'),'Phone URI is dialable');
 mailCheck(str_contains($html,'>+43 664 123-45</a>')&&str_contains($html,'>www.example.test</a>'),'Link labels retain original values');
}
foreach(['javascript:alert(1)','data:text/html,xxx','https://safe.test/" onclick="bad','tel:','tel:abc',"https://safe.test/\r\nX"] as $bad) mailSame('',Links::safeTarget($bad),'Invalid destination rejected');
foreach(['{company.url}','http://{company.url}','http://%7Bcompany.url%7D'] as $target) {
 $result=Links::resolve('<a href="'.$target.'">Text</a>',$map);
 mailCheck(str_contains($result,'href="https://www.example.test/'),'Editor URL prefix removed');
}
foreach(['','javascript:alert(1)','https://safe.test/" onclick="bad'] as $bad) {
 $html=MailEditorService::htmlWithMap('<a href="{company.url}">Firma</a>',['{company.url}'=>$bad]);
 mailSame('<a>Firma</a>',$html,'Empty or invalid variable target is not clickable');
}
$html=MailEditorService::htmlWithMap('<p><a href="tel:{user.mobile.cl}">{user.mobile.cl}</a></p><p>Ende</p>',['{user.mobile}'=>'']);
mailSame('<p>Ende</p>',$html,'Clear line works before resolving links');
$values=['website'=>'www.example.test','url'=>'https://www.example.test/path?a=1&b=2','mobile'=>'+43 664 123-45'];
$pdo=communicationFixture();SignatureTemplateService::saveTemplateHtml($pdo,$source);
$html=SignatureTemplateService::renderHtml($pdo,$values);
mailCheck(str_contains($html,'href="tel:+4366412345"')&&!str_contains($html,'{company.'),'Saved personal signature resolves canonical aliases and targets');
$newsletter=(new ReflectionClass(NewsletterService::class))->newInstanceWithoutConstructor();
$sanitize=new ReflectionMethod(NewsletterService::class,'sanitizeRichText');
$saved=$sanitize->invoke($newsletter,$source);
mailCheck(str_contains($saved,'href="{company.url}"')&&str_contains($saved,'href="tel:{user.mobile}"'),'Newsletter save keeps variable targets');
$render=new ReflectionMethod(NewsletterService::class,'renderRichText');
foreach([true,false] as $signature){
 $html=$render->invoke($newsletter,$saved,['signature_values'=>$values],$signature);
 mailCheck(str_contains($html,'href="tel:+4366412345"')&&str_contains($html,'href="https://www.example.test/path?a=1&amp;b=2"'),'Newsletter output resolves stored links');
}
$list=json_encode(['blocks'=>[['type'=>'list','data'=>['style'=>'ordered','items'=>[$source]]]]]);
$html=MailEditorService::htmlWithMap($list,$map);
mailCheck(str_contains($html,'href="tel:+4366412345"'),'Editor list retains safe links');
echo "Variable links: stored targets, labels, Editor.js/HTML/list/signature/newsletter, escaping, empty/unsafe values and clear-line passed\n";
$tricky='<a title="literal href=\'{company.url}\' >" href=\'{company.url}\'>Firma</a>';
$resolved=Links::resolve($tricky,$map);
mailCheck(str_contains($resolved,'href="https://www.example.test/path?a=1&amp;b=2"'),'Quoted neighboring attributes cannot hide actual link');
mailSame('https://example.test/österreich',Links::safeTarget('https://example.test/österreich'),'Unicode URL paths remain supported');
mailSame('www.example.test',html_entity_decode(strip_tags($render->invoke($newsletter,'{company.website}',['signature_values'=>$values],false))),'Newsletter plain canonical website resolves');

mailCheck(str_contains(Links::resolve('<A HREF={company.url}>Firma</A>',$map),'href="https://www.example.test/'),'Unquoted and uppercase link attributes resolve');

// Removing an empty .cl line serializes neighboring URI attributes through DOMDocument.
$contactMap = $map + ['{user.phone}'=>'', '{user.email}'=>'fixture@example.test'];
$contactSource = '<a href="tel:{user.mobile}">{user.mobile.cl}</a><br>Festnetz: <a href="tel:{user.phone}">{user.phone.cl}</a><br><a href="mailto:{user.email}">{user.email}</a>';
foreach ([$contactSource, json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>$contactSource]]]]), json_encode(['blocks'=>[['type'=>'list','data'=>['style'=>'unordered','items'=>[$contactSource]]]]])] as $template) {
 $html = MailEditorService::htmlWithMap($template, $contactMap);
 mailCheck(str_contains($html, 'href="tel:+4366412345"'), 'Neighboring mobile link survives clear-line DOM serialization');
 mailCheck(str_contains($html, 'href="mailto:fixture@example.test"'), 'Neighboring email link survives clear-line DOM serialization');
 mailCheck(!str_contains($html, 'Festnetz:') && !str_contains($html, '%7B'), 'Empty line removed without leaving encoded variables');
}
foreach (['tel:{user.mobile}'=>'tel:+4366412345', 'mailto:{user.email}'=>'mailto:fixture@example.test'] as $target=>$expected) {
 foreach ([$target, str_replace(['{','}'], ['%7B','%7D'], $target), str_replace(['{','}'], ['%7b','%7d'], $target)] as $encoded) {
  mailSame($target, Links::safeTarget($encoded, true), 'Encoded variable target retained before substitution');
  mailCheck(str_contains(Links::resolve('<a href="'.$encoded.'">Kontakt</a>', $contactMap), 'href="'.$expected.'"'), 'Encoded phone and email resolve');
 }
}
mailSame('mailto:fixture@example.test?subject=Hello%20world', Links::templateTarget('mailto:fixture@example.test?subject=Hello%20world'), 'Literal URI encoding preserved');
mailCheck(!str_contains(Links::resolve('<a href="mailto:%7Buser.email%7D">Mail</a>', ['{user.email}'=>'invalid']), 'href='), 'Invalid encoded email target rejected');
mailCheck(!str_contains(Links::resolve('<a href="tel:%7Buser.mobile%7D">Telefon</a>', ['{user.mobile}'=>'']), 'href='), 'Empty encoded phone target rejected');
echo "Phone/email links with clear-line DOM serialization and encoded targets passed\n";

$landlineHtml=MailEditorService::htmlWithMap(json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>$contactSource]]]]), ['{user.phone}'=>'+43 316 123-45','{user.mobile}'=>'','{user.email}'=>'fixture@example.test']);
mailCheck(str_contains($landlineHtml,'href="tel:+4331612345"')&&str_contains($landlineHtml,'href="mailto:fixture@example.test"'),'Empty mobile line retains landline and email links');
foreach (['tel:%7B%7Buser.mobile%7D%7D'=>'tel:+4366412345','mailto:%7B%7Buser.email%7D%7D'=>'mailto:fixture@example.test'] as $target=>$expected) {
 mailCheck(str_contains(Links::resolve('<a href="'.$target.'">Kontakt</a>',App\Services\OfferTextVariableService::withBraceAliases($contactMap)), 'href="'.$expected.'"'), 'Encoded double-brace aliases resolve');
}
