<?php
// Microsoft-Anmeldekonto (09.11.2026) über den vollständigen Speicherweg des Benutzerformulars.
// Läuft im selben wegwerfbaren MariaDB-Bestand wie user_tenant_editor_cases.php ($pdo, $editor, $id, $input, $state).
$pdo->exec('ALTER TABLE users ADD m365_email VARCHAR(190) NULL');
App\Core\DatabaseSchema::forget($pdo);
$pdo->exec('INSERT INTO tenant_registry_administrators VALUES(1)');
$msInput = ['id'=>$id,'username'=>'tenant-editor-test','email'=>'tenant-editor@example.test','first_name'=>'Synthetisch',
    'last_name'=>'Microsoft-Feld','status'=>'active','roles'=>[],'microsoft_login_account_expected'=>'','microsoft_login_account'=>'person@example.test'];
$lastName = static fn(): string => (string)$pdo->query('SELECT last_name FROM users WHERE id='.$id)->fetchColumn();
$msValue = static fn(): ?string => $pdo->query('SELECT m365_email FROM users WHERE id='.$id)->fetchColumn() ?: null;
$beforeName = $lastName();

// Ohne Sysadmin-Recht: Feld nicht sichtbar, Speichern abgelehnt und vollständig zurückgerollt.
$page = (new App\Services\UserEditPageService())->data($pdo, $editor::process($pdo,['id'=>$id],[],['REQUEST_METHOD'=>'GET'],$state,1,false,false)['data'], ['id'=>$id], $state, false, 1);
repairAssert(!isset($page['tenantAssignmentData']['microsoftLogin']), 'Feld ohne Sysadmin-Recht sichtbar');
$rejected = $editor::process($pdo,[],$msInput,['REQUEST_METHOD'=>'POST'],$state,1,true,true);
repairAssert(str_contains(implode(' ', $rejected['data']['formErrors'] ?? []), 'nur Sysadmins') && $msValue() === null && $lastName() === $beforeName,
    'Nicht-Sysadmin konnte das Microsoft-Anmeldekonto setzen: '.json_encode($rejected['data']['formErrors'] ?? $rejected));

$pdo->exec('INSERT INTO user_roles VALUES(1,99)');
// Ungültige Eingabe: Meldung am Feld, Eingaben bleiben, nichts gespeichert.
$invalid = $msInput; $invalid['microsoft_login_account'] = 'kein-mail';
$rejected = $editor::process($pdo,[],$invalid,['REQUEST_METHOD'=>'POST'],$state,1,true,false);
repairAssert(($rejected['data']['microsoftLoginError'] ?? '') !== '' && $msValue() === null && $lastName() === $beforeName, 'Ungültiges Anmeldekonto angenommen');
$page = (new App\Services\UserEditPageService())->data($pdo, $rejected['data'], ['id'=>$id], $state, false, 1);
repairAssert(($page['tenantAssignmentData']['microsoftLogin']['value'] ?? null) === 'kein-mail'
    && str_contains($page['tenantAssignmentData']['microsoftLogin']['error'], 'gültige E-Mail-Adresse'), 'Fehlerzustand nicht am Feld: '.json_encode($page['tenantAssignmentData']['microsoftLogin'] ?? null));

// Gültig: gespeichert, protokolliert und nach dem Neuladen angezeigt.
$saved = $editor::process($pdo,[],$msInput,['REQUEST_METHOD'=>'POST'],$state,1,true,false);
repairAssert(isset($saved['redirect']) && $msValue() === 'person@example.test' && $lastName() === 'Microsoft-Feld', 'Anmeldekonto nicht gespeichert: '.json_encode($saved['data']['formErrors'] ?? $saved));
$audit = $pdo->query("SELECT new_data FROM audit_logs WHERE event_type='user.microsoft_login_account_changed' ORDER BY id DESC LIMIT 1")->fetchColumn();
repairAssert(is_string($audit) && json_decode($audit, true) === ['before'=>'','after'=>'person@example.test'], 'Protokoll fehlt: '.var_export($audit, true));
$page = (new App\Services\UserEditPageService())->data($pdo, $editor::process($pdo,['id'=>$id],[],['REQUEST_METHOD'=>'GET'],$state,1,true,false)['data'], ['id'=>$id], $state, false, 1);
repairAssert(($page['tenantAssignmentData']['microsoftLogin'] ?? null) === ['value'=>'person@example.test','expected'=>'person@example.test','error'=>''], 'Neuladen: '.json_encode($page['tenantAssignmentData']['microsoftLogin'] ?? null));

// Unverändert gesendet: keine Änderung, kein Protokoll; veralteter Stand wird abgelehnt.
$auditCount = (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE event_type='user.microsoft_login_account_changed'")->fetchColumn();
$same = $msInput; $same['microsoft_login_account_expected'] = 'person@example.test';
repairAssert(isset($editor::process($pdo,[],$same,['REQUEST_METHOD'=>'POST'],$state,1,true,false)['redirect'])
    && (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE event_type='user.microsoft_login_account_changed'")->fetchColumn() === $auditCount, 'Unveränderter Wert protokolliert');
$stale = $msInput; $stale['microsoft_login_account'] = 'andere@example.test'; $stale['last_name'] = 'Veraltet';
$rejected = $editor::process($pdo,[],$stale,['REQUEST_METHOD'=>'POST'],$state,1,true,false);
repairAssert(str_contains(implode(' ', $rejected['data']['formErrors'] ?? []), 'inzwischen geändert') && $msValue() === 'person@example.test' && $lastName() === 'Microsoft-Feld', 'Veralteter Stand überschrieb Anmeldekonto');

// Ansicht: Feld im Abschnitt „Mandant“ mit Hilfetext bzw. Fehlerzustand.
$renderView = static function(array $tenantAssignmentData): string {
    $microsoftAssignmentData = null;
    ob_start(); require dirname(__DIR__, 2).'/app/Views/users/tenant-assignment.php'; return (string)ob_get_clean();
};
$html = $renderView($page['tenantAssignmentData']);
repairAssert(str_contains($html, 'name="microsoft_login_account" value="person@example.test"') && str_contains($html, 'name="microsoft_login_account_expected" value="person@example.test"')
    && str_contains($html, 'Leer: Anmeldung mit der E-Mail-Adresse des Benutzers.') && !str_contains($html, 'aria-invalid'), 'Feld nicht wie erwartet gerendert');
$errorData = $page['tenantAssignmentData']; $errorData['microsoftLogin']['error'] = 'Fehler <x>';
$html = $renderView($errorData);
repairAssert(str_contains($html, 'wc-field wc-field--error') && str_contains($html, 'aria-invalid="true"') && str_contains($html, 'Fehler &lt;x&gt;'), 'Fehlerzustand nicht gerendert');

$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=99');
$pdo->exec('DELETE FROM tenant_registry_administrators WHERE user_id=1');
echo "Microsoft-Anmeldekonto im Benutzerformular: Recht, Fehler am Feld, Speichern, Protokoll, Neuladen, Versionsschutz und Ansicht geprüft.\n";
