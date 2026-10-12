<?php
namespace App\Services;

final class PaginationService
{
    public static function state(array $query, int $total, int $defaultPerPage = 25): array {
    $allowed = [25, 50, 100];
    $defaultPerPage = UserViewPreferenceService::defaultLength($defaultPerPage);
    $perPage = (int)($query['per_page'] ?? $defaultPerPage);
    if (!in_array($perPage, $allowed, true)) { $perPage = $defaultPerPage; }
    $page = max(1, (int)($query['page'] ?? 1));
    $pages = max(1, (int)ceil(max(0, $total) / max(1, $perPage)));
    if ($page > $pages) { $page = $pages; }
    $offset = ($page - 1) * $perPage;
    return ['total'=>$total,'per_page'=>$perPage,'page'=>$page,'pages'=>$pages,'offset'=>$offset,'allowed'=>$allowed];
}

    public static function url(string $requestUri, array $query, array $overrides = []): string {
    $base = parse_url($requestUri, PHP_URL_PATH) ?: '/system';
    foreach ($overrides as $key => $value) {
        if ($value === null || $value === '') { unset($query[$key]); }
        else { $query[$key] = (string)$value; }
    }
    $qs = http_build_query($query);
    return $base . ($qs !== '' ? ('?' . $qs) : '');
}

}
