<?php
namespace App\Services;

final class AdminFilterMemoryService
{
    public static function routes(): array
{
    return \App\Services\AdminFilterRouteService::routes();
}

    public static function sanitize(mixed $value): string|array|null
{
    if (is_array($value)) {
        $result = [];
        foreach (array_slice($value, 0, 50, true) as $key => $item) {
            if (is_array($item)) { continue; }
            $clean = trim((string)$item);
            if ($clean === '') { continue; }
            $result[(string)$key] = function_exists('mb_substr') ? mb_substr($clean, 0, 500) : substr($clean, 0, 500);
        }
        return $result ?: null;
    }
    if (is_object($value) || is_resource($value)) { return null; }
    $clean = trim((string)$value);
    if ($clean === '') { return null; }
    return function_exists('mb_substr') ? mb_substr($clean, 0, 1000) : substr($clean, 0, 1000);
}

    public static function storageKey(string $path, array $query): string
{
    if ($path !== '/system/offers') { return $path; }

    $scope = trim(is_scalar($query['scope'] ?? null) ? (string)$query['scope'] : '');
    if (!in_array($scope, ['mine', 'approvals'], true)) { $scope = 'all'; }
    return $path.'|scope='.$scope;
}

    public static function returnUrl(array $session, mixed $candidate, array $allowedPaths, string $fallback): string
{
    $normalizePath = static function (string $path): string {
        $path = rtrim($path, '/');
        return $path === '' ? '/' : $path;
    };
    $allowedPaths = array_values(array_unique(array_map($normalizePath, $allowedPaths)));
    $fallback = $normalizePath($fallback);
    if (!in_array($fallback, $allowedPaths, true)) {
        $fallback = $allowedPaths[0] ?? '/system';
    }

    $routes = self::routes();
    $raw = trim(is_scalar($candidate) ? (string)$candidate : '');
    $parts = $raw !== '' ? parse_url($raw) : false;
    $path = is_array($parts) ? $normalizePath((string)($parts['path'] ?? '')) : '';
    $isInternal = is_array($parts)
        && !isset($parts['scheme'])
        && !isset($parts['host'])
        && !isset($parts['user'])
        && !isset($parts['pass'])
        && in_array($path, $allowedPaths, true)
        && isset($routes[$path]);

    $query = [];
    if ($isInternal) {
        parse_str((string)($parts['query'] ?? ''), $query);
    } else {
        $path = $fallback;
        $memory = is_array($session['admin_filter_memory'] ?? null) ? $session['admin_filter_memory'] : [];
        $stored = $memory[$path] ?? [];
        if ($path === '/system/offers') {
            $offerStates = array_filter(
                $memory,
                static fn(mixed $state, mixed $key): bool => is_string($key)
                    && str_starts_with($key, '/system/offers|scope=')
                    && is_array($state),
                ARRAY_FILTER_USE_BOTH
            );
            if ($offerStates) {
                uasort($offerStates, static fn(array $a, array $b): int => ((int)($b['saved_at'] ?? 0)) <=> ((int)($a['saved_at'] ?? 0)));
                $stored = reset($offerStates) ?: $stored;
            }
        }
        $query = is_array($stored['query'] ?? null) ? $stored['query'] : [];
    }

    $allowed = array_flip($routes[$path] ?? []);
    $cleanQuery = [];
    foreach ($query as $key => $value) {
        if (!isset($allowed[(string)$key])) { continue; }
        $clean = self::sanitize($value);
        if ($clean !== null) { $cleanQuery[(string)$key] = $clean; }
    }
    return $path.($cleanQuery ? '?'.http_build_query($cleanQuery) : '');
}

    public static function withQuery(string $url, array $query): string
{
    $clean = [];
    foreach ($query as $key => $value) {
        $sanitized = self::sanitize($value);
        if ($sanitized !== null) { $clean[(string)$key] = $sanitized; }
    }
    if (!$clean) { return $url; }
    return $url.(str_contains($url, '?') ? '&' : '?').http_build_query($clean);
}

    public static function resolve(array $query, array &$session, string $method, string $path): array
{
    if (($method) !== 'GET') { return []; }
    $normalized = rtrim($path, '/');
    if ($normalized === '') { $normalized = '/'; }
    $routes = self::routes();
    if (!isset($routes[$normalized])) { return []; }

    $allowed = array_flip($routes[$normalized]);
    $storeKey = 'admin_filter_memory';
    if (!isset($session[$storeKey]) || !is_array($session[$storeKey])) {
        $session[$storeKey] = [];
    }
    $memoryKey = self::storageKey($normalized, $query);

    if (isset($query['_filter_reset'])) {
        unset($session[$storeKey][$memoryKey]);
        $remaining = [];
        foreach ($query as $key => $value) {
            if ($key === '_filter_reset' || !isset($allowed[(string)$key])) { continue; }
            $clean = self::sanitize($value);
            if ($clean !== null) { $remaining[(string)$key] = $clean; }
        }
        if ($normalized === '/system/offers' && !isset($remaining['scope'])) {
            $remaining['scope'] = 'all';
        }
        $target = $normalized . ($remaining ? ('?' . http_build_query($remaining)) : '');
        return ['status'=>303, 'location'=>$target];
    }

    $filterState = [];
    $hasAllowedParameter = false;
    $hasFilterParameter = false;
    foreach ($query as $key => $value) {
        if (!isset($allowed[(string)$key])) { continue; }
        $hasAllowedParameter = true;
        if ($normalized !== '/system/offers' || (string)$key !== 'scope') {
            $hasFilterParameter = true;
        }
        $clean = self::sanitize($value);
        if ($clean !== null) { $filterState[(string)$key] = $clean; }
    }

    // Ein Menülink wie /system/offers?scope=mine wählt nur die Ansicht aus.
    // Er darf den zuvor darin gespeicherten Suchbegriff nicht löschen.
    if ($normalized === '/system/offers' && $hasAllowedParameter && !$hasFilterParameter) {
        $saved = $session[$storeKey][$memoryKey]['query'] ?? null;

        // Bereits bestehende Sessions aus der Zeit vor den getrennten
        // Angebotsansichten einmalig weiterverwenden.
        if (!is_array($saved)) {
            $legacy = $session[$storeKey][$normalized] ?? null;
            $legacyQuery = is_array($legacy['query'] ?? null) ? $legacy['query'] : null;
            $requestedScope = str_replace('/system/offers|scope=', '', $memoryKey);
            $legacyScope = trim(is_scalar($legacyQuery['scope'] ?? null) ? (string)$legacyQuery['scope'] : '');
            if ($legacyQuery && (($requestedScope === 'all' && !in_array($legacyScope, ['mine', 'approvals'], true)) || $legacyScope === $requestedScope)) {
                $saved = $legacyQuery;
                $session[$storeKey][$memoryKey] = [
                    'query' => $legacyQuery,
                    'saved_at' => (int)($legacy['saved_at'] ?? time()),
                ];
            }
        }

        if (is_array($saved) && $saved) {
            $merged = $saved;
            if (isset($filterState['scope'])) { $merged['scope'] = $filterState['scope']; }
            $targetQuery = http_build_query($merged);
            $currentQuery = http_build_query($filterState);
            if ($targetQuery !== '' && $targetQuery !== $currentQuery) {
                return ['status'=>303, 'location'=>$normalized.'?'.$targetQuery];
            }
        }
        return [];
    }

    if ($hasAllowedParameter) {
        $session[$storeKey][$memoryKey] = [
            'query' => $filterState,
            'saved_at' => time(),
        ];
        // Begrenzung gegen unkontrolliertes Session-Wachstum.
        if (count($session[$storeKey]) > 60) {
            uasort($session[$storeKey], static fn(array $a, array $b): int => ((int)($a['saved_at'] ?? 0)) <=> ((int)($b['saved_at'] ?? 0)));
            while (count($session[$storeKey]) > 50) { array_shift($session[$storeKey]); }
        }
        if (isset($query['_filter_state_only'])) {
            return ['status'=>204];
        }
        return [];
    }

    $saved = $session[$storeKey][$memoryKey]['query'] ?? null;
    if (!is_array($saved) || !$saved) { return []; }

    // Nicht-filterbezogene Hinweise (z. B. saved=1) bleiben erhalten.
    $merged = $saved;
    foreach ($query as $key => $value) {
        if ($key === '_filter_reset' || isset($allowed[(string)$key])) { continue; }
        $clean = self::sanitize($value);
        if ($clean !== null) { $merged[(string)$key] = $clean; }
    }
    $query = http_build_query($merged);
    if ($query === '') { return []; }
    return ['status'=>303, 'location'=>$normalized . '?' . $query];
    return [];
}

}
