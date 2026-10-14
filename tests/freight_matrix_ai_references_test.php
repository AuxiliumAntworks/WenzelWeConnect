<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\{FreightMatrixAiGrid as Grid,FreightMatrixAiReferences as References,FreightMatrixAiValidation as Validation};
function refCheck(bool $ok,string $message):void{if(!$ok)throw new LogicException($message);}
function refIds(mixed $v):mixed{if(!is_array($v))return $v;if(isset($v['r'],$v['c'],$v['t']))return 'R'.$v['r'].'C'.$v['c'];return array_map('refIds',$v);}
$fixtures=json_decode(file_get_contents(__DIR__.'/fixtures/freight_matrix_ai.json'),true);
$fixtures['multiline']=json_decode(file_get_contents(__DIR__.'/fixtures/freight_matrix_ai_multiline.json'),true);
foreach($fixtures as $name=>[$source,$mapping,$basis]){
    $grid=new Grid($source);$refs=new References($grid);$compact=refIds($mapping);$resolved=$refs->resolve($compact);
    refCheck($mapping===$resolved,$name.': changed cell contents');
    refCheck((new Validation($grid))->validate($resolved,$basis)===(new Validation($grid))->validate($mapping,$basis),$name.': changed result');
}
[$source,$mapping,$basis]=$fixtures['multiline'];$refs=new References(new Grid($source));$compact=refIds($mapping);
foreach(['R0C1','R999C2','R3C999','R3C2 injected','Zone 2','R8C5'] as $bad){
    $changed=$compact;$changed['zones'][0]['geo_cells'][]=$bad;
    try{$refs->resolve($changed);throw new LogicException('Invalid geography reference accepted: '.$bad);}catch(RuntimeException){}
}
// A real cell from another zone stays invalid even though it is in the allowed source IDs.
$changed=$compact;$changed['zones'][0]['geo_cells'][]='R5C3';
try{(new Validation(new Grid($source)))->validate($refs->resolve($changed),$basis);throw new LogicException('Wrong geography zone accepted');}catch(RuntimeException){}
// Empty tariff cells retain their coordinates and empty text.
$changed=$compact;$changed['prices'][0]['cell']='R8C5';$resolved=$refs->resolve($changed);
refCheck($resolved['prices'][0]['cell']===['r'=>8,'c'=>5,'t'=>''],'Empty tariff cell not preserved');
// Large inputs omit provider enums but still enforce source bounds and nonempty geography locally.
$large=new References(new Grid(implode("\n",array_fill(0,401,"a\tb"))));
refCheck(!isset($large->schema()['properties']['zones']['items']['properties']['geo_cells']['items']['enum']),'Unbounded provider enum');
echo "Cell references: 13 layouts preserve exact source/mapping, invalid/empty/cross-zone references rejected, bounded enum and empty tariffs passed\n";
