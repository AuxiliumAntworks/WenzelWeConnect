<?php

declare(strict_types=1);

require_once __DIR__.'/../app/bootstrap.php';

use App\Services\UserPreferenceService;

$root = dirname(__DIR__);
$migration = (string)file_get_contents($root.'/_database/migrations/299_user_preferences.sql');
$profile = (string)file_get_contents($root.'/app/Services/UserProfileService.php').(string)file_get_contents($root.'/app/Views/users/profile.php');
$customerController = (string)file_get_contents($root.'/app/Http/Controller/CustomerController.php');
$manual = (string)file_get_contents($root.'/_manual/01-systemueberblick.md');

$definitions = UserPreferenceService::definitions();
$revenueDefinition = $definitions[UserPreferenceService::CUSTOMER_REVENUE_ONLY] ?? null;
if (!is_array($revenueDefinition)) throw new RuntimeException('Definition für den persönlichen Umsatzfilter fehlt.');
if (($revenueDefinition['type'] ?? null) !== 'boolean' || ($revenueDefinition['default'] ?? null) !== true) {
    throw new RuntimeException('Definition für den persönlichen Umsatzfilter besitzt falschen Typ oder Standardwert.');
}
if (($revenueDefinition['permission'] ?? null) !== 'revenue.view') {
    throw new RuntimeException('Umsatzpräferenz muss an die Umsatzberechtigung gekoppelt sein.');
}
if (!UserPreferenceService::booleanValue([], UserPreferenceService::CUSTOMER_REVENUE_ONLY)) {
    throw new RuntimeException('Bestehende Benutzer müssen standardmäßig weiterhin nur Kunden mit Umsatz sehen.');
}
if (UserPreferenceService::booleanValue([UserPreferenceService::CUSTOMER_REVENUE_ONLY => '0'], UserPreferenceService::CUSTOMER_REVENUE_ONLY)) {
    throw new RuntimeException('Deaktivierte Benutzerpräferenz wird nicht korrekt ausgewertet.');
}

foreach (['CREATE TABLE IF NOT EXISTS user_preferences', 'PRIMARY KEY (user_id, preference_key)', 'idx_user_preferences_key'] as $needle) {
    if (!str_contains($migration, $needle)) throw new RuntimeException('Erweiterbares Präferenzschema unvollständig: '.$needle);
}
foreach (['save_user_preferences', 'Persönliche Einstellungen', 'Weitere persönliche Anzeige- und Filtereinstellungen', 'user.preferences.updated', "['/admin/customers']"] as $needle) {
    if (!str_contains($profile, $needle)) throw new RuntimeException('Persönliche Einstellungen im Benutzerprofil unvollständig: '.$needle);
}
foreach (['UserPreferenceService::boolean', "array_key_exists('revenue_only', \$_GET)", 'CUSTOMER_REVENUE_ONLY'] as $needle) {
    if (!str_contains($customerController, $needle)) throw new RuntimeException('Persönlicher Standard fehlt im Kundenfilter: '.$needle);
}
if (!str_contains($manual, '299_user_preferences.sql') || !str_contains($manual, 'UserPreferenceService')) {
    throw new RuntimeException('Betriebshandbuch beschreibt das Präferenzsystem nicht.');
}

echo "user preferences test passed\n";
