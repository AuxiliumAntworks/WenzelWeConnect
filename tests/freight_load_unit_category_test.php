<?php
declare(strict_types=1);
// Nutzerauftrag 12.11.2026: Frachtkosten – Gültig ab/bis ausgeblendet (Werte erhalten), Absenderland in den Grunddaten,
// Lademittel nach Kategorie der Frachtart. Prüft Service-Zuordnung, Ausgabe und Speicherweg ohne Datenbank.
require dirname(__DIR__).'/app/bootstrap.php';

use App\Services\LoadEquipmentCatalogService as Catalog;

$failures = [];
$check = static function (bool $ok, string $label) use (&$failures): void { if (!$ok) { $failures[] = $label; } };

$check(Catalog::freightTypeCategories() === ['piece_goods' => 'general_cargo', 'ltl' => 'ftl_ltl', 'ftl' => 'ftl_ltl'], 'Zuordnung Frachtart → Kategorie');
$check(Catalog::categoryAttribute(['code' => 'X']) === null, 'ohne Kategoriespalte kein Filterattribut');
$check(Catalog::categoryAttribute(['category_codes_json' => '["rail_intermodal","unbekannt","general_cargo"]']) === 'rail_intermodal general_cargo', 'Kategorien normalisiert (unbekannte entfernt)');
$check(Catalog::categoryAttribute(['category_codes_json' => null]) === '', 'leere Kategorien');

$html = shell_exec('printf %s '.escapeshellarg(json_encode(['freight_matrix_basis_valid_from' => '2026-01-01', 'freight_matrix_basis_valid_to' => '2026-12-31', 'freight_matrix_basis_pallet_type_code' => 'IM_40'])).' | php '.escapeshellarg(__DIR__.'/support/offer_freight_category_page.php').' stored 2>&1');
$html = is_string($html) ? $html : '';
$check(!preg_match('/Warning:|Fatal error|Deprecated:/', $html), 'Seite ohne PHP-Meldung');
$check(!preg_match('#<label[^>]*>Gültig (ab|bis)</label>#u', $html), 'Gültig ab/bis nicht sichtbar');
$check(str_contains($html, '<input type="hidden" name="matrix_basis_valid_from" value="2026-01-01" form="customerMatrixForm">'), 'Gültig ab bleibt als Wert erhalten');
$check(str_contains($html, '<input type="hidden" name="matrix_basis_valid_to" value="2026-12-31" form="customerMatrixForm">'), 'Gültig bis bleibt als Wert erhalten');
$check((bool)preg_match('#<label for="matrix_basis_sender_country">Absenderland</label><select[^>]*name="matrix_basis_sender_country"[^>]*>.*?<option value="AT" selected#su', $html), 'Absenderland in den Grunddaten mit gespeichertem Wert');
$check(substr_count($html, 'data-freight-type-source="basis"') === 1 && substr_count($html, 'data-freight-type-source="import"') === 1, 'Frachtart-Quellen markiert');
$check((bool)preg_match('#name="freight_load_unit_code"[^>]*data-load-unit-category-for="import"#', $html), 'Importauswahl gefiltert');
$check(str_contains($html, 'data-load-unit-category-for="basis"'), 'Grunddatenauswahl gefiltert');
$check((bool)preg_match('#<option value="EUR_120X80" selected data-load-categories="general_cargo ftl_ltl">#', $html), 'Vorbelegung Europalette (nicht erstes Lademittel Container)');
$check((bool)preg_match('#freight-load-unit-category\.js\?v=[a-f0-9]{64}#', $html), 'Skript mit Inhaltsversion');

$save = (string)file_get_contents(dirname(__DIR__).'/app/Services/OfferFreightSaveService.php');
$check(str_contains($save, "array_key_exists('matrix_basis_sender_country', \$_POST)") && str_contains($save, "'freight_matrix_sender_country', \$basisSenderCountry"), 'Absenderland wird nur gespeichert, wenn gesendet');

if ($failures) { fwrite(STDERR, "FAIL\n- ".implode("\n- ", $failures)."\n"); exit(1); }
echo "PASS freight load unit category / sender country / hidden validity\n";
