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
echo "tenant archive view: escaping, tenant/offer links, download permission and empty state passed\n";
