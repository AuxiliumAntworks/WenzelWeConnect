<?php
declare(strict_types=1);

$root = dirname(__DIR__);

$pdoSource = file_get_contents($root.'/app/Core/AuditedPDO.php');
$statementSource = file_get_contents($root.'/app/Core/AuditedPDOStatement.php');
$auditSource = file_get_contents($root.'/app/Core/Audit.php');
// Ausschreibungs-Schreibwege liegen inzwischen in Services/Tenancy; alle Quellen unter app/ prüfen.
$tenderSource = '';
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app', FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->getExtension() === 'php') { $tenderSource .= (string)file_get_contents($file->getPathname()); }
}

if (!is_string($pdoSource) || !str_contains($pdoSource, 'function lastInsertIdForTable')) {
    throw new RuntimeException('AuditedPDO stellt keinen tabellengebundenen Insert-ID-Snapshot bereit.');
}
if (!is_string($statementSource)
    || strpos($statementSource, '$insertId =') === false
    || strpos($statementSource, '$this->pdo->rawLastInsertId()') === false
    || strpos($statementSource, 'Audit::finalizeSqlMutationAfter') === false
    || strpos($statementSource, 'rememberLastInsertIdForTable') === false
    || strpos($statementSource, '$insertId =') > strpos($statementSource, 'Audit::finalizeSqlMutationAfter')
    || strpos($statementSource, 'rememberLastInsertIdForTable') < strpos($statementSource, 'Audit::finalizeSqlMutationAfter')) {
    throw new RuntimeException('AuditedPDOStatement muss die Fach-ID vor dem Audit lesen und danach tabellengebunden speichern.');
}
if (!str_contains($pdoSource, 'public function lastInsertId(') || !str_contains($pdoSource, 'rememberBusinessInsertId')) {
    throw new RuntimeException('AuditedPDO::lastInsertId() muss nach dem Audit die Fach-ID liefern (Gesamtprüfung 23.11.2026).');
}
if (!is_string($auditSource) || !str_contains($auditSource, 'self::insertChangeLog')) {
    throw new RuntimeException('Audit-Protokollierung wurde unerwartet entfernt.');
}
foreach (['tenders', 'tender_price_request_messages', 'tender_general_reminders'] as $table) {
    if (!is_string($tenderSource) || !str_contains($tenderSource, "lastInsertIdForTable('{$table}')")) {
        throw new RuntimeException("Kein Ausschreibungs-Schreibweg verwendet für {$table} den sicheren Insert-ID-Snapshot.");
    }
}

echo "audited_pdo_last_insert_id_test: OK\n";
