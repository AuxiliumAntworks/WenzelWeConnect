<?php
// Compatibility entry point for hosts that resolve /admin/ to this physical file.
// All admin routing must go through the main front controller to avoid duplicate
// dashboard implementations drifting apart.
$requestUri = (string)($_SERVER['REQUEST_URI'] ?? '/admin');
$path = (string)(parse_url($requestUri, PHP_URL_PATH) ?? '/admin');
$query = (string)(parse_url($requestUri, PHP_URL_QUERY) ?? '');

if ($path === '' || $path === '/admin/index.php' || $path === '/public/admin/index.php') {
    $path = '/admin';
}
if (!str_starts_with($path, '/admin')) {
    $path = '/admin' . ($path === '/' ? '' : '/' . ltrim($path, '/'));
}

$_SERVER['REQUEST_URI'] = $path . ($query !== '' ? '?' . $query : '');

require dirname(__DIR__) . '/index.php';
