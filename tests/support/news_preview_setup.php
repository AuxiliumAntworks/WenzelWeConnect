<?php
declare(strict_types=1);
require __DIR__.'/news_fixture.php';
$p=newsTestDb();$db='news_preview_'.bin2hex(random_bytes(6));$p->exec('CREATE DATABASE '.$db);$p->exec('USE '.$db);newsTestSchema($p);App\Core\Database::$db=$p;
$s=new App\Services\NewsService($p);$s->save(1,0,0,bin2hex(random_bytes(16)),newsTestData(['title'=>'Neu in WeConnect: aktuelle Systeminformationen','body_html'=>'<p>Hier stehen Neuigkeiten und Hinweise zum System.</p><ul><li>Informationen für alle Mandanten</li><li>Aktuelle Funktionen im Überblick</li></ul>']));
$s->save(1,0,0,bin2hex(random_bytes(16)),newsTestData(['title'=>'Hinweise für unseren Mandanten mit einem besonders langen Nachrichtentitel','tenant_id'=>'1','body_html'=>'<p>Diese Meldung gehört zum ausgewählten Arbeitsmandanten.</p>']));
file_put_contents(dirname(__DIR__,2).'/news-preview-db.txt',$db);echo $db."\n";
