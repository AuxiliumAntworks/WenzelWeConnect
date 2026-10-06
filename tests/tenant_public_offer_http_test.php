<?php
declare(strict_types=1);
// The installer verifies markers, ownership, socket-only MariaDB and synthetic fixture.
ob_start();require dirname(__DIR__).'/tools/local-test/prepare-tenant-foundation.php';ob_end_clean();
function expectPublic(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function publicRequest(string $path,string $method='GET',string $content='',string $cookie=''):array{
    $context=stream_context_create(['http'=>['method'=>$method,'content'=>$content,'header'=>"Content-Type: application/x-www-form-urlencoded\r\nCookie: ".$cookie."\r\n",'ignore_errors'=>true,'follow_location'=>0,'timeout'=>10]]);
    $body=file_get_contents('http://127.0.0.1:8088'.$path,false,$context);
    return [$http_response_header??[],(string)$body];
}
$before=$pdo->query('SELECT public_access_token,public_access_enabled,hidden_at FROM offers WHERE id=1')->fetch();
expectPublic(is_array($before),'Synthetic offer missing');
$token=bin2hex(random_bytes(24));$hash=hash('sha256',$token);
$path='/angebot?token='.$token;
try{
    $s=$pdo->prepare('UPDATE offers SET public_access_token=?,public_access_enabled=1,hidden_at=NULL WHERE id=1');$s->execute([$token]);
    [$headers]=$r=publicRequest($path);expectPublic(str_contains($headers[0],'404'),'Unbound token not denied');
    $s=$pdo->prepare("INSERT INTO tenant_offer_public_links(token_hash,tenant_id,offer_id,is_enabled) SELECT ?,o.tenant_id,o.id,1 FROM offers o JOIN app_tenants t ON t.id=o.tenant_id AND t.code='wenzel' WHERE o.id=1");$s->execute([$hash]);
    [$headers,$body]=publicRequest($path);expectPublic(str_contains($headers[0],'200')&&str_contains($body,'Ihr Angebotsdownload'),'Read view failed');
    $joined=strtolower(implode("\n",$headers));expectPublic(str_contains($joined,'no-store')&&str_contains($joined,'referrer-policy: no-referrer')&&str_contains($joined,'noindex'),'Bearer privacy headers missing');
    expectPublic(str_contains($body,'angebot/download?token='),'Existing download action missing');
    // Positive downloads run in tenant_public_offer_download_mariadb_test.php with a complete, disposable PDF fixture.
    $pdo->prepare('UPDATE tenant_offer_public_links SET is_enabled=0 WHERE token_hash=?')->execute([$hash]);
    [$headers]=publicRequest('/angebot/download?token='.$token);expectPublic(str_contains($headers[0],'404'),'Revoked existing-token download accepted');
    $pdo->prepare('UPDATE tenant_offer_public_links SET is_enabled=1 WHERE token_hash=?')->execute([$hash]);
    [$headers]=publicRequest('/angebot/contact-photo?token='.$token.'&contact_id=1');expectPublic(str_contains($headers[0],'404'),'Unassigned contact photo not neutrally denied');
    [$headers]=publicRequest($path,'POST');expectPublic(str_contains($headers[0],'419'),'Missing CSRF accepted');
    [$loginHeaders,$loginBody]=publicRequest('/system/login/');
    preg_match('/name="_csrf"[^>]*value="([^"]+)"/',$loginBody,$csrf);
    preg_match('/^Set-Cookie: ([^;]+)/mi',implode("\n",$loginHeaders),$cookie);
    expectPublic(isset($csrf[1],$cookie[1]),'Anonymous CSRF session unavailable');
    [$headers]=publicRequest($path,'POST',http_build_query(['_csrf'=>html_entity_decode($csrf[1]),'action'=>'accept']),$cookie[1]);
    expectPublic(str_contains($headers[0],'302')&&str_contains(implode("\n",$headers),'error='),'Invalid action did not use existing error redirect');
    $pdo->exec('UPDATE offers SET hidden_at=NOW() WHERE id=1');
    [$headers]=publicRequest($path);expectPublic(str_contains($headers[0],'404'),'Hidden public offer visible');
    $pdo->exec('UPDATE offers SET hidden_at=NULL WHERE id=1');
    [$headers]=publicRequest($path);expectPublic(str_contains($headers[0],'200'),'Restored public offer missing');
    $s=$pdo->prepare('UPDATE tenant_offer_public_links SET is_enabled=0 WHERE token_hash=?');$s->execute([$hash]);
    [$headers]=publicRequest($path);expectPublic(str_contains($headers[0],'404'),'Revoked public link visible');
    echo "Public HTTP: existing view, bearer privacy, invalid response denial, hide/restore and revocation passed. Fixture restored.\n";
}finally{
    $s=$pdo->prepare('DELETE FROM tenant_offer_public_links WHERE token_hash=?');$s->execute([$hash]);
    $s=$pdo->prepare('UPDATE offers SET public_access_token=?,public_access_enabled=?,hidden_at=? WHERE id=1');$s->execute([$before['public_access_token'],$before['public_access_enabled'],$before['hidden_at']]);
}
