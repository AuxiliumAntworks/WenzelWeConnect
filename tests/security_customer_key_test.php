<?php
require __DIR__.'/support/mail_calendar_customer_bootstrap.php';
use App\Services\CustomerAccessCipher as Cipher;
$appKey='test-only-master-secret-at-least-32-characters';$_ENV['APP_KEY']=$appKey;
$pdo=packageFixture();$key=str_repeat('k',32);$setting='customer_request_access_crypto_secret';
communicationSetting($pdo,$setting,base64_encode($key));
$iv=random_bytes(12);$tag='';$code='WZL-ABCD-EFGH-JKLM-NPQR';
$bytes=openssl_encrypt($code,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag,'wenzel-request-access');$legacy='v1.'.base64_encode($iv.$tag.$bytes);
mailSame($code,Cipher::decrypt($pdo,$legacy),'Historical payload survives wrapping');
$stored=(string)$pdo->query("SELECT setting_value FROM offer_settings WHERE setting_key='$setting'")->fetchColumn();
mailCheck(str_starts_with($stored,'wrapped:v1:')&&!str_contains($stored,base64_encode($key)),'Database no longer contains plaintext key');
mailSame($key,Cipher::key($pdo),'HMAC key unchanged so existing lookup hashes remain valid');
mailSame($stored,(string)$pdo->query("SELECT setting_value FROM offer_settings WHERE setting_key='$setting'")->fetchColumn(),'Upgrade is idempotent');
// Historical integration payloads use this same root key with distinct contexts.
foreach ([
 [App\Services\M365TokenCipher::class, '|wenzel-m365-token-v1', 'wenzel-m365-token'],
 [App\Services\HmrcVatCipher::class, '|wenzel-hmrc-vat-v1', 'wenzel-hmrc-vat'],
 [App\Services\DashboardGreetingCipher::class, '|wenzel-dashboard-greeting-ai-v1', 'wenzel-dashboard-greeting-ai'],
] as [$class,$suffix,$aad]) {
 $iv=random_bytes(12);$tag='';$plain='historical-fixture-secret';
 $bytes=openssl_encrypt($plain,'aes-256-gcm',hash('sha256',$key.$suffix,true),OPENSSL_RAW_DATA,$iv,$tag,$aad);
 $payload='v1.'.rtrim(strtr(base64_encode($iv.$tag.$bytes),'+/','-_'),'=');
 mailSame($plain,$class::decrypt($pdo,$payload),$class.' historical payload survives key migration');
}
$iv=random_bytes(12);$tag='';
$bytes=openssl_encrypt('historical-portal-password','aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag,'wenzel-tender-portal');
mailSame('historical-portal-password',App\Services\TenderCredentialService::portalPasswordDecrypt('v1.'.base64_encode($iv.$tag.$bytes),$pdo),'Historical portal password survives key migration');
$_ENV['APP_KEY']=str_repeat('wrong',10);
try{Cipher::key($pdo);throw new LogicException('Wrong master accepted');}catch(RuntimeException $e){if($e instanceof LogicException)throw $e;}
$_ENV['APP_KEY']='';
try{Cipher::key($pdo);throw new LogicException('Missing master accepted');}catch(RuntimeException $e){if($e instanceof LogicException)throw $e;}
$_ENV['APP_KEY']=$appKey;
$fresh=packageFixture();$before=(int)$fresh->query('SELECT COUNT(*) FROM offer_settings')->fetchColumn();
mailSame(hash('sha256',$appKey,true),Cipher::key($fresh),'New installation derives key solely from APP_KEY');
mailSame($before,(int)$fresh->query('SELECT COUNT(*) FROM offer_settings')->fetchColumn(),'No new database key');
$pdo->prepare('UPDATE offer_settings SET setting_value=? WHERE setting_key=?')->execute(['wrapped:v1:broken',$setting]);
try{Cipher::key($pdo);throw new LogicException('Corrupt key accepted');}catch(RuntimeException $e){if($e instanceof LogicException)throw $e;}
echo "customer key protection tests passed\n";
