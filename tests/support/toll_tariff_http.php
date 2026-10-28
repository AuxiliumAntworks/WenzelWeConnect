<?php
declare(strict_types=1);
namespace {
if(PHP_SAPI!=='cli-server'||!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)){http_response_code(404);exit;}
// Only this loopback test entry replaces the HTTP transport; real parser/controller/database are used.
$source=file_get_contents(dirname(__DIR__,2).'/app/Services/Toll/OfficialSourceClient.php');
eval(str_replace('final class OfficialSourceClient','final class FixtureSourceClient',substr($source,5)));
}
namespace App\Services\Toll {
 final class OfficialSourceClient {
  public const MAX_BYTES=8388608;
  public static function validateUrl(string $url,array $hosts):void{FixtureSourceClient::validateUrl($url,$hosts);}
  public static function resolve(string $base,string $href):string{return FixtureSourceClient::resolve($base,$href);}
  public function fetch(string $url,array $hosts):array{
   self::validateUrl($url,$hosts);
   if(!empty($_SESSION['tariff_test_failure']))throw new \RuntimeException('Synthetischer Quellfehler');
   $root=dirname(__DIR__,2).'/data/toll-tariffs';
   foreach(json_decode(file_get_contents($root.'/manifest.json'),true)['sources'] as $record){
    $data=json_decode(file_get_contents($root.'/versions/'.$record['file']),true);
    foreach($data['evidence'] as $ev)if($ev['url']===$url)return ['url'=>$url,'content_type'=>$ev['content_type'],'body'=>file_get_contents($root.'/evidence/'.$ev['sha256'].'.bin')];
   }
   throw new \RuntimeException('No test response for URL');
  }
 }
}
namespace {
if(session_status()!==PHP_SESSION_ACTIVE)session_start();
if(isset($_GET['test_source_error']))$_SESSION['tariff_test_failure']=$_GET['test_source_error']==='1';
return require __DIR__.'/toll_settings_http.php';
}
