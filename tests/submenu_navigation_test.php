<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
$html=App\Views\SubmenuLinkRenderer::item('/admin/offers?scope=mine&name=%C3%96','Größe & <Test>','file-text',true);
$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xp=new DOMXPath($dom);
$links=$xp->query('//li/a');
if($links->length!==2||$xp->query('//a//a')->length)throw new RuntimeException('Two sibling links required');
if($links[0]->hasAttribute('target')||$links[1]->getAttribute('target')!=='_blank'||$links[1]->getAttribute('rel')!=='noopener')throw new RuntimeException('Separate navigation target semantics');
if($links[0]->getAttribute('href')!==$links[1]->getAttribute('href'))throw new RuntimeException('Target including query preserved');
if(!str_contains($html,'Größe &amp; &lt;Test&gt;')||!str_contains($html,'uk-active'))throw new RuntimeException('Escaping and active state');
if($links[1]->getAttribute('aria-label')!=='Größe & <Test> – In neuem Tab öffnen')throw new RuntimeException('Accessible link label');
$fixture=__DIR__.'/support/submenu_navigation_page.php';
foreach (['','restricted=1'] as $query) {
    $output=[];$code=0;
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($fixture).' '.escapeshellarg($query),$output,$code);
    if ($code!==0) { throw new RuntimeException('Navigation fixture failed'); }
    $nav=new DOMDocument();@$nav->loadHTML('<?xml encoding="UTF-8">'.implode("\n",$output));$xpath=new DOMXPath($nav);
    $target='a[@href="/admin/transport-requests/create"]';
    $expected=$query===''?2:0;
    if ($xpath->query('//ul[li/strong[text()="Tools"]]//'.$target)->length!==$expected) { throw new RuntimeException('Internal request must be in Tools with permission guard'); }
    if ($xpath->query('//ul[li/strong[text()="Leads"]]//'.$target)->length!==0) { throw new RuntimeException('Internal request must not remain in Leads submenu'); }
    if ($xpath->query('//'.$target)->length!==$expected*2) { throw new RuntimeException('Desktop and mobile navigation must both include the permitted Tools link'); }
}
echo "submenu navigation tests passed\n";
