<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/customer_original_preview_fixture.php';require __DIR__.'/customer_original_schema.php';
$root=dirname(__DIR__,2);$pdo=originalPreviewDb();$db='customer_originals_preview_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE '.$db);$pdo->exec('USE '.$db);customerOriginalSchema($pdo);require __DIR__.'/customer_original_tender_schema.php';
file_put_contents($root.'/original-preview-db.txt',$db);
$s=new App\Services\CustomerTenderOriginals($pdo,$root);
$s->upload(1,1,1,bin2hex(random_bytes(16)),[['name'=>'Ausschreibung_Transportbedingungen_2027.pdf','bytes'=>"%PDF-1.4\nSynthetic preview\n%%EOF"],['name'=>str_repeat('Langer_Dateiname_',10).'.txt','bytes'=>'Synthetischer langer Dokumentname']],'2026,2027');
$s->upload(1,1,1,bin2hex(random_bytes(16)),[['name'=>'Leistungsbeschreibung_2028.txt','bytes'=>'Nur 2028']],'2028');
echo $db."\n";
