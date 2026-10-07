<?php
declare(strict_types=1);
namespace App\Http\Controller {
    function require_login(): void {}
    function current_user_id(): int { return 7; }
    function redirect(string $url): never {
        ($GLOBALS['oauth_redirect_check'])($url);
        exit(0);
    }
}
namespace {
    if ($argc===1) {
        foreach(['connect','callback','bad-state','wrong-account'] as $scenario){
            $process=proc_open([PHP_BINARY,__FILE__,$scenario],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
            fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
            if(proc_close($process)!==0)throw new RuntimeException($scenario.': '.$out.$err);
        }
        echo "Shared calendar OAuth: explicit consent, pinned own identity, preserved defaults/legacy calendar and invalid state/account rejection passed.\n";
        exit(0);
    }
    require __DIR__.'/support/mail_communication_bootstrap.php';
    $pdo=mailFixture();
    $GLOBALS['mail_settings']=['auth_m365_client_id'=>'synthetic-client','auth_m365_client_secret'=>'synthetic-secret','auth_m365_tenant_id'=>'common','app_url'=>'https://weconnect.test'];
    $old=mailConnection($pdo,7,App\Services\M365ScopeService::standard(),'wenzel@example.test');
    App\Services\M365ConnectionService::setDefaultCalendar($pdo,7,$old);
    $pdo->exec("INSERT INTO user_m365_calendar_connections(user_id,microsoft_email,access_token,refresh_token,token_expires_at,created_at,updated_at) VALUES(7,'wenzel@example.test','old-access','old-refresh',9999999999,NOW(),NOW())");
    $oldConnection=$pdo->query('SELECT * FROM user_m365_connections WHERE id=1')->fetch();
    $oldLegacy=$pdo->query('SELECT * FROM user_m365_calendar_connections')->fetchAll();
    $controller=new App\Http\Controller\LeadMicrosoftOAuthController();
    if($argv[1]==='connect'){
        $_SESSION=[];$_GET=['mode'=>'shared_calendar','connection_id'=>$old];
        $GLOBALS['oauth_redirect_check']=static function(string $url):void {
            parse_str(parse_url($url,PHP_URL_QUERY),$query);
            mailSame('shared_calendar',$_SESSION['lead_m365_oauth']['mode'],'Dedicated mode retained');
            mailSame('/system/leads/mail-accounts?connected=1',$_SESSION['lead_m365_oauth']['return'],'Return to existing accounts page');
            mailCheck(App\Services\M365ScopeService::has($query['scope'],'Calendars.ReadWrite'),'Calendar consent requested');
            mailSame(false,$_SESSION['lead_m365_oauth']['sync_calendar'],'No implicit legacy sync');
            mailSame('consent',$query['prompt'],'Explicit permission renewal');
            mailCheck(App\Services\M365ScopeService::has($query['scope'],'Calendars.ReadWrite.Shared'),'Shared calendar consent requested');
        };
        $controller->connect();
    }
    $_SESSION=['lead_m365_oauth'=>['state'=>'synthetic-state','mode'=>'shared_calendar','connection_id'=>$old,'expected_microsoft_user_id'=>$oldConnection['microsoft_user_id'],'expected_email'=>'wenzel@example.test','sync_calendar'=>false,'scope'=>App\Services\M365ScopeService::join([App\Services\M365ScopeService::standard(),'Calendars.ReadWrite.Shared']),'return'=>'/system/leads/mail-accounts?connected=1']];
    $_GET=['state'=>$argv[1]==='bad-state'?'wrong':'synthetic-state','code'=>'synthetic-code'];
    $http=new MailGraphAdapter();
    $http->responses=[['body'=>json_encode(['access_token'=>'additional-access','refresh_token'=>'additional-refresh','expires_in'=>3600,'scope'=>App\Services\M365ScopeService::join([App\Services\M365ScopeService::standard(),'Calendars.ReadWrite.Shared'])])],['body'=>json_encode(['id'=>$argv[1]==='wrong-account'?'foreign-account':$oldConnection['microsoft_user_id'],'mail'=>'wenzel@example.test','displayName'=>'Synthetic owner'])]];
    $GLOBALS['oauth_redirect_check']=static function(string $url)use($pdo,$http,$argv,$oldConnection,$oldLegacy):void {
        mailSame((int)$oldConnection['is_default_calendar'],(int)$pdo->query('SELECT is_default_calendar FROM user_m365_connections WHERE id=1')->fetchColumn(),'Existing default unchanged');
        mailSame($oldLegacy,$pdo->query('SELECT * FROM user_m365_calendar_connections')->fetchAll(),'Legacy calendar data untouched');
        if(in_array($argv[1],['bad-state','wrong-account'],true)){
            mailCheck(str_starts_with($url,'/system/leads/mail-accounts?error='),'Invalid state returns error');
            mailSame($argv[1]==='bad-state'?0:2,count($http->requests),'Invalid state/account HTTP boundary');
            mailSame($oldConnection,$pdo->query('SELECT * FROM user_m365_connections WHERE id=1')->fetch(),'Invalid consent did not alter connection');
            mailSame(1,(int)$pdo->query('SELECT COUNT(*) FROM user_m365_connections')->fetchColumn(),'Invalid state saves no account');
            return;
        }
        mailSame('/system/leads/mail-accounts?connected=1',$url,'OAuth success return');
        $new=$pdo->query('SELECT * FROM user_m365_connections WHERE id=1')->fetch();
        mailCheck(App\Services\M365ScopeService::has($new['granted_scopes'],'Calendars.ReadWrite.Shared'),'Granted shared calendar scope retained');
        mailSame(7,(int)$new['user_id'],'Connection belongs to authenticated WeConnect user');
        mailSame((int)$oldConnection['is_default_calendar'],(int)$new['is_default_calendar'],'No changed calendar default');
        mailSame((int)$oldConnection['is_default_mail'],(int)$new['is_default_mail'],'Existing mail default unchanged');
        mailSame(2,count($http->requests),'Only token exchange and own-account lookup; no calendar provisioning');
        mailSame('POST',$http->requests[0]['method'],'Token exchange');
        mailSame('GET',$http->requests[1]['method'],'Account lookup');
        mailCheck(str_contains($http->requests[1]['url'],'/me?'),'Only current Microsoft account requested');
    };
    App\Services\GraphClient::usingTransport($http,fn()=>$controller->callback());
    throw new RuntimeException('Expected redirect');
}
