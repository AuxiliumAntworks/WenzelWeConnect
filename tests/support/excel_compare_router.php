<?php
declare(strict_types=1);
// Synthetic local-only harness: no production bootstrap, credentials or database.
if (PHP_SAPI !== 'cli-server' || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)) { http_response_code(403); exit; }
$root = dirname(__DIR__, 2);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($path, '/assets/') || str_starts_with($path, '/vendor/')) { return false; }
spl_autoload_register(static function (string $class) use ($root): void { if (str_starts_with($class, 'App\\')) { $file = $root.'/app/'.str_replace('\\','/',substr($class,4)).'.php'; if (is_file($file)) require_once $file; } });
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="synthetic-token">'; }
function verify_csrf(): void { if (($_POST['_csrf'] ?? '') !== 'synthetic-token') { http_response_code(403); exit('CSRF'); } }
function require_login(): void { if (($_SERVER['HTTP_X_TEST_ACCESS'] ?? 'active') !== 'active') { http_response_code(403); exit('Login required'); } }
function page_back_action(string $href, string $label = 'Zurück', array $attributes = []): void { $GLOBALS['back']=[$href,$label]; }
function page_start(string $title, string $subtitle = ''): void {
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).'</title>';
    foreach (['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $asset) { echo '<link rel="stylesheet" href="/'.$asset.'">'; }
    echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
    $compact=false;$kicker='Tools';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';
    $headerAsideHtml=\App\Admin\Ui::button($GLOBALS['back'][1],$GLOBALS['back'][0],'secondary','arrow-left',['class'=>'wc-page-header__back']);
    $layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");eval(substr($layout,$start,$end-$start));
}
function page_end(): void { echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>'; }
if ($path !== '/system/tools/excel-compare') { http_response_code(404); exit; }
$c = new \App\Http\Controller\ExcelComparisonController();
echo $_SERVER['REQUEST_METHOD'] === 'POST' ? $c->compare() : $c->index();
