<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$controller = file_get_contents($root.'/app/Http/Controller/TenderController.php');
$migration = file_get_contents($root.'/_database/migrations/235_tender_permissions.sql');
if ($controller === false || $migration === false) {
    fwrite(STDERR, "tender permission files could not be read\n");
    exit(1);
}
$fail = static function (string $message): never {
    fwrite(STDERR, $message."\n");
    exit(1);
};

$contextStart = strpos($controller, 'private function adminContext(bool $write = false)');
$context = $contextStart === false ? '' : substr($controller, $contextStart, 550);
foreach (['\\require_login();', "Auth::requirePermission('tenders.view');", "Auth::requirePermission('tenders.edit');", 'Database::pdo()'] as $required) {
    if (!str_contains($context, $required)) { $fail('adminContext protection missing: '.$required); }
}
if (!(strpos($context, "Auth::requirePermission('tenders.view');") < strpos($context, 'Database::pdo()')
    && strpos($context, "Auth::requirePermission('tenders.edit');") < strpos($context, 'Database::pdo()'))) {
    $fail('tender permissions must be checked before database access');
}

foreach ([
    'create', 'edit', 'delete', 'sendApproval', 'sendFinalDocuments', 'documentPortalUpload',
    'documentUpload', 'documentDelete', 'noteCreate', 'noteUpdate', 'noteDelete', 'noteImageUpload',
    'requestCreate', 'requestResend', 'requestDelete',
    'requestUpdate', 'requestDocumentsUpdate', 'requestMessage', 'requestResult',
    'reminderSave', 'reminderDelete',
] as $method) {
    $start = strpos($controller, 'public function '.$method.'(');
    $block = $start === false ? '' : substr($controller, $start, 280);
    if ($method === 'edit') {
        foreach (['\\require_login();', "Auth::requirePermission('tenders.view');", "Auth::requirePermission('tenders.edit');"] as $guard) {
            if (!str_contains($block, $guard)) { $fail('edit must authorize before validating the request ID: '.$guard); }
        }
        continue;
    }
    if (!str_contains($block, '$this->adminContext(true)')) {
        $fail('write action lacks tenders.edit context: '.$method);
    }
}

$credentialsStart = strpos($controller, 'public function credentials()');
$credentials = $credentialsStart === false ? '' : substr($controller, $credentialsStart, 900);
$revealGuard = strpos($credentials, "Auth::requirePermission('tenders.credentials.reveal');");
$credentialQuery = strpos($credentials, 'SELECT portal_password_encrypted');
if ($revealGuard === false || $credentialQuery === false || $revealGuard > $credentialQuery) {
    $fail('credential reveal permission must precede password lookup');
}

$deleteStart = strpos($controller, 'public function delete()');
$delete = $deleteStart === false ? '' : substr($controller, $deleteStart, 700);
if (!str_contains($delete, 'if (!\\current_user_is_superadmin())')) {
    $fail('delete superadmin protection was removed');
}

foreach ([
    "'tenders.view'", "'tenders.edit'", "'tenders.credentials.reveal'",
    "r.code IN ('admin','superadmin','sysadmin')", 'INSERT IGNORE INTO role_permissions',
    'ON DUPLICATE KEY UPDATE',
] as $requiredSql) {
    if (!str_contains($migration, $requiredSql)) { $fail('migration requirement missing: '.$requiredSql); }
}

fwrite(STDOUT, "tender permission test passed\n");
