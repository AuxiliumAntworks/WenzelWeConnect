<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static array $denied = [];
        public static function can(string $permission): bool { return !in_array($permission, self::$denied, true); }
        public static function isSysadmin(int $id): bool { return false; }
        public static function isSuperadmin(int $id): bool { return false; }
    }
}
namespace App\Admin {
    final class SettingsNavigationCatalog { public static function groups(): array { return []; } }
}
namespace App\Tenancy {
    final class NewsletterTenantScope { public static function menuTypes():array{return ['newsletter_classic','newsletter_compact','info_mail','presentation'];} }
}
namespace App\Services {
    final class SmsAccess { public static function menu(bool $settings=false):bool{return false;} }
}
namespace {
$root = dirname(__DIR__);
require $root.'/app/Admin/NavigationCatalog.php';
$assert = static function(bool $ok, string $message): void { if (!$ok) throw new \RuntimeException($message); };
foreach ([[], ['customers.view'], ['customers.edit'], ['newsletters.manage']] as $denied) {
    \App\Auth\Auth::$denied = $denied;
    $groups = \App\Admin\NavigationCatalog::groups(['id'=>1]);
    $items = array_merge(...array_values($groups['leads']['sections']));
    $matches = array_values(array_filter($items, static fn(array $item): bool => $item[0] === '/system/leads/introduction'));
    $assert(count($matches) === ($denied ? 0 : 1), 'Navigation permission mismatch');
    if ($matches) $assert($matches[0][1] === 'Vorstellung senden', 'Menu label');
}
$routes = file_get_contents($root.'/app/Http/routes.php');
foreach (['get','post'] as $method) {
    $assert((bool)preg_match('/\$router->'.$method.'\(\x27\/system\/leads\/introduction\x27,[^\n]+\[\x27customers.view\x27, \x27customers.edit\x27, \x27newsletters.manage\x27\]/', $routes), 'Explicit combined route permissions');
}
$controller = file_get_contents($root.'/app/Http/Controller/NewsletterController.php');
$assert(str_contains($controller, '$this->prepareCustomerPresentation(true);'), 'Reuse existing presentation workflow');
$assert(str_contains($controller, "\$this->redirect('/system/leads/introduction');"), 'Errors return to new page');
foreach (['', 'restricted=1'] as $query) {
    $html = shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/support/submenu_navigation_page.php').' '.escapeshellarg($query));
    $dom = new \DOMDocument(); @$dom->loadHTML($html);
    $xpath = new \DOMXPath($dom);
    foreach (['//div[contains(@class,"wc-nav-panel--leads")]', '//div[@id="w-offcanvas"]'] as $surface) {
        $assert($xpath->query($surface.'//a[@href="/system/leads/introduction"]')->length === ($query ? 0 : 2), 'Desktop/mobile menu integration');
    }
}
echo "lead introduction tests passed\n";
}
