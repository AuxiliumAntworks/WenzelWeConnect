<?php
declare(strict_types=1);

namespace App\Services;

final class GraphReadRetryService
{
    public const BUDGET_SECONDS = 8;

    /** Retry only confirmed throttling/service-unavailable responses to read requests. */
    public static function recover(array $response, callable $request, float $deadline, ?callable $sleep = null, ?callable $now = null): array
    {
        $sleep ??= static fn(float $seconds) => usleep((int)ceil($seconds * 1000000));
        $now ??= static fn(): float => microtime(true);
        for ($attempt=0; $attempt<2 && in_array((int)$response['status'],[429,503],true); $attempt++) {
            $delay = self::delay($response,$now(),$attempt);
            // Leave at least one second for the next request; never shorten Retry-After.
            if ($now()+$delay+1 > $deadline) break;
            $sleep($delay);
            $remaining = (int)floor($deadline-$now());
            if ($remaining<1) break;
            $response = $request(min(30,$remaining));
        }
        return $response;
    }

    public static function delay(array $response, float $now, int $attempt): float
    {
        $headers = array_change_key_case($response['headers'] ?? [],CASE_LOWER);
        $raw = trim((string)($headers['retry-after'] ?? ''));
        if (preg_match('/^\d+$/D',$raw)) return (float)$raw;
        if ($raw!=='' && ($date=strtotime($raw))!==false) return max(0.0,$date-$now);
        return (float)(1 << $attempt);
    }
}
