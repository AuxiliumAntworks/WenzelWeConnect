<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$scanner = (string)file_get_contents($root . '/tools/foreign-key-integrity-scan.php');
$migration = (string)file_get_contents($root . '/_database/migrations/236_fk_offers_customer.sql');
$policy = (string)file_get_contents($root . '/_database/FOREIGN_KEYS.md');

$fail = static function (string $message): never {
    fwrite(STDERR, "FAIL: {$message}\n");
    exit(1);
};

foreach ([
    "['child'=>'offers', 'column'=>'customer_id', 'parent'=>'customers'",
    "['child'=>'customer_contacts', 'column'=>'customer_id', 'parent'=>'customers'",
    "['child'=>'leads', 'column'=>'responsible_user_id', 'parent'=>'users'",
    "['child'=>'lead_entries', 'column'=>'lead_id', 'parent'=>'leads'",
    'LEFT JOIN',
    'orphan_count',
    'information_schema.KEY_COLUMN_USAGE',
] as $required) {
    if (!str_contains($scanner, $required)) {
        $fail('Scanner-Anforderung fehlt: ' . $required);
    }
}

$orphanCheck = strpos($migration, 'SET @task021_orphans');
$abortGuard = strpos($migration, 'task_021_manual_cleanup_required');
$alterTable = strpos($migration, 'ALTER TABLE offers ADD CONSTRAINT fk_offers_customer');
if ($orphanCheck === false || $abortGuard === false || $alterTable === false) {
    $fail('Migration enthält Prüfung, Abbruch oder Constraint nicht vollständig');
}
if (!($orphanCheck < $abortGuard && $abortGuard < $alterTable)) {
    $fail('Die Waisenprüfung muss vor dem Constraint liegen');
}
if (!str_contains($migration, "ON DELETE RESTRICT")) {
    $fail('offers.customer_id muss Löschungen weiterhin verhindern');
}
if (preg_match('/\b(?:DELETE|UPDATE)\s+(?:FROM\s+)?offers\b/i', $migration)) {
    $fail('Die FK-Migration darf Bestandsangebote nicht automatisch verändern');
}
if (!str_contains($policy, 'identische Datentypen') || !str_contains($policy, 'Löschregel')) {
    $fail('Review-Richtlinie für neue Tabellen ist unvollständig');
}

echo "foreign key integrity test passed\n";
