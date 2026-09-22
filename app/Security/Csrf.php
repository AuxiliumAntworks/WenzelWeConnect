<?php
declare(strict_types=1);
namespace App\Security;

final class Csrf
{
    public static function token(array &$session): string
    {
        if (!is_string($session['_csrf'] ?? null) || $session['_csrf'] === '') { $session['_csrf'] = bin2hex(random_bytes(32)); }
        return $session['_csrf'];
    }

    public static function valid(array $session, array $post, array $server, string $body = ''): bool
    {
        if (in_array(strtoupper((string)($server['REQUEST_METHOD'] ?? 'GET')), ['GET','HEAD','OPTIONS'], true)) { return true; }
        $path = self::normalizedPath((string)($server['REQUEST_URI'] ?? '/'));
        if (in_array($path, ['/anfrage/uid-check','/request/uid-check'], true)) { return true; }
        $expected = $session['_csrf'] ?? '';
        // Expired protected admin requests may reach their login guard. Never
        // exempt login, 2FA or device authentication from token validation.
        $authPattern = '~^/(?:admin|system)/(?:login|2fa|device[^/]*|browser-test-access)(?:/|$)~i';
        $authPath = preg_match($authPattern, $path)
            || preg_match($authPattern, self::normalizedPath((string)($server['SCRIPT_NAME'] ?? '/')));
        if (preg_match('~^/system(?:/|$)~i', $path) && !$authPath && empty($session['user_id']) && empty($session['pre_2fa_user_id']) && empty($session['pre_device_user_id']) && $expected === '') { return true; }
        $token = $post['_csrf'] ?? $server['HTTP_X_CSRF_TOKEN'] ?? '';
        if ($token === '' && str_starts_with(strtolower((string)($server['CONTENT_TYPE'] ?? '')), 'application/json')) {
            $json = json_decode($body, true);
            $token = is_array($json) ? ($json['csrf'] ?? '') : '';
        }
        return is_string($expected) && $expected !== '' && is_string($token) && $token !== '' && hash_equals($expected, $token);
    }

    private static function normalizedPath(string $uri): string
    {
        $parts = [];
        foreach (explode('/', str_replace('\\', '/', rawurldecode((string)(parse_url($uri, PHP_URL_PATH) ?: '/')))) as $part) {
            if ($part === '' || $part === '.') { continue; }
            if ($part === '..') { array_pop($parts); } else { $parts[] = $part; }
        }
        return '/'.implode('/', $parts);
    }

    public static function verifyRequest(): void
    {
        $body = str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json') ? (string)file_get_contents('php://input') : '';
        if (!self::valid($_SESSION ?? [], $_POST, $_SERVER, $body)) {
            http_response_code(419);
            exit('Die Formularsitzung ist nicht mehr gültig. Bitte die Seite neu laden und erneut speichern.');
        }
    }
}
