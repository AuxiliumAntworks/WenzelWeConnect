<?php
declare(strict_types=1);
namespace App\Http\Controller {function is_uploaded_file(string $path):bool{return isset($GLOBALS['limitUploads'][$path])&&is_file($path);}}
namespace {
require dirname(__DIR__).'/app/Http/Controller/AbstractController.php';
require dirname(__DIR__).'/app/Http/Controller/TenantTenderDocumentController.php';
require dirname(__DIR__).'/app/Tenancy/TenantTenderDocuments.php';
$method=new ReflectionMethod(App\Http\Controller\TenantTenderDocumentController::class,'batchFiles');
$paths=[];
$make=static function(int $size)use(&$paths):array{$p=tempnam(sys_get_temp_dir(),'tender-limit-');$paths[]=$p;$GLOBALS['limitUploads'][$p]=true;$h=fopen($p,'wb');fwrite($h,"%PDF-1.4\n");ftruncate($h,$size);fclose($h);return ['name'=>['large.pdf'],'tmp_name'=>[$p],'error'=>[UPLOAD_ERR_OK],'size'=>[1]];};
try{
 foreach([20*1024*1024+1,64*1024*1024] as $size){$result=$method->invoke(null,$make($size));if(strlen($result[0]['bytes'])!==$size)throw new RuntimeException('Upload truncated');unset($result);}
 foreach(['file','total'] as $kind){$files=$make(64*1024*1024+($kind==='file'?1:0));if($kind==='total'){foreach($make(1) as $k=>$v)$files[$k][]=$v[0];}try{$method->invoke(null,$files);throw new RuntimeException('Oversize accepted');}catch(InvalidArgumentException $e){if(!str_contains($e->getMessage(),'64 MiB'))throw $e;}}
 echo "Controller upload boundary: actual sizes, >20 MiB, exact 64 MiB, oversize and combined total passed.\n";
}finally{foreach($paths as $p)unlink($p);}
}
