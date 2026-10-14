<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

use App\Services\{FreightMatrixAiImage as Image, FreightMatrixAiGrid as Grid, FreightMatrixAiSchema as Schema, FreightMatrixAiService as AI, AiRequestLogService as Log, FreightMatrixAiReferences as References};

function imageCheck(bool $ok, string $message): void { if (!$ok) { throw new LogicException($message); } }
function imageReject(callable $run, string $message): void {
    try { $run(); } catch (RuntimeException) { return; }
    throw new LogicException('Accepted '.$message);
}

// Reproduce deployment without any external schema JSON. The PHP class must be self-contained.
$deployed = sys_get_temp_dir().'/freight-schema-'.bin2hex(random_bytes(8)).'.php';
copy(__DIR__.'/../app/Services/FreightMatrixAiSchema.php', $deployed);
$code = 'require '.var_export($deployed, true).'; echo json_encode(App\\Services\\FreightMatrixAiSchema::definition());';
$process = proc_open([PHP_BINARY,'-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
$schemaJson = stream_get_contents($pipes[1]); $errors = stream_get_contents($pipes[2]);
fclose($pipes[1]); fclose($pipes[2]); $exit = proc_close($process); unlink($deployed);
imageCheck($exit===0 && $errors==='', 'Schema requires external resource: '.$errors);
imageCheck(json_decode($schemaJson,true)===json_decode(file_get_contents(__DIR__.'/../app/Resources/ai/freight-matrix-schema.json'),true), 'Embedded schema changes the existing contract');

$canvas = imagecreatetruecolor(700,150); imagefill($canvas,0,0,imagecolorallocate($canvas,255,255,255));
$ink = imagecolorallocate($canvas,0,0,0);
foreach(['Zone    PLZ    1 Pal.    2 Pal.','Nord    10-19  45,34     78,10','Sued    20-29  52,00     90,40'] as $i=>$line) { imagestring($canvas,5,15,15+$i*35,$line,$ink); }
ob_start(); imagepng($canvas); $png=(string)ob_get_clean();
ob_start(); imagejpeg($canvas); $jpg=(string)ob_get_clean();
ob_start(); imagewebp($canvas); $webp=(string)ob_get_clean(); unset($canvas);
foreach([$png,$jpg,$webp] as $bytes) {
    $image=Image::fromBytes($bytes.'PRIVATE-EXIF-MARKER');
    imageCheck($image['width']===700 && $image['height']===150, 'Dimensions changed');
    imageCheck(!str_contains(base64_decode(substr($image['data_url'],22)),'PRIVATE-EXIF-MARKER'), 'Metadata forwarded');
}
foreach(['','<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>','%PDF-1.7',str_repeat('a',Image::MAX_BYTES+1)] as $bad) { imageReject(fn()=>Image::fromBytes($bad),'invalid image'); }
$large=imagecreatetruecolor(6001,1);ob_start();imagepng($large);$bad=(string)ob_get_clean();unset($large);imageReject(fn()=>Image::fromBytes($bad),'excessive dimensions');

[$source,$mapping,$basis]=json_decode(file_get_contents(__DIR__.'/fixtures/freight_matrix_ai.json'),true)['pallet_vp'];
$cells=(new Grid($source))->grid;
function imageIds(mixed $v):mixed {if(!is_array($v))return $v;if(isset($v['r'],$v['c'],$v['t']))return 'R'.$v['r'].'C'.$v['c'];return array_map('imageIds',$v);}
$answer=['source_grid'=>$cells,'source_image_complete'=>true,'read_errors'=>[]];
$logs=[];$calls=0;
$logger=new Log(static function($row)use(&$logs){$logs[]=$row;});
$transport=static function($payload,$key,$url)use($answer,$mapping,$cells,&$calls){
    $calls++;
    imageCheck($url==='https://eu.api.openai.com/v1/responses','Wrong region');
    imageCheck($payload['store']===false && !isset($payload['tools']),'Unexpected storage/tool use');
    if($calls===1){
        imageCheck($payload['input'][0]['content'][1]['type']==='input_image' && $payload['input'][0]['content'][1]['detail']==='high','Image missing');
        imageCheck($payload['text']['format']['schema']===Schema::transcriptionDefinition(),'Wrong OCR schema');
        imageCheck(!str_contains($payload['instructions'],'selected_price_basis'),'OCR entangled with semantics');
    }else{
        imageCheck($payload['text']['format']['schema']===(new References(new Grid(Image::transcribedSource($cells))))->schema(),'Wrong mapping schema');
        imageCheck(!str_contains(json_encode($payload),'data:image'),'Image resent during mapping');
        imageCheck(json_decode($payload['input'][0]['content'],true)['grid']===(new References(new Grid(Image::transcribedSource($cells))))->source(),'Frozen transcription changed');
    }
    imageCheck(!str_contains(json_encode($payload),'PRIVATE-CUSTOMER'),'Private context leaked');
    return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($calls===1?$answer:imageIds($mapping))]]]]];
};
$settings=['enabled'=>true,'api_key'=>'synthetic','model'=>'test','api_region'=>'eu'];
$result=(new AI($transport,$settings,$logger))->extractImage($png,$basis,['country_code'=>'AT','load_unit'=>'EUP','customer'=>'PRIVATE-CUSTOMER']);
imageCheck($calls===2 && $result['preview']['rows'][1]['prices'][1]===78.1,'Wrong screenshot price or phase count');
imageCheck(isset($result['source_image']['data_url']) && str_contains(implode(' ',$result['preview']['warnings']),'Lesefehler'),'Missing image or OCR warning');
imageCheck(!str_contains(json_encode($logs),'data:image') && !str_contains(json_encode($logs),'45,34'),'Content logged');
$variants=[];$bad=$answer;$bad['source_image_complete']=false;$variants[]=$bad;
$bad=$answer;$bad['source_grid'][0]['r']=0;$variants[]=$bad;
$bad=$answer;$bad['source_grid'][]=$bad['source_grid'][0];$variants[]=$bad;
$bad=$answer;$bad['read_errors']=['Preis rechts abgeschnitten'];$variants[]=$bad;
$bad=$answer;unset($bad['source_grid']);$variants[]=$bad;
foreach($variants as $bad) {
    $fake=static fn()=>['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($bad)]]]]];
    imageReject(fn()=>(new AI($fake,$settings,$logger))->extractImage($png,$basis),'invalid screenshot mapping');
}
// A readable screenshot with a semantic abort is never described as an image quality problem.
$aborted=$mapping;$aborted['status']='abort';$aborted['abort_reasons']=['Preisbasis der Quelle widerspricht der Auswahl'];
$calls=0;
$abort=static function()use(&$calls,$answer,$aborted){$calls++;return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($calls===1?$answer:imageIds($aborted))]]]]];};
try{(new AI($abort,$settings,$logger))->extractImage($png,$basis);throw new LogicException('Semantic abort accepted');}
catch(RuntimeException $e){imageCheck(str_contains($e->getMessage(),'Preisbasis')&&!str_contains($e->getMessage(),'Screenshot'),'Semantic error misreported as OCR error');}
imageCheck($calls===3,'Mapping review not bounded to one correction');
// Physical unreadability stops before mapping; no attempt to invent missing values.
$calls=0;$unreadable=$answer;$unreadable['source_image_complete']=false;$unreadable['read_errors']=['Preis in Zeile 3 abgeschnitten'];
$ocrAbort=static function()use(&$calls,$unreadable){$calls++;return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($unreadable)]]]]];};
try{(new AI($ocrAbort,$settings,$logger))->extractImage($png,$basis);throw new LogicException('Unreadable screenshot accepted');}
catch(RuntimeException $e){imageCheck(str_contains($e->getMessage(),'Zeile 3'),'Missing concrete reading error');}
imageCheck($calls===1,'Unclear OCR retried or mapped');
// The mapping correction keeps the transcription immutable; invented prices remain invalid.
$badPrice=$mapping;$badPrice['prices'][0]['value']=999;$calls=0;
$wrong=static function($payload)use(&$calls,$answer,$badPrice,$cells){$calls++;if($calls>1)imageCheck(json_decode($payload['input'][0]['content'],true)['grid']===(new References(new Grid(Image::transcribedSource($cells))))->source(),'Correction rewrote source');return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($calls===1?$answer:imageIds($badPrice))]]]]];};
imageReject(fn()=>(new AI($wrong,$settings,$logger))->extractImage($png,$basis),'invented price');
imageCheck($calls===3,'Unexpected price correction call count');
// An exhausted shared deadline must not start another provider request.
$run=new ReflectionMethod(AI::class,'run');$calls=0;
$never=static function()use(&$calls){$calls++;throw new LogicException('Provider called after deadline');};
try{$run->invoke(new AI($never,$settings,$logger),[],$settings,static fn($d)=>$d,microtime(true)-181,false);throw new LogicException('Deadline ignored');}
catch(RuntimeException $e){imageCheck($e->getCode()===504,'Wrong deadline status');}
imageCheck($calls===0,'Deadline allowed another request');
// Only the approved GPT-5.4 mini family receives its documented reasoning option.
foreach(['gpt-5.4-mini'=>true,'gpt-5.4-mini-2026-03-17'=>true,'gpt-4.1-mini'=>false,'custom-model'=>false] as $model=>$reasoning){
    $config=$settings;$config['model']=$model;
    $modelTransport=static function($payload)use($reasoning,$mapping){imageCheck(($payload['reasoning']['effort']??null)===($reasoning?'medium':null),'Incorrect reasoning configuration');return ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($mapping)]]]]];};
    (new AI($modelTransport,$config,$logger))->extract($source,$basis);
}
$zero=[['r'=>1,'c'=>1,'t'=>'PLZ'],['r'=>2,'c'=>1,'t'=>'0010'],['r'=>2,'c'=>3,'t'=>'45,34']];
$grid=new Grid(Image::transcribedSource($zero));
imageCheck($grid->cells[2][1]==='0010' && $grid->cells[2][2]==='' && $grid->cells[2][3]==='45,34','OCR positions/zeros changed');
$command='$_GET["image"]="1"; require '.var_export(__DIR__.'/support/freight_matrix_ai_page.php',true).';';
$process=proc_open([PHP_BINARY,'-r',$command],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
$html=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
imageCheck(proc_close($process)===0 && $errors==='', 'Screenshot view failed');
imageCheck(substr_count($html,'alt="Hochgeladener Screenshot der Frachtmatrix"')===1 && str_contains($html,'78,10'), 'Missing image or prices');
imageCheck(substr_count($html,'Zurück zum Frachtimport')===1 && !str_contains($html,'name="source_image"') && !str_contains($html,'name="excel_matrix_data"'), 'Unsafe confirmation or duplicate back');
if(($argv[1]??'')==='fixture') { file_put_contents(__DIR__.'/fixtures/freight_matrix_ai.png',$png); }
echo "Screenshot import: self-contained schema, PNG/JPG/WebP, metadata removal, limits, EU routing, separate transcription/mapping, bounded semantic review, shared deadline, OCR review, exact prices and invalid responses passed\n";
