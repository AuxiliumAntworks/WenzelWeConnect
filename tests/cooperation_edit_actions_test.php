<?php
declare(strict_types=1);
$render=static function(array $query):string{
 $p=proc_open([PHP_BINARY,'-r','$_GET=json_decode($argv[1],true); require $argv[2];',json_encode($query),__DIR__.'/support/cooperation_edit_actions_preview.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
 fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($p)!==0)throw new RuntimeException($error);return $out;
};
$check=static function(bool $ok,string $m):void{if(!$ok)throw new RuntimeException($m);};
$baseline=$render(['baseline'=>1]);$after=$render([]);
$links=static function(string $html):array{$doc=new DOMDocument();@$doc->loadHTML($html);$xp=new DOMXPath($doc);$rows=[];foreach($xp->query('//section//a') as $a){if(str_contains($a->getAttribute('href'),'/cooperation-edit?'))continue;$rows[]=[trim($a->textContent),preg_replace('/&v=\d+/','',$a->getAttribute('href'))];}return $rows;};
$check($links($baseline)===$links($after),'Existing document links, labels and order preserved');
$check(substr_count($after,'/cooperation-edit?')===1,'One edit action');
foreach([['readonly'=>1],['view_as'=>1]] as $q)$check(!str_contains($render($q),'/cooperation-edit?'),'No edit action without grant or in role view');
echo "Cooperation action: existing links preserved, one editor entry, read-only and role view denied.\n";
