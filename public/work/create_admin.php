<?php
declare(strict_types=1);

// Einmaliges Web-Setup fuer den ersten Admin-User.
// Nach erfolgreicher Ausfuehrung den Ordner /public/work am Server loeschen.

require __DIR__ . '/../../app/bootstrap.php';
\App\Core\Env::load(__DIR__ . '/../../.env');

function html(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$username = 'admin';
$email = 'admin@example.com';
$name = 'Admin';
$password = 'SicheresPasswort';

$confirmed = isset($_GET['confirm']) && $_GET['confirm'] === '1';

header('Content-Type: text/html; charset=utf-8');

echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
echo '<title>Admin anlegen</title>';
echo '<style>body{font-family:Arial,sans-serif;background:#f5f5f5;color:#111;margin:0;padding:40px}.box{max-width:880px;background:#fff;margin:auto;padding:28px;border-radius:14px;box-shadow:0 10px 30px rgba(0,0,0,.08)}code{background:#f1f1f1;padding:2px 6px;border-radius:5px}.warn{background:#fff4d8;border-left:5px solid #d89b00;padding:14px;margin:18px 0}.ok{background:#eaf8e8;border-left:5px solid #82BC21;padding:14px;margin:18px 0}.err{background:#fdeaea;border-left:5px solid #b00020;padding:14px;margin:18px 0}.btn{display:inline-block;background:#82BC21;color:#000;text-decoration:none;padding:12px 18px;border-radius:8px;font-weight:bold}</style>';
echo '</head><body><div class="box">';
echo '<h1>Admin-Benutzer anlegen</h1>';
echo '<p>Dieses Script entspricht dem CLI-Aufruf:</p>';
echo '<p><code>php database/seeds/002_create_admin_example.php admin admin@example.com "Admin" "SicheresPasswort"</code></p>';
echo '<div class="warn"><strong>Wichtig:</strong> Dieses Script nur einmal ausführen und danach den Ordner <code>/public/work</code> am Server löschen.</div>';

if (!$confirmed) {
    echo '<p><a class="btn" href="?confirm=1">Admin jetzt anlegen</a></p>';
    echo '</div></body></html>';
    exit;
}

try {
    $pdo = \App\Core\Database::pdo();

    $stmt = $pdo->prepare('SELECT id, username, email, two_factor_secret_encrypted FROM users WHERE username = :username OR email = :email LIMIT 1');
    $stmt->execute([':username' => $username, ':email' => $email]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        echo '<div class="ok"><strong>Admin existiert bereits.</strong><br>Benutzername: <code>' . html((string)$existing['username']) . '</code><br>E-Mail: <code>' . html((string)$existing['email']) . '</code></div>';
        if (!empty($existing['two_factor_secret_encrypted'])) {
            echo '<p>Der vorhandene TOTP-Secret ist in der Datenbank gespeichert. Falls er nicht mehr bekannt ist, bitte später über die Benutzerverwaltung bzw. per Reset neu setzen.</p>';
        }
        echo '</div></body></html>';
        exit;
    }

    $totp = \App\Auth\Totp::createSecret($email);

    $pdo->beginTransaction();

    $insert = $pdo->prepare('INSERT INTO users (username,email,name,password_hash,status,two_factor_enabled,two_factor_secret_encrypted,two_factor_confirmed_at,created_at,updated_at) VALUES (:u,:e,:n,:p,"active",1,:s,NOW(),NOW(),NOW())');
    $insert->execute([
        ':u' => $username,
        ':e' => $email,
        ':n' => $name,
        ':p' => password_hash($password, PASSWORD_DEFAULT),
        ':s' => $totp['secret'],
    ]);

    $userId = (int)$pdo->lastInsertId();

    $roleId = 1;
    $roleCheck = $pdo->query('SELECT id FROM roles WHERE code = "superadmin" OR id = 1 ORDER BY id ASC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    if ($roleCheck && isset($roleCheck['id'])) {
        $roleId = (int)$roleCheck['id'];
    }

    $pdo->prepare('INSERT INTO user_roles (user_id, role_id) VALUES (:uid, :rid)')->execute([
        ':uid' => $userId,
        ':rid' => $roleId,
    ]);

    $pdo->prepare('INSERT INTO audit_logs (user_id,event_type,entity_type,entity_id,ip_address,user_agent,message,created_at) VALUES (:uid,"user.created_by_work_script","user",:eid,:ip,:ua,"Initialer Admin per /public/work/create_admin.php angelegt",NOW())')->execute([
        ':uid' => $userId,
        ':eid' => (string)$userId,
        ':ip' => $_SERVER['REMOTE_ADDR'] ?? null,
        ':ua' => $_SERVER['HTTP_USER_AGENT'] ?? null,
    ]);

    $pdo->commit();

    echo '<div class="ok"><strong>Admin-Benutzer wurde angelegt.</strong></div>';
    echo '<h2>Zugangsdaten</h2>';
    echo '<p>Benutzername: <code>' . html($username) . '</code><br>';
    echo 'E-Mail: <code>' . html($email) . '</code><br>';
    echo 'Passwort: <code>' . html($password) . '</code></p>';
    echo '<h2>2FA / Authenticator</h2>';
    echo '<p>TOTP Secret: <code>' . html($totp['secret']) . '</code></p>';
    echo '<p>Authenticator URI:</p><p><code>' . html($totp['uri']) . '</code></p>';
    echo '<div class="warn"><strong>Nach dem Einrichten:</strong> Bitte Passwort ändern und den Ordner <code>/public/work</code> löschen.</div>';
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo '<div class="err"><strong>Fehler beim Anlegen des Admins:</strong><br>' . html($e->getMessage()) . '</div>';
}

echo '</div></body></html>';
