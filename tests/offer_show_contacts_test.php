<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth { public static function can(string $permission): bool { return empty($_GET['no_links']); } }
}
namespace {
if(PHP_SAPI!=='cli'&&isset($_GET['before']))require dirname(__DIR__,2).'/baseline/app/Views/OfferContactCardRenderer.php';
else require_once dirname(__DIR__).'/app/Views/OfferContactCardRenderer.php';
require dirname(__DIR__).'/app/bootstrap.php';
use App\Views\OfferContactCardRenderer;
function contactViewAssert(bool $ok,string $message):void { if(!$ok)throw new RuntimeException($message); }
function contactViewRender(array $contacts):string {
    $canOfferAction=static fn(string $action):bool => empty($_GET['no_edit']) || $action!=='edit';
    $o=['id'=>10,'customer_id'=>77,'customer_contact_id'=>3,'customer_name'=>'Synthetischer Kunde','main_customer_number'=>'TEST-1','contact_title'=>'Dr.','contact_first_name'=>'Anna','contact_last_name'=>'Müller','contact_position'=>'Einkauf','contact_email'=>'anna@example.invalid'];
    $offerCustomerContacts=$contacts;
    $processorContact=['name'=>'Carina Bauer','first_name'=>'Carina','last_name'=>'Bauer','department_name'=>'Innendienst','email'=>'carina@example.invalid','phone'=>'+43 1 234'];
    $salesContact=['name'=>'Michael Pink','first_name'=>'Michael','last_name'=>'Pink','role_title'=>'Kundenbetreuer','email'=>'michael@example.invalid'];
    $dispatcherContacts=[
        ['id'=>1,'name'=>'Dominik Neumeister','first_name'=>'Dominik','last_name'=>'Neumeister','email'=>'dominik@example.invalid','role_title'=>'Disposition'],
        ['id'=>2,'name'=>'Eveline Graf','first_name'=>'Eveline','last_name'=>'Graf','email'=>'eveline@example.invalid','assignment_show_on_pdf'=>0],
        ['id'=>3,'name'=>'Thomas Garbauer','email'=>'thomas@example.invalid'],
    ];
    $file=dirname(__DIR__).'/app/Views/offers/show.php';
    if(isset($_GET['before']))$file=dirname(__DIR__,2).'/baseline/app/Views/offers/show.php';
    $source=file_get_contents($file);
    $nameStart=strpos($source,'    $customerContactName =');$nameEnd=strpos($source,";",$nameStart)+1;
    $start=strpos($source,'    $customerCardName =');$end=strpos($source,"    require __DIR__.'/external-orders.php';",$start);
    if($nameStart===false||$start===false||$end===false)throw new RuntimeException('Contact view boundaries missing');
    ob_start();eval('use App\\Auth\\Auth; use App\\Views\\OfferContactCardRenderer;'.substr($source,$nameStart,$nameEnd-$nameStart).substr($source,$start,$end-$start));echo '</div>';return ob_get_clean();
}
$contacts=[
    ['id'=>1,'first_name'=>'Zoe','last_name'=>'Zimmermann','is_primary'=>1,'email'=>'zoe@example.invalid','position'=>'Einkauf'],
    ['id'=>2,'first_name'=>'Zoe','last_name'=>'Müller','email'=>'zoe.m@example.invalid','mobile'=>'+43 1 200'],
    ['id'=>3,'first_name'=>'Anna','last_name'=>'Müller','title'=>'Dr.','email'=>'anna@example.invalid','phone'=>'+43 1 300'],
    ['id'=>4,'first_name'=>'Eva','last_name'=>'Änderung','position'=>'Sehr lange Funktionsbezeichnung für die synthetische Darstellung'],
];
$html=contactViewRender($contacts);
if(PHP_SAPI!=='cli'){
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Kontaktkarten – synthetische Prüfung</title>';
    foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
    echo '</head><body class="wc-design-system"><main class="uk-container uk-margin">'.$html.'</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';return;
}
$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$x=new DOMXPath($dom);
$names=[];foreach($x->query('//div[contains(@class,"w-card-title")]/a[contains(@href,"#customer-contact-")]')as $node)$names[]=trim($node->textContent);
contactViewAssert($names===['Änderung, Eva','Müller, Anna (Dr.)','Müller, Zoe','Zimmermann, Zoe'],'Customer names/order/title incorrect: '.json_encode($names));
contactViewAssert($x->query('//a[contains(@href,"#customer-contact-1")]/following-sibling::span[contains(@class,"uk-label")]')->length===1,'Primary flag moved to another contact');
foreach(['Bauer, Carina','Pink, Michael','Garbauer, Thomas','Graf, Eveline','Neumeister, Dominik','mailto:anna@example.invalid','tel:+431300','nicht im PDF angedruckt']as $expected)contactViewAssert(str_contains($html,$expected),'Contact information missing: '.$expected);
contactViewAssert(strpos($html,'Garbauer, Thomas')<strpos($html,'Graf, Eveline')&&strpos($html,'Graf, Eveline')<strpos($html,'Neumeister, Dominik'),'Dispatcher order incorrect');
contactViewAssert(str_contains(contactViewRender([]),'Müller, Anna (Dr.)'),'Primary fallback name order incorrect');
$_GET['no_links']='1';$withoutLinks=contactViewRender($contacts);unset($_GET['no_links']);contactViewAssert(!str_contains($withoutLinks,'#customer-contact-'),'Customer view permission lost');
$empty=OfferContactCardRenderer::multiple('Disponenten',[],10);contactViewAssert(str_contains($empty,'Nicht ausgewählt')&&str_contains($empty,'/system/offers/edit?id=10'),'Empty state changed');
contactViewAssert(!str_contains(OfferContactCardRenderer::multiple('Disponenten',[],10,false),'/system/offers/edit?id=10'),'Read-only empty contact exposed edit link');
$single=OfferContactCardRenderer::render('Innendienst',['first_name'=>'<Eva>','last_name'=>'Muster','title'=>'Dr.'],10);contactViewAssert(str_contains($single,'Muster, &lt;Eva&gt; (Dr.)')&&!str_contains($single,'<Eva>'),'Name not escaped');
echo "Offer show contacts: surname/first name, Austrian alphabetical order, fallback, titles, links, primary/PDF flags, empty state and escaping passed.\n";
}
