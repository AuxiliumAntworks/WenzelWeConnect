<?php
declare(strict_types=1);
// Render the actual pageStart method; replace only DB-backed shell/auth dependencies.
namespace App\Auth { final class Auth {} }
namespace App\Help { final class HelpService { public static function canView($user): bool { return getenv('HEADER_HELP') !== '0'; } } }
namespace App\Views { final class WorkspaceRenderer { public static function render(): void {} } }
namespace App\Admin { final class SettingsNavigation { public static function backButton(string $uri): string { return ''; } } }
namespace {
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
function csrf_token(): string { return 'synthetic-header-test'; }
$root = getenv('HEADER_ROOT') ?: dirname(__DIR__, 2);
$layoutRoot = getenv('HEADER_BASELINE') ?: $root;
require $layoutRoot.'/app/Admin/Layout.php';
require $root.'/app/Admin/PageHeaderContext.php';
require $root.'/app/Admin/Ui.php';
require $root.'/app/Helpers/admin.php';
$method = new \ReflectionMethod(\App\Admin\Layout::class, 'pageStart');
$source = file($layoutRoot.'/app/Admin/Layout.php');
$body = implode('', array_slice($source, $method->getStartLine()-1, $method->getEndLine()-$method->getStartLine()+1));
eval('namespace App\\Admin; use App\\Auth\\Auth; use App\\Help\\HelpService; use Throwable; final class CustomerHeaderPreview { public static function htmlStart($title): void {} public static function nav($user): void {} '.$body.' }');
$title = getenv('HEADER_LONG') === '1' ? str_repeat('Musterunternehmen International & Partner ', 6).'GmbH & Co KG' : 'Musterunternehmen nunmehr GmbH & Co KG';
$logo = getenv('HEADER_LOGO') !== '0' ? ['src'=>'/synthetic-logo.svg', 'alt'=>$title.' "Logo"'] : null;
$_SERVER['REQUEST_URI'] = '/system/customers/show?id=1';
if (getenv('HEADER_BEFORE') === '1' && $logo) $GLOBALS['wenzel_page_header_aside_html'] = '<div class="w-page-header-logo"><img src="'.e($logo['src']).'" alt="'.e($logo['alt']).'"></div>';
page_back_action('/system/customers', 'Zur Übersicht');
?><!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/admin/navigation-panel.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></head><body class="wc-design-system">
<?php
if (getenv('HEADER_BEFORE') === '1') \App\Admin\CustomerHeaderPreview::pageStart($title, 'Kundendetail mit Systemnummern, Ansprechpartnern und Adressen.', null, 'Unternehmen');
else \App\Admin\CustomerHeaderPreview::pageStart($title, 'Kundendetail mit Systemnummern, Ansprechpartnern und Adressen.', null, 'Unternehmen', headerLogo: $logo);
$tenant=1; $workspace='test-workspace'; $version='test';
require $root.'/app/Views/workspace/shell.php';
echo '</main><script src="/assets/admin/responsive-admin.js"></script></body></html>';
}
