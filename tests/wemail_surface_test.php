<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = (string)file_get_contents($root.'/app/Http/routes.php');
$controller = (string)file_get_contents($root.'/app/Http/Controller/LeadMailInboxController.php');
$layout = (string)file_get_contents($root.'/app/Admin/Layout.php');
$css = (string)file_get_contents($root.'/public/assets/admin/wemail.css');
$script = (string)file_get_contents($root.'/public/assets/admin/wemail.js');

foreach ([
    "->get('/mail', [LeadMailInboxController::class, 'wemail'], 'customers.edit')" => $routes,
    "->get('/admin/wemail', [LeadMailInboxController::class, 'wemail'], 'customers.edit')" => $routes,
    "['/mail', 'WeMail', 'mail']" => $layout,
    'function wemail(): string' => $controller,
    'renderWeMailSurface' => $controller,
    'data-wemail-folders-toggle' => $controller,
    'data-wemail-folders-close' => $controller,
    'wemail-workspace' => $controller,
    'wemail-reader' => $controller,
    'position:fixed;inset:0' => $css,
    'is-folders-collapsed' => $css,
    'is-folders-open' => $css,
    'translateX(-102%)' => $css,
    "wemail.folder-pane-collapsed" => $script,
    "localStorage.setItem" => $script,
] as $needle => $source) {
    if (!str_contains($source, $needle)) {
        fwrite(STDERR, "Missing WeMail surface invariant: {$needle}\n");
        exit(1);
    }
}

echo "wemail_surface_test: ok\n";
