<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Env;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Throwable;

/** Organization-wide costs, independent of contact recognition and tenant selection. */
final class OpenAiCreditService
{
    private const ENDPOINT = 'https://api.openai.com/v1/organization/costs';
    private const CACHE_SECONDS = 600;
    private const CACHE_VERSION = 2;
    private const MAX_RESPONSE_BYTES = 2097152;

    public function __construct(
        private readonly ?Closure $transport = null,
        private readonly ?string $cacheDirectory = null,
        private readonly ?Closure $clock = null,
        private readonly ?AiRequestLogService $requestLog = null,
    ) {}

    /** Money is returned as decimal strings; unavailable amounts are null, never zero. */
    public function balance(): array
    {
        $unavailable = ['status'=>'unavailable', 'initial_credit'=>null, 'total_cost'=>null,
            'remaining_credit'=>null, 'currency'=>'USD', 'last_updated'=>null, 'start_time'=>null];
        $lock = null;
        $stage = 'configuration';
        try {
            $now = $this->clock ? ($this->clock)() : time();
            // Env treats the literal "0" as empty; retain that valid monetary value.
            $initialSetting = 'OPENAI_PREPAID_INITIAL_CREDIT';
            $zeroConfigured = ($_ENV[$initialSetting] ?? getenv($initialSetting)) === '0';
            $initial = OpenAiCreditAmount::units(trim((string)Env::get($initialSetting, $zeroConfigured ? '0' : '20.00')));
            if ($initial < 0) { throw new RuntimeException('Negative initial credit'); }
            $unavailable['initial_credit'] = OpenAiCreditAmount::decimal($initial);
            $key = trim((string)Env::get('OPENAI_ADMIN_API_KEY', ''));
            $date = trim((string)Env::get('OPENAI_CREDIT_START_DATE', ''));
            if ($key === '' || $date === '') { return $unavailable + ['configuration_missing'=>true]; }
            if (preg_match('/^sk-admin-[A-Za-z0-9_-]+$/D', $key) !== 1) { throw new RuntimeException('Invalid admin key configuration'); }
            $start = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));
            if (!$start || $start->format('Y-m-d') !== $date || $start->getTimestamp() >= $now) {
                throw new RuntimeException('Invalid start date');
            }
            $unavailable['start_time'] = $start->getTimestamp();
            // Only a one-way fingerprint is persisted; never the key or headers.
            $identity = hash('sha256', json_encode([self::CACHE_VERSION, $key, $date, $unavailable['initial_credit']]));
            $directory = $this->cacheDirectory ?? dirname(__DIR__, 2).'/storage/cache/openai-credit';
            $path = $directory.'/balance.json';
            $stage = 'cache';
            if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
                throw new RuntimeException('Cache directory unavailable');
            }
            $lock = @fopen($directory.'/balance.lock', 'c');
            if ($lock === false) { throw new RuntimeException('Cache lock unavailable'); }
            if (!flock($lock, LOCK_EX | LOCK_NB)) { return $unavailable; }
            $cached = is_file($path) ? json_decode((string)@file_get_contents($path), true) : null;
            if (is_array($cached) && ($cached['identity'] ?? '') === $identity
                && is_int($cached['checked_at'] ?? null) && $cached['checked_at'] <= $now
                && $cached['checked_at'] > $now - self::CACHE_SECONDS && is_array($cached['balance'] ?? null)) {
                return $cached['balance'];
            }
            try {
                $stage = 'costs';
                $total = $this->totalCost($key, $start->getTimestamp());
                $balance = ['status'=>'ok', 'initial_credit'=>OpenAiCreditAmount::decimal($initial),
                    'total_cost'=>OpenAiCreditAmount::decimal($total),
                    'remaining_credit'=>OpenAiCreditAmount::decimal(OpenAiCreditAmount::add($initial, -$total)),
                    'currency'=>'USD', 'last_updated'=>$now, 'start_time'=>$start->getTimestamp()];
            } catch (Throwable $e) {
                self::logFailure($stage, $e);
                $balance = $unavailable;
            }
            $stage = 'cache_write';
            $temporary = tempnam($directory, 'balance-');
            if ($temporary === false) { throw new RuntimeException('Cache temporary file unavailable'); }
            try {
                $json = json_encode(['identity'=>$identity, 'checked_at'=>$now, 'balance'=>$balance], JSON_THROW_ON_ERROR);
                if (@file_put_contents($temporary, $json, LOCK_EX) !== strlen($json) || !@rename($temporary, $path)) {
                    throw new RuntimeException('Cache write failed');
                }
            } finally { if (is_file($temporary)) { @unlink($temporary); } }
            return $balance;
        } catch (Throwable $e) {
            self::logFailure($stage, $e);
            return $unavailable;
        } finally {
            if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
        }
    }

    private static function logFailure(string $stage, Throwable $error): void
    {
        // Exception messages, traces and upstream bodies may contain credentials.
        error_log('OpenAI Costs: stage='.$stage.'; type='.get_class($error).'; code='.(int)$error->getCode());
    }

    private function totalCost(#[\SensitiveParameter] string $key, int $start): int
    {
        // Match the verified Costs query: let OpenAI supply the current daily bucket.
        // Do not impose an additional intraday end_time on the daily cost report.
        $query = ['start_time'=>$start, 'bucket_width'=>'1d', 'limit'=>180];
        $seen = []; $total = 0;
        $deadline = microtime(true) + 15;
        do {
            $timeout = (int)floor(($deadline - microtime(true)) * 1000);
            if ($timeout <= 0) { throw new RuntimeException('Costs pagination timed out'); }
            ($this->requestLog ?? new AiRequestLogService())->run('openai_costs', '', function (AiRequestLogContext $attempt) use (&$query, $key, $timeout, &$seen, &$total, &$page): void {
                $raw = $this->transport ? ($this->transport)($query, $key, $timeout) : $this->request($query, $key, $timeout, $attempt);
                if (!is_string($raw) || strlen($raw) > self::MAX_RESPONSE_BYTES || !json_validate($raw)) {
                    throw new RuntimeException('Invalid costs JSON');
                }
                // Preserve JSON number lexemes (including scientific notation) before decoding.
                // Quoted strings are skipped, so digits inside cursors/strings are untouched.
                $exact = preg_replace_callback('~"(?:[^"\\\\]|\\\\.)*"(*SKIP)(*F)|-?(?:0|[1-9]\d*)(?:\.\d+)?(?:[eE][+-]?\d+)?~s',
                    static fn(array $match): string => '"'.$match[0].'"', $raw);
                $page = json_decode($exact ?? '', true, 64, JSON_THROW_ON_ERROR);
                if (!is_array($page) || !is_array($page['data'] ?? null) || !array_is_list($page['data']) || !is_bool($page['has_more'] ?? null)) {
                    throw new RuntimeException('Invalid costs page');
                }
                foreach ($page['data'] as $bucket) {
                    if (!is_array($bucket) || !is_array($bucket['results'] ?? null) || !array_is_list($bucket['results'])) {
                        throw new RuntimeException('Invalid costs bucket');
                    }
                    foreach ($bucket['results'] as $result) {
                        $amount = $result['amount'] ?? null;
                        if (!is_array($amount) || ($amount['currency'] ?? '') !== 'usd' || !is_string($amount['value'] ?? null)) {
                            throw new RuntimeException('Invalid costs amount or currency');
                        }
                        $total = OpenAiCreditAmount::add($total, OpenAiCreditAmount::units($amount['value']));
                    }
                }
                if ($page['has_more']) {
                    $cursor = $page['next_page'] ?? null;
                    if (!is_string($cursor) || $cursor === '' || strlen($cursor) > 4096 || isset($seen[$cursor])) {
                        throw new RuntimeException('Invalid costs pagination');
                    }
                    $seen[$cursor] = true;
                    $query['page'] = $cursor;
                }
            });
        } while ($page['has_more']);
        return $total;
    }

    private function request(array $query, #[\SensitiveParameter] string $key, int $timeout, AiRequestLogContext $attempt): string
    {
        if (!function_exists('curl_init')) { throw new RuntimeException('cURL unavailable'); }
        $curl = curl_init(self::ENDPOINT.'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986));
        $body = '';
        curl_setopt_array($curl, [
            CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$key, 'Accept: application/json'],
            CURLOPT_CONNECTTIMEOUT_MS=>min(3000, $timeout), CURLOPT_TIMEOUT_MS=>$timeout,
            CURLOPT_FOLLOWLOCATION=>false, CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
            CURLOPT_WRITEFUNCTION=>static function ($handle, string $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > self::MAX_RESPONSE_BYTES) { return 0; }
                $body .= $chunk; return strlen($chunk);
            },
        ]);
        try {
            $ok = curl_exec($curl);
            $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            $attempt->httpStatus = $status;
            $errno = curl_errno($curl);
        } finally { unset($curl); }
        if ($ok === false) { throw new RuntimeException('Costs transport failure', $errno); }
        if ($status !== 200) { throw new RuntimeException('Costs HTTP failure', $status); }
        return $body;
    }
}
