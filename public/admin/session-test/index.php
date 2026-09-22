<?php
declare(strict_types=1);
require __DIR__ . '/../_direct_bootstrap.php';
$_SESSION['session_test_time'] = date('Y-m-d H:i:s');
direct_admin_html_start('Session Test');
echo '<main class="uk-container uk-margin-large-top"><h1>Session-Test</h1>';
echo '<div class="uk-alert-success" uk-alert>Session schreiben funktioniert.</div>';
echo '<div class="w-debug">Session ID: ' . e(session_id()) . "\nSave path: " . e((string)session_save_path()) . "\nTest: " . e((string)$_SESSION['session_test_time']) . '</div>';
echo '<p><a class="uk-button w-primary" href="/system/login/">Zum Login</a></p></main>';
direct_admin_html_end();
