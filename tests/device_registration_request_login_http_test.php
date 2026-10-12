<?php
declare(strict_types=1);
// Loopback-only preview. No redirects are followed to external identity providers.
$runtime='/private/tmp/weconnect-mariadb-'.posix_geteuid().'-device-requests';
if(is_link($runtime)||fileowner($runtime)!==posix_geteuid()||trim(file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1')throw new RuntimeException('Isolated DB required');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname=weconnect_device_request_browser;charset=utf8mb4',posix_getpwuid(posix_geteuid())['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$settings=$pdo->query("SELECT * FROM offer_settings WHERE setting_key IN ('auth_m365_enabled','auth_m365_client_id')")->fetchAll();
$cookie=tempnam(sys_get_temp_dir(),'device-request-start-');
$http=static function(string $path,?array $post=null)use($cookie):array{
 $c=curl_init('http://127.0.0.1:8097'.$path);
 curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_COOKIEFILE=>$cookie,CURLOPT_COOKIEJAR=>$cookie,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>10]);
 if($post!==null)curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($post)]);
 $raw=curl_exec($c);if($raw===false)throw new RuntimeException(curl_error($c));
 return ['status'=>curl_getinfo($c,CURLINFO_RESPONSE_CODE),'raw'=>$raw];
};
$check=static function(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);};
try {
 $pdo->exec("DELETE FROM offer_settings WHERE setting_key IN ('auth_m365_enabled','auth_m365_client_id')");
 $pdo->exec("INSERT INTO offer_settings(setting_key,setting_value,is_active)VALUES('auth_m365_enabled','1',1),('auth_m365_client_id','synthetic-no-external-login',1)");
 $http('/fixture/session?actor=0');
 foreach(['/system/login/','/system/login/password/'] as $path){
  $r=$http($path);$check(str_contains($r['raw'],'href="/system/login/device-request">Gerätefreigabe beantragen'),'Both buttons start login');
 }
 $r=$http('/system/login/device-request?next=https://attacker.example');
 $check($r['status']===302&&str_contains($r['raw'],'Location: /system/login/microsoft/start'),'One click enters existing Microsoft login');
 $check(str_contains($r['raw'],'Cache-Control: no-store'),'Login start is not cached');
 $r=$http('/system/login/microsoft/start');
 $check($r['status']===302&&str_contains($r['raw'],'Location: https://login.microsoftonline.com/')&&str_contains($r['raw'],'state='),'Existing controller immediately issues Microsoft authorization redirect');
 $r=$http('/system/login/');
 $check(str_contains($r['raw'],'Antrag gestartet.'),'Fixed request destination is preserved in session');
 $r=$http('/system/device-requests/new');$check($r['status']===302,'Starting login does not authenticate');
 $r=$http('/system/login/device-request',[]);$check($r['status']===404,'Start route cannot submit a device');
 $http('/fixture/session?actor=0&network=outside');
 $r=$http('/system/login/device-request');
 $check($r['status']===302&&str_contains($r['raw'],'device_error=')&&!str_contains($r['raw'],'Location: /system/login/microsoft/start'),'Direct external start rejected');
 $r=$http('/system/login/');$check(!str_contains($r['raw'],'Antrag gestartet.')&&!str_contains($r['raw'],'Gerätefreigabe beantragen</a>'),'Rejected start neither remembers target nor exposes button');
 $pdo->exec("UPDATE offer_settings SET setting_value='0' WHERE setting_key='auth_m365_enabled'");
 $http('/fixture/session?actor=0');$r=$http('/system/login/device-request');
 $check($r['status']===302&&str_contains($r['raw'],'Location: /system/login/password/'),'Without Microsoft, start opens password form directly');
 $r=$http('/system/login/password/');$check($r['status']===200&&str_contains($r['raw'],'autocomplete="current-password"')&&str_contains($r['raw'],'Antrag gestartet.'),'Password form receives request context');
 echo "device request direct login HTTP tests passed\n";
} finally {
 $pdo->exec("DELETE FROM offer_settings WHERE setting_key IN ('auth_m365_enabled','auth_m365_client_id')");
 foreach($settings as $row){$columns=array_keys($row);$pdo->prepare('INSERT INTO offer_settings (`'.implode('`,`',$columns).'`)VALUES('.implode(',',array_fill(0,count($columns),'?')).')')->execute(array_values($row));}
 unlink($cookie);
}
