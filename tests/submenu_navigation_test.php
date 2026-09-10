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
echo "submenu navigation tests passed\n";
