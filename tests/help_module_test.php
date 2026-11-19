<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static array $permissions = [];
        public static bool $sysadmin = false;
        public static function user(): array { return ['id'=>7]; }
        public static function isSysadmin(int $id): bool { return self::$sysadmin; }
        public static function can(string $permission): bool { return in_array($permission, self::$permissions, true); }
    }
}
namespace {
    require dirname(__DIR__).'/app/Help/HelpService.php';
    require dirname(__DIR__).'/app/Help/HelpPageService.php';
    require dirname(__DIR__).'/app/Help/HelpAssetService.php';
    require dirname(__DIR__).'/app/Help/BudgetHelpService.php';
    require dirname(__DIR__).'/app/Views/ViewRenderer.php';
    function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
    function page_start(...$args): void {}
    function page_end(): void {}
    function check(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } }
    $mode = new ReflectionProperty(\App\Help\HelpService::class, 'visibilityMode');
    $mode->setValue(null, 'all');
    $articles = new ReflectionProperty(\App\Help\HelpService::class, 'articles');
    $articles->setValue(null, [
        'public'=>['slug'=>'public','title'=>'Änderung & Hilfe','summary'=>'Übersicht','html'=>'<p>Österreich</p>','category'=>'Angebote','related'=>['restricted','missing','second']],
        'second'=>['slug'=>'second','title'=>'Zweites Thema','html'=>'<p>Weiter</p>','category'=>'Angebote'],
        'restricted'=>['slug'=>'restricted','title'=>'Vertraulich','category'=>'Angebote','permissions'=>['system.manage']],
        'admin'=>['slug'=>'admin','title'=>'Sysadmin','sysadmin_only'=>true,'category'=>'System'],
    ]);
    $data = \App\Help\HelpPageService::article('public');
    check(count($data['categoryArticles']) === 2 && count($data['relatedArticles']) === 1, 'Hidden and missing articles excluded');
    check(\App\Help\HelpPageService::article('restricted') === null, 'Permission enforced');
    check(\App\Help\HelpPageService::article('admin') === null, 'Sysadmin enforced');
    $html = (new \App\Views\ViewRenderer())->render('help/article', $data);
    check(str_contains($html, 'Österreich') && str_contains($html, 'Änderung &amp; Hilfe') && !str_contains($html, 'Vertraulich'), 'Unicode and escaped navigation preserved');
    $index = \App\Help\HelpPageService::index('änderung');
    check(count($index['articles']) === 1, 'Unicode search');
    // Nutzerauftrag 18.11.2026: ohne Budgetzugriff (hier ohne Sitzung) kein Budget-Hilfedokument im Hilfe-Center.
    check(!isset(\App\Help\HelpPageService::index('')['categories']['Controlling']) && \App\Help\HelpPageService::article('controlling/budget') === null, 'Budget help hidden without budget access');
    $mode->setValue(null, 'off');
    check(\App\Help\HelpPageService::article('public') === null, 'Disabled help hidden');
    $dir = sys_get_temp_dir().'/help-assets-'.bin2hex(random_bytes(5)); mkdir($dir);
    try {
        file_put_contents($dir.'/screen.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='));
        file_put_contents($dir.'/fake.png', '<?php echo "unsafe";');
        check(\App\Help\HelpAssetService::resolve($dir, 'screen.png')['type'] === 'image/png', 'Actual image served');
        foreach (['../screen.png','missing.png','fake.png','screen.php'] as $file) { check(\App\Help\HelpAssetService::resolve($dir, $file) === null, 'Invalid asset rejected: '.$file); }
    } finally { foreach (glob($dir.'/*') as $file) { unlink($file); } rmdir($dir); }
    echo "Help module tests passed.\n";
}
