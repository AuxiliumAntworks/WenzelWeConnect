<?php
declare(strict_types=1);

namespace App\Auth {
    final class Auth {
        public static bool $allowed = true;
        public static function requirePermission(string $permission): void {
            if ($permission !== 'customers.edit' || !self::$allowed) { throw new \RuntimeException('permission denied'); }
        }
    }
}
namespace {
    require_once __DIR__.'/support/mail_communication_bootstrap.php';
    function require_login(): void { if (empty($GLOBALS['mail_logged_in'])) { throw new RuntimeException('login required'); } }
    function current_user_id(): int { return 7; }
    function csrf_check(): void { if (empty($GLOBALS['mail_csrf_ok'])) { throw new RuntimeException('csrf invalid'); } }

    $pdo = mailFixture(); $id = mailConnection($pdo);
    $controller = new App\Http\Controller\LeadMailAccountController();
    $scenario = (string)($argv[1] ?? '');
    if ($scenario !== '') {
        $GLOBALS['mail_logged_in'] = true;
        $GLOBALS['mail_csrf_ok'] = true;
        $http = new MailGraphAdapter();
        register_shutdown_function(function () use ($pdo,$http): void {
            echo json_encode(['sender'=>(int)($pdo->query('SELECT default_sender_mailbox_id FROM user_m365_mail_preferences WHERE user_id=7')->fetchColumn() ?: 0),
                'http_calls'=>count($http->requests), 'oauth_state_present'=>isset($_SESSION['lead_m365_oauth']), 'legacy_state_present'=>isset($_SESSION['lead_m365_state'])]);
        });
        if ($scenario === 'save') { $_POST = ['mailbox_id'=>1]; $controller->setDefaultSender(); }
        $oauth = new App\Http\Controller\LeadMicrosoftOAuthController();
        $_SESSION = ['lead_m365_oauth'=>['state'=>'expected'], 'lead_m365_state'=>'expected'];
        $_GET = $scenario === 'bad_state' ? ['state'=>'wrong','code'=>'must-not-be-exchanged']
            : ['state'=>'expected','error'=>'access_denied','error_description'=>'Consent abgelehnt'];
        App\Services\GraphClient::usingTransport($http, fn()=>$oauth->callback());
        throw new RuntimeException('Controller failed to redirect');
    }
    $actions = ['addMailbox','updateMailbox','removeMailbox','setDefault','setDefaultSender','disconnect'];
    foreach ($actions as $action) {
        $queries = count($pdo->queries);
        $GLOBALS['mail_logged_in'] = false;
        mailThrows(fn()=>$controller->$action(), 'login required');
        $GLOBALS['mail_logged_in'] = true;
        App\Auth\Auth::$allowed = false;
        mailThrows(fn()=>$controller->$action(), 'permission denied');
        App\Auth\Auth::$allowed = true;
        $GLOBALS['mail_csrf_ok'] = false;
        mailThrows(fn()=>$controller->$action(), 'csrf invalid');
        mailSame($queries, count($pdo->queries), 'Access and CSRF gates run before any database access: '.$action);
    }
    foreach (['save','bad_state','oauth_error'] as $scenario) {
        $output = []; $status = 0;
        exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.escapeshellarg($scenario).' 2>&1', $output, $status);
        mailSame(0, $status, 'Controller scenario '.$scenario.': '.implode("\n", $output));
        $response = json_decode(implode("\n", $output), true);
        mailCheck(is_array($response), 'Controller scenario emitted valid state');
        if ($scenario === 'save') { mailSame(1, $response['sender'], 'Successful controller mutation persists sender'); }
        else {
            mailSame(0, $response['http_calls'], 'Rejected OAuth callback never exchanges tokens');
            mailSame($scenario === 'bad_state', $response['oauth_state_present'], 'Only a matched OAuth state is consumed');
            mailSame($scenario === 'bad_state', $response['legacy_state_present'], 'Legacy OAuth state consumed together');
        }
    }
    App\Services\M365ConnectionService::assertRenewedIdentity(['expected_microsoft_user_id'=>'ms-id','expected_email'=>'joerg@example.test'], ['id'=>'ms-id','mail'=>'JOERG@example.test']);
    mailThrows(fn()=>App\Services\M365ConnectionService::assertRenewedIdentity(['expected_microsoft_user_id'=>'ms-id','expected_email'=>'joerg@example.test'], ['id'=>'other','mail'=>'joerg@example.test']), 'anderes Microsoft-Konto');
    mailThrows(fn()=>App\Services\M365ConnectionService::assertRenewedIdentity(['expected_microsoft_user_id'=>'legacy:old','expected_email'=>'joerg@example.test'], ['id'=>'ms-id','mail'=>'other@example.test']), 'anderes Microsoft-Konto');
    echo "mail account HTTP access test passed\n";
}
