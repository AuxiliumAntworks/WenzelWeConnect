<?php
declare(strict_types=1);
// Local development front router, copied outside the deployable application.
$root = __DIR__;
if (PHP_SAPI !== 'cli-server' || trim((string)@file_get_contents($root.'/instance-marker')) !== 'weconnect-local-web-synthetic-only-v1') { http_response_code(403); exit; }
$hosts = ['127.0.0.1:8088', 'localhost:8088'];
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true) || !in_array($_SERVER['HTTP_HOST'] ?? '',$hosts,true)) { http_response_code(403); exit('Nur lokale Testzugriffe.'); }
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (($origin !== '' && !in_array($origin,['http://127.0.0.1:8088','http://localhost:8088'],true)) || (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site' && !(($_SERVER['HTTP_SEC_FETCH_MODE'] ?? '') === 'navigate' && in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET','HEAD'], true)))) { error_log('Local request rejected: '.json_encode(['origin'=>$origin,'site'=>$_SERVER['HTTP_SEC_FETCH_SITE'] ?? '', 'mode'=>$_SERVER['HTTP_SEC_FETCH_MODE'] ?? '', 'method'=>$_SERVER['REQUEST_METHOD'] ?? ''])); http_response_code(403); exit('Externer Ursprung gesperrt.'); }
header_register_callback(static function(): void {
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; frame-src 'none'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'; object-src 'none'");
    $publicOffer = preg_match('~^/angebot(?:/|$)~', (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
    header('Referrer-Policy: '.($publicOffer ? 'no-referrer' : 'same-origin'));
    header('X-WeConnect-Environment: local-synthetic');
    header('Cache-Control: no-store');
    foreach (headers_list() as $header) {
        if (stripos($header,'Location:')===0) {
            $target = trim(substr($header,9));
            if (!str_starts_with($target,'/') || str_starts_with($target,'//') || str_contains($target,'\\')) {
                header_remove('Location'); http_response_code(409);
            }
        }
    }
});
$path = rawurldecode((string)(parse_url($_SERVER['REQUEST_URI'] ?? '/',PHP_URL_PATH) ?: '/'));
if (str_contains($path,"\0") || str_contains($path,'\\') || preg_match('~(?:^|/)\.~',$path)) { http_response_code(404); exit; }
if (preg_match('~^/(cron|webhooks?|admin/login/microsoft|admin/oauth)(?:/|$)~',$path)) { http_response_code(503); exit('Externe Anbindungen und Jobs sind in der lokalen Testumgebung gesperrt.'); }
if (preg_match('~^/(assets|vendor|storage/fonts)/~',$path)) {
    $base = str_starts_with($path,'/storage/') ? $root.'/site' : $root.'/site/public';
    $file = realpath($base.$path);
    $ext = strtolower(pathinfo($path,PATHINFO_EXTENSION));
    $types = ['css'=>'text/css','js'=>'application/javascript','svg'=>'image/svg+xml','png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','webp'=>'image/webp','gif'=>'image/gif','ico'=>'image/x-icon','woff'=>'font/woff','woff2'=>'font/woff2','ttf'=>'font/ttf'];
    if ($file === false || !str_starts_with($file,$base.'/') || !is_file($file) || !isset($types[$ext])) { http_response_code(404); exit; }
    header('Content-Type: '.$types[$ext]); readfile($file); exit;
}
ob_start(static function(string $html): string {
    if (!str_contains(strtolower($html),'<body')) { return $html; }
    $banner = '<div style="background:#fff1a8;color:#281c00;padding:8px 16px;font:600 14px system-ui;position:relative;z-index:99999">LOKALER TEST · Nur synthetische Daten · Versand und externe Verbindungen gesperrt</div>';
    return preg_replace('/(<body\b[^>]*>)/i','$1'.$banner,$html,1) ?? $html;
});
if (in_array(rtrim($path,'/'),['/admin/login','/admin/2fa'],true)) {
    require $root.'/site/public'.rtrim($path,'/').'/index.php';
} else {
    require $root.'/site/public/index.php';
}
