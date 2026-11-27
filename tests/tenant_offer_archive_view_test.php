<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
function page_start(string $title,string $subtitle=''):void { echo '<h1>'.e($title).'</h1>'; }
function page_end():void {}
$offer=['id'=>17,'offer_number'=>'TEST'];$c=['tenant'=>3,'name'=>'Synthetic'];
$archives=[['id'=>8,'archived_at'=>'2026-09-22','archive_event'=>'approved','file_name'=>'<script>bad()</script>']];
$render=static function(bool $canDownload) use ($offer,$c,$archives):string {ob_start();require dirname(__DIR__).'/app/Views/tenancy/offer-archives.php';return ob_get_clean();};
$html=$render(true);
foreach(['&lt;script&gt;','offer_id=17','tenant=3','data-label="Datei"','Herunterladen'] as $needle)if(!str_contains($html,$needle))throw new RuntimeException('Missing archive view content: '.$needle);
if(str_contains($html,'<script>')||str_contains($render(false),'pdf-archive-download'))throw new RuntimeException('Archive escaping or download visibility failed');
$archives=[];$canDownload=false;ob_start();require dirname(__DIR__).'/app/Views/tenancy/offer-archives.php';$empty=ob_get_clean();
if(!str_contains($empty,'Keine PDF-Archivstände'))throw new RuntimeException('Missing empty archive state');
// Nutzerentscheidung W15 (26.11.2026): Titel und „Aktuelles PDF“ wie im bisherigen Weg, nur mit Recht „PDF öffnen“.
$archives=[];$canDownload=false;$canOpenPdf=true;ob_start();require dirname(__DIR__).'/app/Views/tenancy/offer-archives.php';$withPdf=ob_get_clean();
if(!str_contains($withPdf,'<h1>PDF-Originalstände TEST</h1>')||!str_contains($withPdf,'Aktuelles PDF')||!str_contains($withPdf,'/system/offers/pdf?id=17&amp;tenant=3'))throw new RuntimeException('W15 title or current PDF button missing');
$canOpenPdf=false;ob_start();require dirname(__DIR__).'/app/Views/tenancy/offer-archives.php';$withoutPdf=ob_get_clean();
if(str_contains($withoutPdf,'Aktuelles PDF'))throw new RuntimeException('Current PDF button without right');
echo "tenant archive view: escaping, tenant/offer links, download permission, empty state, W15 title and current PDF right passed\n";
