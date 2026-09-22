<?php
declare(strict_types=1);
namespace App\Http;

/** Map expected workspace denials without retrying an unscoped lookup. */
final class CustomerLookupResponse
{
    public static function run(callable $action, ?array $empty = null): string
    {
        try { return $action(); }
        catch (\RuntimeException $error) {
            if ($error->getCode() !== 403) throw $error;
            http_response_code(403);
            header('Cache-Control: private, no-store');
            if ($empty !== null) {
                header('Content-Type: application/json; charset=utf-8');
                return json_encode(['ok'=>false,'error'=>$error->getMessage()] + $empty, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            }
            header('Content-Type: text/html; charset=utf-8');
            return htmlspecialchars($error->getMessage(), ENT_QUOTES, 'UTF-8');
        }
    }
}
