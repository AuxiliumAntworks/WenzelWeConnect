<?php
declare(strict_types=1);
namespace App\Services {
    // Exercise the production transport branches without contacting a provider.
    function curl_init($url): object { $GLOBALS['aiCalls']++; return (object)['url'=>$url, 'options'=>[]]; }
    function curl_setopt_array($handle, $options): bool { $handle->options = $options; return true; }
    function curl_exec($handle): string|bool {
        if ($GLOBALS['aiTransportFailure']) { return false; }
        $body = $GLOBALS['aiBody'];
        if (isset($handle->options[CURLOPT_WRITEFUNCTION])) { ($handle->options[CURLOPT_WRITEFUNCTION])($handle, $body); return true; }
        return $body;
    }
    function curl_getinfo($handle, $option): int { return $GLOBALS['aiHttp']; }
    function curl_close($handle): void {}
    function curl_errno($handle): int { return 28; }
    function curl_error($handle): string { return 'synthetic secret error'; }
    final class DashboardGreetingSchemaService { public static function schemaReady($pdo): bool { return true; } }
    final class DashboardGreetingCipher { public static function decrypt($pdo, $value): string { return $value; } }
    final class DashboardGreetingTimeService { public static function scopes($pdo): array { return ['all'=>'All']; } }
    final class DashboardGreetingService { public static function saveQuote(...$args): void {} }
    final class OfferSettingStore {
        public static function get($pdo, $key, $default = ''): string {
            return match ($key) {
                'dashboard_greeting_ai_endpoint'=>'https://provider.invalid/chat?key=secret',
                'dashboard_greeting_ai_model'=>'test-model',
                default=>'sk-test-secret',
            };
        }
    }
}
namespace {
    require __DIR__.'/../app/bootstrap.php';
    use App\Services\AiRequestLogService as Log;
    use App\Services\AiRequestLogContext as Context;
    use App\Services\ContactSignatureAiService as Contact;
    use App\Services\OfferLoadingImportAiService as Loading;
    use App\Services\OpenAiCreditService as Credit;
    use App\Services\DashboardGreetingAiService as Greeting;
    function checkAiLog(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
    function failsAiLog(Closure $work): void { try { $work(); } catch (RuntimeException $e) { return; } throw new LogicException('Failure expected'); }
    $rows = []; $aiCalls = 0; $aiHttp = 200; $aiBody = ''; $aiTransportFailure = false;
    $log = new Log(static function (array $row) use (&$rows): void { $rows[] = $row; });
    $_SESSION = ['user_id'=>42, 'tenant_workspace'=>['actor'=>42,'tenant'=>7]];
    $settings = ['enabled'=>true,'api_key'=>'sk-test-secret','model'=>'test-model','infer_salutation'=>false,'normalize_phone'=>false,'additional_instructions'=>''];
    $reply = static fn(array $fields): string => json_encode(['status'=>'completed','usage'=>['input_tokens'=>12,'output_tokens'=>4,'total_tokens'=>16],
        'output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($fields)]]]]]);
    $contact = new Contact(configuration:$settings, requestLog:$log);
    $aiBody = $reply(array_fill_keys(Contact::FIELDS, ''));
    $contact->extract('private input text');
    checkAiLog(count($rows) === 1 && $rows[0]['status'] === 'success' && $rows[0]['http_status'] === 200 && $rows[0]['total_tokens'] === 16, 'Contact metadata');
    checkAiLog($rows[0]['user_id'] === 42 && $rows[0]['tenant_id'] === 7 && $rows[0]['duration_ms'] >= 0, 'Actor/tenant/duration');
    $aiBody = $reply(['unexpected'=>'private response']); failsAiLog(fn()=>$contact->extract('private input'));
    checkAiLog(end($rows)['status'] === 'error' && end($rows)['total_tokens'] === 16, 'Invalid output with usage must fail');
    $aiBody = '{"status":"completed","output":[{"type":"message","content":[{"type":"refusal","refusal":"secret refusal"}]}]}';
    failsAiLog(fn()=>$contact->extract('private input'));
    checkAiLog(end($rows)['error_code'] === 422, 'Refusal missing');
    foreach ([401,403,429,500] as $aiHttp) {
        failsAiLog(fn()=>$contact->extract('private input'));
        checkAiLog(end($rows)['http_status'] === $aiHttp && end($rows)['status'] === 'error', 'Upstream status lost');
    }
    $aiHttp = 0; $aiTransportFailure = true;
    failsAiLog(fn()=>$contact->extract('private input'));
    checkAiLog(end($rows)['http_status'] === null && end($rows)['status'] === 'error', 'Timeout lost');
    $aiTransportFailure = false; $aiHttp = 200; $aiBody = 'invalid JSON';
    failsAiLog(fn()=>$contact->extract('private input'));
    checkAiLog(end($rows)['status'] === 'error', 'Malformed JSON marked successful');
    $before = count($rows);
    try { $contact->extract(''); } catch (InvalidArgumentException) {}
    failsAiLog(fn()=>(new Contact(configuration:array_replace($settings,['enabled'=>false]),requestLog:$log))->extract('input'));
    checkAiLog(count($rows) === $before, 'Local validation or disabled feature logged as request');
    $stop = array_fill_keys(['name','street','country','zip','city'], '') + ['customer_address_index'=>null];
    $aiBody = $reply(['rows'=>[], 'sender'=>$stop, 'recipient'=>$stop, 'warning'=>'']);
    (new Loading(configuration:$settings, requestLog:$log))->extract('private freight text', [], []);
    checkAiLog(end($rows)['operation'] === 'offer_loading' && end($rows)['status'] === 'success', 'Loading path unlogged');
    $aiBody = $reply(['rows'=>'bad']);
    failsAiLog(fn()=>(new Loading(configuration:$settings, requestLog:$log))->extract('private freight text', [], []));
    checkAiLog(end($rows)['status'] === 'error', 'Invalid loading output unlogged');
    $pdo = new class extends PDO { public function __construct() {} };
    $aiBody = json_encode(['choices'=>[['message'=>['content'=>'[{"quote_text":"private quote"}]']]], 'usage'=>['prompt_tokens'=>20,'completion_tokens'=>8,'total_tokens'=>28]]);
    Greeting::generate(99, $pdo, 3, 'private tone', $log);
    checkAiLog(end($rows)['operation'] === 'dashboard_greetings' && end($rows)['user_id'] === 99 && end($rows)['tenant_id'] === null && end($rows)['input_tokens'] === 20, 'Dashboard actor/chat usage');
    $aiBody = '{}'; failsAiLog(fn()=>Greeting::generate(99,$pdo,3,'private tone',$log));
    checkAiLog(end($rows)['status'] === 'error', 'Dashboard invalid output');
    $directory = sys_get_temp_dir().'/ai-log-test-'.bin2hex(random_bytes(6)); mkdir($directory,0700);
    ini_set('error_log', $directory.'/errors.log');
    try {
        $_ENV['OPENAI_ADMIN_API_KEY'] = 'sk-admin-synthetic'; $_ENV['OPENAI_CREDIT_START_DATE'] = '2026-09-01';
        $pageCalls = 0;
        $credit = new Credit(static function () use (&$pageCalls): string {
            $pageCalls++; return json_encode(['data'=>[], 'has_more'=>$pageCalls === 1, 'next_page'=>'private-cursor']);
        }, $directory, static fn()=>1790683200, $log);
        $before = count($rows);
        checkAiLog($credit->balance()['status'] === 'ok' && count($rows) === $before + 2, 'Costs must log each page');
        $credit->balance(); checkAiLog(count($rows) === $before + 2, 'Cache hit generated log');
        unlink($directory.'/balance.json'); $aiBody = '{"data":[],"has_more":false}';
        (new Credit(null, $directory, static fn()=>1790683200, $log))->balance();
        checkAiLog(end($rows)['operation'] === 'openai_costs' && end($rows)['http_status'] === 200 && end($rows)['model'] === null, 'Costs real transport metadata');
        unlink($directory.'/balance.json'); $aiHttp = 429;
        (new Credit(null, $directory, static fn()=>1790683200, $log))->balance();
        checkAiLog(end($rows)['status'] === 'error' && end($rows)['http_status'] === 429, 'Costs failure missing');
        $fallback = new Log(static function () { throw new RuntimeException('secret database failure'); }, $directory);
        checkAiLog($fallback->run('contact_signature','test-model',static fn()=>123) === 123, 'Log failure changed result');
        $original = new RuntimeException('private error', 502);
        try { $fallback->run('contact_signature','sk-secret',static function () use ($original) { throw $original; }); }
        catch (Throwable $e) { checkAiLog($e === $original, 'Logger masked original error'); }
        $lines = file($directory.'/requests-'.gmdate('Y-m-d').'.jsonl');
        checkAiLog(count($lines) === 2 && json_decode($lines[1],true)['model'] === null, 'Fallback missing/redaction');
        $failedLog = new Log(static function () { throw new RuntimeException(); }, $directory.'/errors.log/impossible');
        checkAiLog($failedLog->run('contact_signature','test-model',static fn()=>456) === 456, 'Fallback failure broke AI');
        $serialized = json_encode($rows).implode('', $lines).file_get_contents($directory.'/errors.log');
        foreach (['sk-test-secret','private input','private response','private quote','private tone','private-cursor','secret database','private error','provider.invalid'] as $secret) {
            checkAiLog(!str_contains($serialized, $secret), 'Sensitive content leaked: '.$secret);
        }
    } finally { foreach (glob($directory.'/*') as $file) { unlink($file); } rmdir($directory); }
    echo "AI request logging: all four callers, success/error, HTTP status, usage, cache, redaction and fallback passed.\n";
}
