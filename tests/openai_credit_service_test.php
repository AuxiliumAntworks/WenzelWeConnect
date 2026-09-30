<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

use App\Services\OpenAiCreditAmount as Amount;
use App\Services\OpenAiCreditService as Service;

function creditCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
$directory = sys_get_temp_dir().'/weconnect-credit-'.bin2hex(random_bytes(6));
mkdir($directory, 0700);
$log = $directory.'/errors.log';
ini_set('error_log', $log);
$now = gmmktime(12, 0, 0, 9, 29, 2026);
$_ENV['OPENAI_ADMIN_API_KEY'] = 'sk-admin-synthetic-credit-test-only';
$_ENV['OPENAI_PREPAID_INITIAL_CREDIT'] = '20.00';
$_ENV['OPENAI_CREDIT_START_DATE'] = '2026-09-29';
$clock = static function () use (&$now): int { return $now; };
$clear = static function () use ($directory): void { @unlink($directory.'/balance.json'); };
$reply = static fn(string $values, bool $more = false, ?string $cursor = null): string => '{"data":[{"results":['.$values.']}],"has_more":'.($more ? 'true' : 'false').',"next_page":'.json_encode($cursor).'}';
$result = static fn(string $amount, string $currency = 'usd'): string => '{"object":"organization.costs.result","amount":{"currency":"'.$currency.'","value":'.$amount.'}}';
try {
    $calls = [];
    $service = new Service(static function (array $query, string $key, int $timeout) use (&$calls, $reply, $result): string {
        $calls[] = $query;
        creditCheck($key === $_ENV['OPENAI_ADMIN_API_KEY'] && $timeout > 0 && $timeout <= 15000, 'Transport configuration');
        if (!isset($query['page'])) { return $reply('', true, 'cursor-123/"456'); }
        return $reply($result('0.0006856'));
    }, $directory, $clock);
    $balance = $service->balance();
    creditCheck($balance['status'] === 'ok', 'Costs should be available');
    creditCheck($balance['initial_credit'] === '20.000000000000' && $balance['total_cost'] === '0.000685600000' && $balance['remaining_credit'] === '19.999314400000', 'User example must be exact');
    creditCheck($balance['currency'] === 'USD' && $balance['last_updated'] === $now, 'Balance metadata');
    creditCheck(count($calls) === 2 && $calls[1]['page'] === 'cursor-123/"456', 'Pagination cursor must survive JSON handling');
    creditCheck($calls[0] === ['start_time'=>gmmktime(0,0,0,9,29,2026),'bucket_width'=>'1d','limit'=>180], 'Must request complete organization without an additional intraday end boundary');
    creditCheck($service->balance() === $balance && count($calls) === 2, 'Cache hit contacted API');
    $now += 599; $service->balance(); creditCheck(count($calls) === 2, 'Cache expired too soon');
    $now++; $service->balance(); creditCheck(count($calls) === 4, 'Cache did not expire');
    $_ENV['OPENAI_PREPAID_INITIAL_CREDIT'] = '40.00';
    creditCheck($service->balance()['remaining_credit'] === '39.999314400000' && count($calls) === 6, 'Top-up not reflected immediately');
    $_ENV['OPENAI_CREDIT_START_DATE'] = '2026-09-28'; $service->balance(); creditCheck(count($calls) === 8, 'Start date did not invalidate cache');
    $_ENV['OPENAI_ADMIN_API_KEY'] = 'sk-admin-other-synthetic-credit-test'; $service->balance(); creditCheck(count($calls) === 10, 'Key rotation did not invalidate cache');
    creditCheck(!str_contains(file_get_contents($directory.'/balance.json'), 'sk-admin-'), 'Cache contains key');
    $_ENV['OPENAI_PREPAID_INITIAL_CREDIT'] = '20.00';
    // Sanitized shape of the reported response: current day's bucket ends tomorrow,
    // and the cost is a JSON number with many trailing zeros, not a rounded float.
    $_ENV['OPENAI_CREDIT_START_DATE'] = '2026-09-01';
    $oldIdentity = hash('sha256', json_encode([$_ENV['OPENAI_ADMIN_API_KEY'], '2026-09-01', '20.000000000000']));
    file_put_contents($directory.'/balance.json', json_encode(['identity'=>$oldIdentity, 'checked_at'=>$now,
        'balance'=>array_replace($balance, ['total_cost'=>'0.000000000000', 'remaining_credit'=>'20.000000000000'])]));
    $reportedCalls = 0;
    $reported = new Service(static function (array $query) use (&$reportedCalls, $now): string {
        $reportedCalls++;
        creditCheck($query['start_time'] === 1788220800 && !isset($query['end_time']) && !isset($query['group_by']), 'Known working query parameters changed');
        creditCheck($now < 1790726400, 'Fixture must run during the current cost bucket');
        return '{"object":"page","data":[{"object":"bucket","start_time":1788220800,"end_time":1788307200,"results":[]},{"object":"bucket","start_time":1790640000,"end_time":1790726400,"results":[{"object":"organization.costs.result","amount":{"currency":"usd","value":0.0006856000000000000000000000000},"project_id":null,"line_item":null}]}],"has_more":false,"next_page":null}';
    }, $directory, $clock);
    $reportedBalance = $reported->balance();
    creditCheck($reportedCalls === 1 && $reportedBalance['total_cost'] === '0.000685600000' && $reportedBalance['remaining_credit'] === '19.999314400000', 'Old zero cache or reported current-day costs handled incorrectly');
    creditCheck($reported->balance() === $reportedBalance && $reportedCalls === 1, 'New query cache not reused');
    $clear();
    $multi = new Service(static fn() => '{"data":[{"results":[]},{"results":['.$result('0.1').','.$result('0.2').','.$result('6.856e-4').','.$result('-0.05').']}],"has_more":false}', $directory, $clock);
    creditCheck($multi->balance()['total_cost'] === '0.250685600000', 'Multiple buckets/results, exponent or negative adjustment');
    $clear(); creditCheck((new Service(static fn()=>$reply($result('21')), $directory, $clock))->balance()['remaining_credit'] === '-1.000000000000', 'Negative balance must not be clamped');
    $clear(); creditCheck((new Service(static fn()=>$reply(''), $directory, $clock))->balance()['total_cost'] === '0.000000000000', 'Empty bucket must be valid zero');
    $_ENV['OPENAI_PREPAID_INITIAL_CREDIT'] = '0';
    creditCheck((new Service(static fn()=>$reply(''), $directory, $clock))->balance()['remaining_credit'] === '0.000000000000', 'Zero credit must not become default credit');
    $_ENV['OPENAI_PREPAID_INITIAL_CREDIT'] = '20.00';
    foreach (['{}','not-json',$reply($result('1','eur')), $reply('{"amount":{"currency":"usd"}}'), $reply($result('null')), $reply($result('true')), $reply($result('1e30')), '{"data":[{}],"has_more":false}', '{"data":[],"has_more":"false"}', $reply('',true,null), $reply('',true,'')] as $bad) {
        $clear(); $failedCalls = 0;
        $broken = new Service(static function () use ($bad, &$failedCalls): string { $failedCalls++; return $bad; }, $directory, $clock);
        $failed = $broken->balance();
        creditCheck($failed['status'] === 'unavailable' && $failed['total_cost'] === null && $failed['remaining_credit'] === null && $failed['last_updated'] === null, 'Malformed response produced apparent credit');
        $broken->balance(); creditCheck($failedCalls === 1, 'Failure not cached');
    }
    $clear(); $cycleCalls = 0;
    $cycle = new Service(static function () use (&$cycleCalls, $reply, $result): string { $cycleCalls++; return $reply($result('1'), true, 'same'); }, $directory, $clock);
    creditCheck($cycle->balance()['status'] === 'unavailable' && $cycleCalls === 2, 'Pagination cycle must discard partial total');
    $clear(); $pageCalls = 0;
    $partial = new Service(static function () use (&$pageCalls, $reply, $result): string {
        if (++$pageCalls === 1) { return $reply($result('1'), true, 'next'); }
        throw new RuntimeException('Authorization: Bearer '.$_ENV['OPENAI_ADMIN_API_KEY'], 429);
    }, $directory, $clock);
    creditCheck($partial->balance()['remaining_credit'] === null, 'Partial total used after API failure');
    creditCheck(!str_contains(file_get_contents($log), 'sk-admin-') && !str_contains(file_get_contents($log), 'Authorization'), 'Log leaked credentials');
    creditCheck(str_contains(file_get_contents($log), 'code=429'), 'Safe diagnostic missing');
    $clear(); file_put_contents($directory.'/balance.json','broken cache');
    creditCheck($multi->balance()['status'] === 'ok', 'Corrupt cache not recovered');
    $lock = fopen($directory.'/balance.lock','c'); flock($lock,LOCK_EX);
    creditCheck($service->balance()['status'] === 'unavailable', 'Concurrent refresh should not block or duplicate requests');
    flock($lock,LOCK_UN); fclose($lock);
    $unexpectedCalls = 0;
    $never = static function () use (&$unexpectedCalls): string { $unexpectedCalls++; throw new LogicException('Transport must not be called'); };
    foreach (['', '2026-02-30', '2026-09-30', '2026-9-29', 'invalid'] as $date) {
        $_ENV['OPENAI_CREDIT_START_DATE'] = $date;
        creditCheck((new Service($never,$directory,$clock))->balance()['status'] === 'unavailable','Invalid/missing date');
    }
    $_ENV['OPENAI_CREDIT_START_DATE'] = '2026-09-29';
    foreach (['', 'sk-proj-unrelated', "sk-admin-bad\r\nInjected: header"] as $key) {
        $_ENV['OPENAI_ADMIN_API_KEY'] = $key;
        creditCheck((new Service($never,$directory,$clock))->balance()['status'] === 'unavailable','Invalid/missing key');
    }
    $_ENV['OPENAI_ADMIN_API_KEY'] = 'sk-admin-synthetic-credit-test-only';
    foreach (['-1', 'not-a-number', '1e50'] as $initial) {
        $_ENV['OPENAI_PREPAID_INITIAL_CREDIT'] = $initial;
        creditCheck((new Service($never,$directory,$clock))->balance()['status'] === 'unavailable','Invalid initial credit');
    }
    $_ENV['OPENAI_PREPAID_INITIAL_CREDIT'] = '20';
    creditCheck((new Service($never,$directory.'/errors.log',$clock))->balance()['status'] === 'unavailable','Cache filesystem failure');
    creditCheck($unexpectedCalls === 0, 'Invalid configuration or unusable cache contacted API');
    foreach (['0'=>'0.0000','0.0006856'=>'0.0007','19.9993144'=>'19.9993','20'=>'20.0000','-1'=>'-1.0000','0.000000001'=>'0.000000001','-0.000000001'=>'-0.000000001'] as $value=>$expected) {
        creditCheck(Amount::display((string)$value) === $expected, 'Display rounding: '.$value);
    }
    creditCheck(Amount::decimal(Amount::units('0.0000000000005')) === '0.000000000001', '12-place rounding');
    creditCheck(Amount::decimal(Amount::units('1e-20')) === '0.000000000000', 'Subprecision amount');
    creditCheck(Amount::units(Amount::decimal(PHP_INT_MAX)) === PHP_INT_MAX, 'Maximum amount round-trip');
    try { Amount::add(PHP_INT_MAX, 1); throw new LogicException('Overflow not detected'); }
    catch (RuntimeException $e) { creditCheck($e->getMessage() === 'Amount overflow', 'Unexpected overflow error'); }
    echo "OpenAI credit: exact amounts, pagination, cache/expiry/rotation, errors, redaction and display passed.\n";
} finally {
    foreach (glob($directory.'/*') ?: [] as $path) { unlink($path); }
    rmdir($directory);
}
