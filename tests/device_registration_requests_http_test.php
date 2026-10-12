<?php
declare(strict_types=1);
// Run only against tests/support/device_request_preview.php on loopback.
require dirname(__DIR__).'/app/bootstrap.php';
use App\Auth\WebAuthn;
$cookie=tempnam(sys_get_temp_dir(),'device-request-http-');
$http=function(string $path,?array $body=null,bool $json=false,?string $csrf=null)use($cookie):array{
 $c=curl_init('http://127.0.0.1:8097'.$path);$headers=[];
 if($json)$headers[]='Content-Type: application/json';if($csrf!==null)$headers[]='X-CSRF-Token: '.$csrf;
 curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_COOKIEFILE=>$cookie,CURLOPT_COOKIEJAR=>$cookie,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>10,CURLOPT_HTTPHEADER=>$headers]);
 if($body!==null)curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$json?json_encode($body):http_build_query($body)]);
 $raw=curl_exec($c);if($raw===false)throw new RuntimeException(curl_error($c));
 $size=curl_getinfo($c,CURLINFO_HEADER_SIZE);return ['status'=>curl_getinfo($c,CURLINFO_RESPONSE_CODE),'headers'=>substr($raw,0,$size),'body'=>substr($raw,$size)];
};
$check=static function(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);};
$token=static function(array $r):string{preg_match('/name="_csrf" value="([^"]+)"/',$r['body'],$m);return $m[1]??'';};
try {
 $http('/fixture/session?actor=0');$r=$http('/system/device-requests/new');$check($r['status']===302&&str_contains($r['headers'],'/system/login'),'Anonymous request requires login');
 $r=$http('/system/login/');$check(str_contains($r['body'],'Antrag gestartet. Melden Sie sich jetzt an, um die Gerätefreigabe zu beantragen.'),'Login explains authentication required for request');
 $http('/fixture/session?actor=2&network=outside');$r=$http('/system/login/');$check(!str_contains($r['body'],'Gerätefreigabe beantragen'),'External login hides button');
 $r=$http('/system/device-requests/new');$check($r['status']===302,'External first-device session cannot bypass login');
 $http('/fixture/session?actor=2');$r=$http('/system/login/');$check(str_contains($r['body'],'Gerätefreigabe beantragen'),'Internal login shows button');
 $r=$http('/system/device-requests/new');$csrf=$token($r);$check($r['status']===200&&$csrf!=='','Actual controller renders request and CSRF');
 $r=$http('/system/device-requests/new',['action'=>'options','label'=>'HTTP-Testgerät'],true);$check($r['status']===419,'Missing CSRF rejected');
 $r=$http('/system/device-requests/new',['action'=>'options','label'=>''],true,$csrf);$check($r['status']===403,'Empty label rejected');
 $r=$http('/system/device-requests/new',['action'=>'options','label'=>'HTTP-Testgerät'],true,$csrf);$options=json_decode($r['body'],true)['options']??[];$check($r['status']===200&&!empty($options['challenge']),'Authenticated options issued');
 $bytes=static fn(string $v):string=>(strlen($v)<24?chr(0x40+strlen($v)):(strlen($v)<256?"\x58".chr(strlen($v)):"\x59".pack('n',strlen($v)))).$v;
 $key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_EC,'curve_name'=>'prime256v1']);$ec=openssl_pkey_get_details($key)['ec'];$id='http-test-'.bin2hex(random_bytes(12));
 $cose="\xa5\x01\x02\x03\x26\x20\x01\x21".$bytes(str_pad($ec['x'],32,"\0",STR_PAD_LEFT))."\x22".$bytes(str_pad($ec['y'],32,"\0",STR_PAD_LEFT));
 $authData=hash('sha256',WebAuthn::rpId(),true)."\x45".pack('N',0).str_repeat("\0",16).pack('n',strlen($id)).$id.$cose;
 $payload=['credential'=>['authenticatorAttachment'=>'platform','response'=>['clientDataJSON'=>WebAuthn::base64url(json_encode(['type'=>'webauthn.create','challenge'=>$options['challenge'],'origin'=>'https://weconnect.wenzel-logistics.com'])),'attestationObject'=>WebAuthn::base64url("\xa3\x63fmt\x64none\x67attStmt\xa0\x68authData".$bytes($authData)),'transports'=>['internal']]]];
 $r=$http('/system/device-requests/new',$payload,true,$csrf);$check($r['status']===200&&(json_decode($r['body'],true)['ok']??false),'HTTP registration submits pending request');
 $r=$http('/system/device-requests/new',$payload,true,$csrf);$check($r['status']===403,'HTTP challenge replay rejected');
 $r=$http('/system/device-requests/new');$check(str_contains($r['body'],'HTTP-Testgerät')&&str_contains($r['body'],'Wartet auf Sysadmin'),'Saved request reloads');
 $r=$http('/system/users/device-requests');$check($r['status']===403,'Normal user cannot read queue');
 $r=$http('/system/users/device-requests',['id'=>1,'decision'=>'approved','_csrf'=>$csrf]);$check($r['status']===403,'Normal user cannot approve');
 $http('/fixture/session?actor=3');$r=$http('/system/users/device-requests');$check($r['status']===403,'Superadmin cannot read queue');
 $http('/fixture/session?actor=1');$r=$http('/system/users/device-requests');$csrf=$token($r);$check($r['status']===200&&str_contains($r['body'],'HTTP-Testgerät'),'Sysadmin sees request');
 preg_match('/Antrag #(\d+) · HTTP-Testgerät/',$r['body'],$m);$requestId=(int)($m[1]??0);$check($requestId>0,'Exact request displayed');
 $r=$http('/system/users/device-requests',['id'=>$requestId,'decision'=>'approved']);$check($r['status']===419,'Approval CSRF required');
 $r=$http('/system/users/device-requests',['id'=>$requestId,'decision'=>'approved','_csrf'=>$csrf]);$check($r['status']===302,'Sysadmin approves via actual controller');
 $r=$http('/system/users/device-requests');$check(!str_contains($r['body'],'HTTP-Testgerät'),'Decision persists and leaves queue');
 $http('/fixture/session?actor=2');$r=$http('/system/device-requests/new');$check(str_contains($r['body'],'HTTP-Testgerät')&&str_contains($r['body'],'Freigegeben'),'Applicant sees approved state after reload');
 echo "device registration requests HTTP tests passed\n";
} finally {unlink($cookie);}
