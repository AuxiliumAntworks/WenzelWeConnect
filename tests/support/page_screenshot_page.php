<?php
declare(strict_types=1);
namespace App\Core {
    final class Database {
        public static \PDO $connection;
        public static function pdo(): \PDO { return self::$connection; }
    }
}
namespace App\Tenancy {
    final class TenantDesignParameterContext {
        public static function active(): bool { return false; }
        public static function layout(array $values): array { return $values; }
    }
}
namespace App\Services { final class LoginBranding { public static function settings(array $values): array { return $values; } } }
namespace App\Help { final class HelpService { public static function canView(?array $user = null): bool { return false; } } }
namespace {
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) require __DIR__.'/../../app/'.str_replace('\\', '/', substr($class, 4)).'.php';
});
require __DIR__.'/../../app/Helpers/admin.php';
function e(?string $s): string { return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }
function csrf_token(): string { return 'synthetic'; }
$pdo = new \PDO('sqlite::memory:', null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
\App\Core\Database::$connection = $pdo;
$pdo->exec("CREATE TABLE users(id INT, status TEXT, username TEXT); CREATE TABLE roles(id INT,code TEXT,name TEXT); CREATE TABLE user_roles(user_id INT,role_id INT);
INSERT INTO users VALUES(1,'active','Screenshot Test'); INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'superadmin','Superadmin'); INSERT INTO user_roles VALUES(1,1)");
$_SESSION = ['user_id' => 1];
$mode = $argv[1] ?? 'sysadmin';
if ($mode === 'normal' || $mode === 'revoked') $pdo->exec('DELETE FROM user_roles');
if ($mode === 'superadmin') $pdo->exec('UPDATE user_roles SET role_id=2');
if ($mode === 'locked') $pdo->exec("UPDATE users SET status='locked'");
if ($mode === 'view-role') $_SESSION['superadmin_view_role_id'] = 2;
if ($mode === 'anonymous') $_SESSION = [];
if ($mode === 'baseline') require __DIR__.'/../../Layout.before.php';
echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Screenshot-Test</title>';
foreach (['/vendor/uikit/uikit.min.css', '/assets/admin/admin-pro.css', '/assets/design-system/wc-design-system.css'] as $css) echo '<link rel="stylesheet" href="'.$css.'">';
echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-large-top uk-margin-large-bottom">';
page_back_action('/system', 'Zurück', ['title'=>'Zur Übersicht']);
echo '<header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="wc-page-header__kicker">Prüfung</div><h1 class="wc-page-header__title">Screenshot-Test</h1></div><div class="wc-page-header__actions">'.$GLOBALS['wenzel_page_header_aside_html'].'</div></header>';
echo '<label for="draft">Ungespeicherte Eingabe</label><input id="draft" class="uk-input" value="Entwurf erhalten"><label for="password">Passwort</label><input id="password" type="password" value="secret-never-visible" class="uk-input">';
for ($i=1; $i<=35; $i++) echo '<section class="wc-section uk-margin-top"><div class="wc-section__body"><h2>Abschnitt '.$i.'</h2><p>Lange synthetische Firmenbezeichnung · vollständige Seite mit unveränderten Inhalten.</p></div></section>';
echo '<p id="last-content">ENDE DER VOLLSTÄNDIGEN SEITE</p>';
\App\Admin\Layout::pageEnd();
}
