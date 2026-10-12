<?php
declare(strict_types=1);
// Calls only the explicit loopback fixture; never follows redirects.
$cookie=tempnam(sys_get_temp_dir(),'sysadmin-device-http-');
$http=static function(string $path,?array $post=null)use($cookie):array{
 $c=curl_init('http://127.0.0.1:8878'.$path);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_COOKIEFILE=>$cookie,CURLOPT_COOKIEJAR=>$cookie,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>10]);
 if($post!==null)curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($post)]);
 $raw=curl_exec($c);if($raw===false)throw new RuntimeException(curl_error($c));return ['status'=>curl_getinfo($c,CURLINFO_RESPONSE_CODE),'raw'=>$raw];
};
$check=static function(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);};
$page='/system/settings/trusted-networks';
try {
 $http('/fixture/session?actor=1');$r=$http($page);$check($r['status']===200,'Sysadmin GET');
 $check(str_contains($r['raw'],'Gerätepflicht speichern'),'Sysadmin save button');
 preg_match('/name="_csrf" value="([^"]+)"/',$r['raw'],$m);$token=$m[1]??'';$check($token!=='','CSRF field');
 $post=['action'=>'save_sysadmin_device_policy','sysadmin_device_required'=>'0','sysadmin_device_expected'=>'1','_csrf'=>$token];
 $bad=$post;$bad['_csrf']='bad';$check($http($page,$bad)['status']===419,'CSRF rejected');
 $r=$http($page,$post);$check($r['status']===302&&str_contains($r['raw'],'#sysadmin-device-policy'),'Save returns to existing settings page');
 $r=$http($page);$check(str_contains($r['raw'],'Sysadmin-Gerätepflicht gespeichert.')&&str_contains($r['raw'],'value="0" selected'),'Off saved and reloaded');
 $check(!str_contains($r['raw'],'type="submit" disabled><span uk-icon="link"'),'Browser test button available when off');
 $bad=$post;$bad['sysadmin_device_required']='1';$r=$http($page,$bad);$r=$http($page);$check(str_contains($r['raw'],'inzwischen geändert')&&str_contains($r['raw'],'value="0" selected'),'Stale write rejected without overwriting');
 $bad=$post;$bad['sysadmin_device_required']=['1'];$bad['sysadmin_device_expected']='0';$http($page,$bad);$r=$http($page);$check(str_contains($r['raw'],'gültigen Wert'),'Array input rejected');
 foreach([2,3] as $actor){
  $http('/fixture/session?actor='.$actor);$r=$http($page);$check($r['status']===200&&!str_contains($r['raw'],'Gerätepflicht speichern'),'Non-sysadmin sees read-only setting');
  preg_match('/name="_csrf" value="([^"]+)"/',$r['raw'],$m);$post['_csrf']=$m[1];$post['sysadmin_device_expected']='0';$post['sysadmin_device_required']='1';
  $check($http($page,$post)['status']===403,'Direct non-sysadmin POST rejected');
 }
 $http('/fixture/session?actor=1&view=2');$r=$http($page);$check(!str_contains($r['raw'],'Gerätepflicht speichern'),'Restricted role view cannot edit');
 preg_match('/name="_csrf" value="([^"]+)"/',$r['raw'],$m);$post['_csrf']=$m[1];$check($http($page,$post)['status']===403,'Restricted view direct POST rejected');
 $http('/fixture/session?actor=1');$r=$http($page);preg_match('/name="_csrf" value="([^"]+)"/',$r['raw'],$m);$post['_csrf']=$m[1];
 $check($http($page,$post)['status']===302,'Enable saved');$r=$http($page);$check(str_contains($r['raw'],'value="1" selected'),'On survives reload');
 $check(str_contains($r['raw'],'type="submit" disabled><span uk-icon="link"'),'Browser test disabled when on');
 $state=$http('/fixture/state');$body=substr($state['raw'],strpos($state['raw'],"\r\n\r\n")+4);$state=json_decode($body,true,512,JSON_THROW_ON_ERROR);
 $check($state===['enabled'=>true,'audit_count'=>2],'Only two authorized changes persisted and audited');
 echo "sysadmin device policy HTTP tests passed\n";
} finally {unlink($cookie);}
