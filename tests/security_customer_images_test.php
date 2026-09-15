<?php
require __DIR__.'/../app/bootstrap.php';
use App\Services\CustomerContactImageService as Images;
$root=sys_get_temp_dir().'/weconnect-images-'.bin2hex(random_bytes(6));mkdir($root,0700);
$service=new Images($root,static fn(string $path):bool=>is_file($path));
$assert=static function(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);};
try{
 $tmp=$root.'/source';file_put_contents($tmp,'<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(2)</script><foreignObject/><path d="M0 0L10 10"/></svg>');
 foreach(['signature','photo','customer-logo'] as $kind){
  $path=$service->store(['error'=>0,'name'=>'Bild.svg','tmp_name'=>$tmp,'size'=>1],$kind);
  $content=file_get_contents($root.'/'.$path);
  $assert(!str_contains($content,'script')&&!str_contains($content,'onload')&&!str_contains($content,'foreignObject')&&str_contains($content,'<path'),'Sanitized SVG for '.$kind);
 }
 foreach(['photo','customer-logo'] as $kind){try{$service->store(['error'=>0,'name'=>'photo.png','tmp_name'=>$tmp],$kind);throw new LogicException('SVG renamed PNG accepted');}catch(RuntimeException $e){if($e instanceof LogicException)throw $e;}}
 file_put_contents($tmp,'<!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg>&x;</svg>');
 try{$service->store(['error'=>0,'name'=>'bad.svg','tmp_name'=>$tmp],'signature');throw new LogicException('Entity accepted');}catch(RuntimeException $e){if($e instanceof LogicException)throw $e;}
 $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=');file_put_contents($tmp,$png);
 $path=$service->store(['error'=>0,'name'=>'real.png','tmp_name'=>$tmp],'customer-logo');$assert(file_get_contents($root.'/'.$path)===$png,'PNG preserved');
 try{$service->store(['error'=>0,'name'=>'real.png','tmp_name'=>$tmp,'size'=>1],'photo',10);throw new LogicException('Actual size limit bypassed');}catch(RuntimeException $e){if($e instanceof LogicException)throw $e;}
 $assert($service->store([], 'photo')===null,'No upload remains optional');
 foreach(['.htaccess','public/.htaccess'] as $file){$config=file_get_contents(__DIR__.'/../'.$file);$assert(str_contains($config,'sandbox; default-src')&&str_contains($config,'FilesMatch "\\.svg$"'),'Static historical SVG sandbox');}
 $front=file_get_contents(__DIR__.'/../public/index.php');$assert(!str_contains($front,'function save_wenzel_contact_upload')&&!str_contains($front,'function save_customer_logo_upload'),'Upload logic removed from monolith');
 echo "customer/contact image security tests passed\n";
}finally{$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $f){$f->isDir()?rmdir($f->getPathname()):unlink($f->getPathname());}rmdir($root);}
