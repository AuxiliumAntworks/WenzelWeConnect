<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Services/NewsLinkService.php';
use App\Services\NewsLinkService as Link;
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
foreach(['https://example.test/path?a=1&b=2#anchor','http://example.test','HTTPS://example.test/a', 'https://example.test/?q=%22test%22'] as $url)check(Link::normalize(' '.$url.' ')===$url,'Accepted URL');
check(Link::normalize('  ')==='','Optional blank');
foreach(['javascript:alert(1)','data:text/html,abc','//example.test','/system/news',"https://example.test/\nfoo",'https://example.test\\@evil.test','https://user:password@example.test','https://example.test/'.str_repeat('a',2048),[],null,5] as $url){
 try{Link::normalize($url);throw new RuntimeException('Accepted invalid URL');}catch(InvalidArgumentException){}
 check(Link::forDisplay($url)==='','Invalid stored URL hidden');
}
function e(string $s):string{return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
$news=['link_url'=>'https://example.test/?a=1&b=%22test%22'];ob_start();require dirname(__DIR__).'/app/Views/news/link.php';$html=ob_get_clean();
check(str_contains($html,'target="_blank"')&&str_contains($html,'rel="noopener noreferrer"')&&str_contains($html,'&amp;b='),'Escaped link, new tab and opener isolation');
$news=[];ob_start();require dirname(__DIR__).'/app/Views/news/link.php';check(trim(ob_get_clean())==='','No link for old news');
echo "PASS: optional HTTP(S) URL validation, unsafe targets rejected, escaping, new tab, old news\n";
