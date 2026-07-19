<?php
// Usage:
// php _database/seeds/002_create_admin_example.php admin admin@example.com "Admin Name" "YourPassword"
require __DIR__ . '/../../app/bootstrap.php';
\App\Core\Env::load(__DIR__ . '/../../.env');
$pdo = \App\Core\Database::pdo();
[$script, $username, $email, $name, $password] = $argv + array_fill(0, 5, null);
if (!$username || !$email || !$name || !$password) {
    fwrite(STDERR, "Missing arguments. Usage: php _database/seeds/002_create_admin_example.php admin admin@example.com \"Admin Name\" \"YourPassword\"\n");
    exit(1);
}
$totp = \App\Auth\Totp::createSecret($email);
$stmt = $pdo->prepare('INSERT INTO users (username,email,name,password_hash,status,two_factor_enabled,two_factor_secret_encrypted,two_factor_confirmed_at,created_at,updated_at) VALUES (:u,:e,:n,:p,"active",1,:s,NOW(),NOW(),NOW())');
$stmt->execute([':u'=>$username, ':e'=>$email, ':n'=>$name, ':p'=>password_hash($password, PASSWORD_DEFAULT), ':s'=>\App\Auth\Totp::encryptSecret((string)$totp['secret'])]);
$userId = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO user_roles (user_id, role_id) VALUES (:uid, 1)')->execute([':uid'=>$userId]);
echo "Admin user created: {$username}\n";
echo "TOTP Secret: {$totp['secret']}\n";
echo "Authenticator URI: {$totp['uri']}\n";
echo "Bitte Secret/URI in der Authenticator-App eintragen.\n";
