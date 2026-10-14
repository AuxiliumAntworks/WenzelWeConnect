<?php
use App\Tenancy\TenantOfferPublicPortal;
use App\Services\{OfferPortalTokenService,OfferPublicPortalService};

$pdo->exec('ALTER TABLE customers ADD COLUMN IF NOT EXISTS email VARCHAR(254),ADD COLUMN IF NOT EXISTS phone VARCHAR(80)');
foreach(['salutation','title','position','department','phone','mobile'] as $column)$pdo->exec("ALTER TABLE customer_contacts ADD COLUMN IF NOT EXISTS `$column` VARCHAR(150)");
foreach(['show_on_pdf','show_on_offer'] as $column)$pdo->exec("ALTER TABLE offer_contact_assignments ADD COLUMN IF NOT EXISTS $column TINYINT DEFAULT 1");
foreach(['role_title','phone','mobile','photo_path'] as $column)$pdo->exec("ALTER TABLE wenzel_contacts ADD COLUMN IF NOT EXISTS $column VARCHAR(254)");
$pdo->exec("UPDATE customers SET name='Musterunternehmen Internationale Transportorganisation GmbH & Co KG',email='company@example.invalid',phone='+43 123 456' WHERE id=1");
$pdo->exec("UPDATE customer_contacts SET title='Dr.',first_name='Maximilian',last_name='Mustermann',position='Leitung Internationale Logistik und Organisation',email='client@example.invalid',mobile='+43 111 222' WHERE id=21");
$pdo->exec("UPDATE offers SET customer_contact_id=21,offer_date='2026-10-06',valid_until='2026-11-30',title='Langstreckentransporte – Musterangebot für die internationale Transportorganisation' WHERE id=9901");
$pdo->exec("UPDATE wenzel_contacts SET name='Alexandra Beispiel – Internationale Transportkoordination',role_title='Innendienst',phone='+43 333 444' WHERE id=9911");
$pdo->exec("UPDATE wenzel_contacts SET name='Sebastian Muster – Kundenbetreuer Österreich',role_title='Kundenbetreuer',mobile='+43 555 666' WHERE id=9912");
$pdo->exec('UPDATE tenant_offer_public_links SET is_enabled=1');
$_SESSION=['_csrf'=>str_repeat('c',64),'user_id'=>1,'tenant_id'=>$g];
$portal=new TenantOfferPublicPortal($pdo);$view=new App\Views\ViewRenderer();
$evidence=getenv('WECONNECT_PORTAL_TEST_EVIDENCE');
if($evidence){repairAssert(is_dir($evidence)&&str_starts_with(realpath($evidence),'/private/tmp/'),'Invalid portal evidence directory');}
$comparisons=0;
foreach(['sent','review','accepted','rejected'] as $state){
    $pdo->prepare('UPDATE offers SET status=?,customer_response_status=?,accepted_at=? WHERE id=9901')->execute([$state,$state==='review'?'change_requested':$state,$state==='accepted'?'2026-10-06 12:30:00':null]);
    foreach([[],['error'=>'reason'],['error'=>'save'],['done'=>'accepted']] as $query){
        $_ENV['TENANT_OFFER_READS']='0';
        $legacyOffer=OfferPortalTokenService::find($pdo,$token);
        $old=$view->render('offers/public-portal',OfferPublicPortalService::pageData($pdo,$legacyOffer,$query)+['token'=>$token,'portalNoindexNofollow'=>true]);
        $_ENV['TENANT_OFFER_READS']='1';
        $new=$view->render('offers/public-portal',$portal->page($token,$query,$http['HTTP_HOST']));
        repairAssert($new===$old,'Portal HTML differs: '.$state.'/'.json_encode($query));$comparisons++;
        if($evidence&&!$query){file_put_contents($evidence.'/portal-'.$state.'.html',$new);file_put_contents($evidence.'/legacy-'.$state.'.html',$old);}
    }
}
repairAssert($comparisons===16,'Incomplete portal parity matrix');
$before=$pdo->query('SELECT * FROM offers WHERE id=9901')->fetch();$actionsBefore=(int)$pdo->query('SELECT COUNT(*) FROM offer_customer_actions')->fetchColumn();
$portal->page($token,[], $http['HTTP_HOST']);repairAssert($pdo->query('SELECT * FROM offers WHERE id=9901')->fetch()===$before&&(int)$pdo->query('SELECT COUNT(*) FROM offer_customer_actions')->fetchColumn()===$actionsBefore&&!$pdo->inTransaction(),'Reading portal changed data');
$deniedPortal=static function(callable $read):void{try{$read();throw new RuntimeException('Denied portal read succeeded');}catch(DomainException){}};
$deniedPortal(fn()=>$portal->page($token,[],'weconnect.global-mind.at'));
$pdo->exec('UPDATE offers SET customer_contact_id=22 WHERE id=9901');$deniedPortal(fn()=>$portal->page($token,[],$http['HTTP_HOST']));$pdo->exec('UPDATE offers SET customer_contact_id=21 WHERE id=9901');
$pdo->exec("DELETE FROM tenant_internal_contacts WHERE tenant_id=$w AND contact_id=9912");
$data=$portal->page($token,[],$http['HTTP_HOST']);repairAssert($data['salesContact']===null&&$data['processorContact']['id']===9911,'Foreign internal contact displayed');$pdo->exec("INSERT INTO tenant_internal_contacts VALUES($w,9912)");
$pdo->exec("UPDATE offer_contact_assignments SET show_on_pdf=0,show_on_offer=0 WHERE offer_id=9901 AND assignment_role='processor'");repairAssert($portal->page($token,[],$http['HTTP_HOST'])['processorContact']===null,'Hidden contact appeared');$pdo->exec('UPDATE offer_contact_assignments SET show_on_pdf=1,show_on_offer=1 WHERE offer_id=9901');
$pdo->exec('UPDATE tenant_offer_public_links SET is_enabled=0');$deniedPortal(fn()=>$portal->page($token,[],$http['HTTP_HOST']));$pdo->exec('UPDATE tenant_offer_public_links SET is_enabled=1');
$pdo->exec('UPDATE offers SET customer_contact_id=NULL WHERE id=9901');$empty=$portal->page($token,[],$http['HTTP_HOST']);repairAssert($empty['customerContactName']===''&&$empty['defaultCustomerEmail']==='company@example.invalid','Company fallback changed');
$assign([]);$empty=$portal->page($token,[],$http['HTTP_HOST']);repairAssert($empty['processorContact']===null&&$empty['salesContact']===null,'Empty contacts changed');
if($evidence)file_put_contents($evidence.'/portal-empty.html',$view->render('offers/public-portal',$empty));

// Real HTTP controller, session/CSRF, existing redirects and real decision/archive/mail adapters.
$pdo->exec('CREATE TABLE portal_test_mails(id INT AUTO_INCREMENT PRIMARY KEY,recipient VARCHAR(254),tenant_id INT,subject TEXT)');
$dir=sys_get_temp_dir().'/weconnect-portal-http-'.bin2hex(random_bytes(6));mkdir($dir,0700);$httpProcess=null;
$probe=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);$address=stream_socket_get_name($probe,false);fclose($probe);
try{
    $httpProcess=proc_open([PHP_BINARY,'-S',$address,__DIR__.'/tenant_public_offer_portal_router.php'],[['pipe','r'],['file',$dir.'/http.log','a'],['file',$dir.'/http.log','a']],$pipes,dirname(__DIR__,2),['WECONNECT_TRANSITION_TEST_RUNTIME'=>$runtime,'WECONNECT_PORTAL_TEST_DATABASE'=>$database,'WECONNECT_PORTAL_HTTP_ROOT'=>$dir]);
    repairAssert(is_resource($httpProcess),'No portal HTTP server');fclose($pipes[0]);
    for($i=0;$i<40;$i++){$probe=@stream_socket_client('tcp://'.$address,$errno,$error,.05);if($probe){fclose($probe);break;}usleep(25000);}
    $request=static function(string $query,string $method='GET',array $post=[],string $cookie='',string $host='weconnect.wenzel-logistics.com')use($address):array{
        $ctx=stream_context_create(['http'=>['method'=>$method,'header'=>'Host: '.$host."\r\nContent-Type: application/x-www-form-urlencoded\r\nCookie: ".$cookie."\r\n",'content'=>http_build_query($post),'ignore_errors'=>true,'follow_location'=>0,'timeout'=>35]]);
        $body=file_get_contents('http://'.$address.'/angebot?'.$query,false,$ctx);return [(string)$body,implode("\n",$http_response_header??[])];
    };
    $resetAccepted();$q=http_build_query(['token'=>$token]);[$body,$headers]=$request($q);
    repairAssert(str_contains($headers,'200 OK')&&str_contains($body,'Rückmeldung zum Angebot')&&!str_contains($body,'Lokale Leseansicht'),'Full portal HTTP not restored');
    foreach(['no-store','Referrer-Policy: no-referrer','X-Robots-Tag: noindex'] as $header)repairAssert(str_contains($headers,$header),'Missing privacy header '.$header);
    preg_match('/name="_csrf" value="([^"]+)"/',$body,$csrf);preg_match('/Set-Cookie: ([^;]+)/i',$headers,$cookie);repairAssert(isset($csrf[1],$cookie[1]),'Portal CSRF session missing');
    $baseline=(int)$pdo->query('SELECT COUNT(*) FROM offer_customer_actions')->fetchColumn();
    [$body,$headers]=$request($q,'POST',['customer_action'=>'accepted']);repairAssert(str_contains($headers,'419'),'Missing CSRF accepted');
    [$body,$headers]=$request($q,'POST',['_csrf'=>$csrf[1],'token'=>$token,'customer_action'=>'rejected'],$cookie[1]);repairAssert(str_contains($headers,'302')&&str_contains($headers,'error=reason'),'Reason error redirect changed');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_customer_actions')->fetchColumn()===$baseline,'Invalid form wrote decision');
    foreach(['change_requested','rejected'] as $action){
        [$body,$headers]=$request($q,'POST',['_csrf'=>$csrf[1],'token'=>$token,'customer_action'=>$action,'reason'=>'Synthetic HTTP reason','customer_name'=>'Test client','customer_email'=>'client@example.invalid','tenant'=>$g,'id'=>4],$cookie[1]);
        repairAssert(str_contains($headers,'302')&&str_contains($headers,'done='.$action),'Existing decision redirect changed');
        repairAssert($pdo->query('SELECT customer_response_status FROM offers WHERE id=9901')->fetchColumn()===$action,'HTTP response not stored');
    }
    $beforeArchive=$archiveCount();$beforeMail=(int)$pdo->query('SELECT COUNT(*) FROM portal_test_mails')->fetchColumn();
    [$body,$headers]=$request($q,'POST',['_csrf'=>$csrf[1],'token'=>$token,'customer_action'=>'accepted'],$cookie[1]);
    repairAssert(str_contains($headers,'done=accepted')&&$archiveCount()===$beforeArchive+1&&(int)$pdo->query('SELECT COUNT(*) FROM portal_test_mails')->fetchColumn()===$beforeMail+1,'Complete HTTP acceptance failed: '.file_get_contents($dir.'/http.log'));
    [$body,$headers]=$request($q.'&done=accepted','GET',[],$cookie[1]);repairAssert(str_contains($body,'Angebot angenommen')&&!str_contains($body,'<form'),'Accepted portal still offers actions');
    $request($q,'POST',['_csrf'=>$csrf[1],'token'=>$token,'customer_action'=>'accepted'],$cookie[1]);repairAssert($archiveCount()===$beforeArchive+1&&(int)$pdo->query('SELECT COUNT(*) FROM portal_test_mails')->fetchColumn()===$beforeMail+1,'HTTP repeat duplicated archive/mail');
    foreach(['token[]=bad','token=bad',$q.'&link=1'] as $bad){[$body,$headers]=$request($bad);repairAssert(str_contains($headers,'404'),'Malformed portal reference accepted');}
    [$body,$headers]=$request($q,'POST',['_csrf'=>$csrf[1],'token'=>str_repeat('f',48),'customer_action'=>'accepted'],$cookie[1]);repairAssert(str_contains($headers,'404'),'Conflicting query/body token accepted');
    [$body,$headers]=$request($q,'GET',[],'','weconnect.global-mind.at');repairAssert(str_contains($headers,'404'),'Foreign domain accepted');
    $pdo->exec('UPDATE tenant_offer_public_links SET is_enabled=0');[$body,$headers]=$request($q,'POST',['_csrf'=>$csrf[1],'token'=>$token,'customer_action'=>'accepted'],$cookie[1]);repairAssert(str_contains($headers,'404'),'Revoked open form accepted');
    if($evidence)file_put_contents($evidence.'/portal-http.log',file_get_contents($dir.'/http.log'));
}finally{
    if(is_resource($httpProcess)){proc_terminate($httpProcess);proc_close($httpProcess);}$cleanup($dir);
}
echo "Portal: 16 byte-identical legacy HTML comparisons, contacts/customer ownership, empty/hidden/foreign contacts, read-only capture, actual HTTP CSRF/form/redirect/decision/PDF/archive/mail chain, replay and revocation passed.\n";
