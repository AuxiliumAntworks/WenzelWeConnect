<?php

declare(strict_types=1);

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$userManagement = (string)file_get_contents(__DIR__ . '/../public/index.php');
$userManagement .= (string)file_get_contents(__DIR__ . '/../app/Services/RouteHandlers/users-edit.php');
$userManagement .= (string)file_get_contents(__DIR__ . '/../app/Views/users/edit.php');
$coreSchema = (string)file_get_contents(__DIR__ . '/../_database/migrations/001_core.sql');
$removalMigration = (string)file_get_contents(__DIR__ . '/../_database/migrations/233_remove_external_access_allowed.sql');

assertTrue(!str_contains($userManagement, 'external_access_allowed'), 'Das wirkungslose Flag darf weder angezeigt noch gespeichert werden.');
assertTrue(!str_contains($coreSchema, 'external_access_allowed'), 'Neue Installationen dürfen die veraltete Spalte nicht mehr anlegen.');
assertTrue(str_contains($removalMigration, 'DROP COLUMN external_access_allowed'), 'Bestehende Installationen müssen die veraltete Spalte entfernen.');
assertTrue(str_contains($removalMigration, "COLUMN_NAME='external_access_allowed'"), 'Die Entfernung muss idempotent auf die vorhandene Spalte prüfen.');
assertTrue(str_contains($userManagement, "name=\"device_pairing_required\""), 'Die funktionierende Geräteauthentifizierung muss im Benutzerformular erhalten bleiben.');

echo "external_access_allowed_removal_test: OK\n";
