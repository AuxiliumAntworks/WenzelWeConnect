<?php
declare(strict_types=1);
// Microsoft login (Nutzerentscheidung 09.11.2026): a login started on a registered tenant entry or additional domain
// returns to that domain (its host-only session holds the OAuth state); the APP_URL host and every other host keep the
// APP_URL redirect_uri. SQLite only; never loads the project .env.
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'App\\')) { $file = $root.'/app/'.str_replace('\\', '/', substr($class, 4)).'.php'; if (is_file($file)) require $file; }
});
function msAssert(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }
use App\Services\MicrosoftLoginConfig as C;

$values = new ReflectionProperty(App\Core\Env::class, 'values');
$values->setValue(null, ['APP_URL' => 'https://weconnect.wenzel-logistics.com']);
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$conn = new ReflectionProperty(App\Core\Database::class, 'pdo');
$conn->setValue(null, $pdo);
$s = static fn(string $host, bool $https = true): array => ['HTTP_HOST' => $host, 'HTTPS' => $https ? 'on' : ''];
$app = 'https://weconnect.wenzel-logistics.com/admin/login/microsoft/callback';

// Without tenant tables: unchanged.
msAssert(C::redirectUri($s('weconnect.wecombi-intermodal.com')) === $app, 'No tables must keep APP_URL');
$pdo->exec('CREATE TABLE app_tenants (id INTEGER PRIMARY KEY, code TEXT, entry_domain TEXT)');
$pdo->exec("INSERT INTO app_tenants(code,entry_domain) VALUES ('wenzel','weconnect.wenzel-logistics.com'),('wecombi','weconnect.wecombi-intermodal.com'),('leer',NULL)");
App\Core\DatabaseSchema::forget($pdo);
msAssert(C::redirectUri($s('weconnect.wenzel-logistics.com')) === $app, 'APP_URL host unchanged');
msAssert(C::redirectUri($s('weconnect.wecombi-intermodal.com')) === 'https://weconnect.wecombi-intermodal.com/admin/login/microsoft/callback', 'Entry domain');
msAssert(C::redirectUri($s('WeConnect.WeCombi-Intermodal.com.:443')) === 'https://weconnect.wecombi-intermodal.com/admin/login/microsoft/callback', 'Normalised host and port');
msAssert(C::redirectUri($s('weconnect.wecombi-intermodal.com', false)) === 'https://weconnect.wecombi-intermodal.com/admin/login/microsoft/callback', 'Scheme follows APP_URL');
msAssert(C::redirectUri($s('evil.example.com')) === $app, 'Foreign host must keep APP_URL');
msAssert(C::redirectUri($s('weconnect.wecombi-intermodal.com/evil')) === $app, 'Invalid host must keep APP_URL');
msAssert(C::redirectUri([]) === $app, 'Missing host must keep APP_URL');
$pdo->exec('CREATE TABLE tenant_domains (id INTEGER PRIMARY KEY, domain TEXT)');
$pdo->exec("INSERT INTO tenant_domains(domain) VALUES ('weconnect.global-mind.at')");
App\Core\DatabaseSchema::forget($pdo);
msAssert(C::redirectUri($s('weconnect.global-mind.at')) === 'https://weconnect.global-mind.at/admin/login/microsoft/callback', 'Additional domain');
msAssert(C::redirectUri($s('weconnect.wecombi-intermodal.com')) === 'https://weconnect.wecombi-intermodal.com/admin/login/microsoft/callback', 'Entry domain with both tables');
// Without database: unchanged.
$conn->setValue(null, null);
$values->setValue(null, ['APP_URL' => 'https://weconnect.wenzel-logistics.com', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '1']);
msAssert(C::redirectUri($s('weconnect.wecombi-intermodal.com')) === $app, 'No database must keep APP_URL');
echo "microsoft_login_redirect_uri_test OK\n";
