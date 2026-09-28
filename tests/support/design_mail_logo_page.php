<?php
declare(strict_types=1);
// Isolated HTTP fixture; never load production database credentials.
$fixtureDir = getenv('MAIL_LOGO_TEST_DIR');
if (!$fixtureDir || !is_dir($fixtureDir) || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)) { http_response_code(404); exit; }
require dirname(__DIR__, 2).'/app/bootstrap.php';
final class MailLogoFixturePdo extends \Pdo\Sqlite {
    public function prepare(string $query, array $options = []): PDOStatement|false {
        $query = str_replace('ON DUPLICATE KEY UPDATE', 'ON CONFLICT(asset_key) DO UPDATE SET', $query);
        $query = preg_replace('/VALUES\((\w+)\)/', 'excluded.$1', $query);
        return parent::prepare($query, $options);
    }
}
$pdo = new MailLogoFixturePdo('sqlite:'.$fixtureDir.'/assets.sqlite');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->createFunction('NOW', static fn()=>date('Y-m-d H:i:s'));
$pdo->exec('CREATE TABLE IF NOT EXISTS branding_assets (asset_key TEXT PRIMARY KEY,asset_type TEXT,name TEXT,file_path TEXT,mime_type TEXT,is_svg INTEGER,is_active INTEGER,created_at TEXT,updated_at TEXT)');
$pdo->exec("INSERT OR IGNORE INTO branding_assets VALUES ('main_logo','logo','Standard','storage/branding/logos/wenzel-logo.svg','image/svg+xml',1,1,'','')");
(new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/asset/mail-logo') { (new App\Http\Controller\BrandAssetController())->mailLogo(); }
if ($path === '/system/asset') { (new App\Http\Controller\BrandAssetController())->adminAsset(); }
if (str_starts_with($path, '/assets/') || str_starts_with($path, '/vendor/')) { return false; }
$controller = new App\Http\Controller\DesignSettingsController();
if ($path === '/upload') {
    $errors = [];
    (new ReflectionMethod($controller, 'saveBrandingUploads'))->invokeArgs($controller, [$pdo, &$errors]);
    header('Content-Type: application/json');
    echo json_encode(['errors'=>$errors, 'assets'=>$pdo->query('SELECT * FROM branding_assets')->fetchAll()]);exit;
}
$assets = (new ReflectionMethod($controller, 'loadAssets'))->invoke($controller, $pdo);
$assetPath = static fn(string $key, string $fallback=''): string => (string)($assets[$key]['file_path'] ?? $fallback);
$designValue = static fn(string $key, string $fallback=''): string => $fallback;
echo '<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/design-settings.css"><body class="wc-design-system"><main class="wc-design-settings" style="max-width:1200px;margin:auto;padding:20px"><form enctype="multipart/form-data" method="post" action="/upload">';
require dirname(__DIR__, 2).'/app/Views/settings/design-branding.php';
echo '</form></main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/assets/admin/design-settings.js"></script></body></html>';
