<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function render(int $tenant,string $state):string {
    $html=shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/support/lead_calendar_preview.php').' '.$tenant.' '.escapeshellarg($state));
    check(is_string($html)&&str_contains($html,'Lead-Kalender'),'Renderer failed');return $html;
}
foreach(['filled','empty']as$state){
    $legacy=render(0,$state);$bound=render(2,$state);$doc=new DOMDocument();@$doc->loadHTML($bound);$xp=new DOMXPath($doc);
    foreach($xp->query('//a[@href]')as$link){$url=$link->getAttribute('href');if(!str_starts_with($url,'/system/'))continue;parse_str(parse_url($url,PHP_URL_QUERY)??'',$q);check(($q['tenant']??null)==='2','Calendar link lost source tenant: '.$url);}
    check($xp->query('//form[@method="get"]//input[@name="tenant" and @value="2"]')->length===1,'Calendar GET filter lost tenant');
    check($xp->query('//*[contains(@class,"w-calendar-event-title")]')->length===($state==='empty'?0:5),'Daily limit changed');
    check($xp->query('//a[@class="w-calendar-more"]')->length===($state==='empty'?0:1),'More link changed');
    $normalized=preg_replace('~<input type="hidden" name="tenant" value="2">~','',$bound);
    $normalized=preg_replace('~(?:\?|&amp;)tenant=2(?=["#])~','',$normalized);
    check($normalized===$legacy,'Tenant binding changed visible calendar markup');
}
// Error return uses the same captured context without changing its existing markup.
function e($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function page_start(...$args):void{}
function page_end():void{}
$backUrl=App\Tenancy\LeadRequestContext::urlFor('/system/leads/show?id=17',new App\Tenancy\LeadRecordAccess(new PDO('sqlite::memory:'),1,2));
$leadId=17;$message='Synthetischer Fehler';$reference='TEST';ob_start();require dirname(__DIR__).'/app/Views/leads/pdf-error.php';$error=ob_get_clean();
check(str_contains($error,'href="/system/leads/show?id=17&amp;tenant=2"'),'PDF error return lost tenant');
echo "Calendar navigation: all links/filter retain tenant, categories/daily limit/empty state/visible markup unchanged, PDF error return bound.\n";
