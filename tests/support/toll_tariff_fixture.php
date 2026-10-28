<?php
declare(strict_types=1);
require_once __DIR__.'/toll_fixture.php';
function tariffTestMigration(PDO $pdo):void{
 foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/473_official_toll_tariffs.sql')) as $sql)$pdo->exec($sql);
}
function tariffTestImporter(?callable $before=null,string $suffix=''):App\Services\Toll\Importer{
 $root=dirname(__DIR__,2).'/data/toll-tariffs';$manifest=json_decode(file_get_contents($root.'/manifest.json'),true);$documents=[];
 foreach($manifest['sources'] as $record){$data=json_decode(file_get_contents($root.'/versions/'.$record['file']),true);foreach($data['evidence'] as $ev){$body=file_get_contents($root.'/evidence/'.$ev['sha256'].'.bin');if(!str_starts_with($body,'%PDF'))$body.=$suffix;$documents[$ev['url']]=['url'=>$ev['url'],'body'=>$body,'content_type'=>$ev['content_type']];}}
 return new App\Services\Toll\Importer(static function($url,$hosts)use($documents,$before){if($before)$before();return $documents[$url]??throw new RuntimeException('Unknown fixture URL');});
}
