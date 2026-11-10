<?php
declare(strict_types=1);
// Nutzerauftrag 10.11.2026: Zahlungsziele im Angebot übersteuern (Migration 495).
require __DIR__.'/support/offer_customer_terms_bootstrap.php';

use App\Services\OfferPaymentTermsService as Terms;
use App\Services\OfferCreationTemplateCatalog as Catalog;

$pdo = $contactPdo;
contactTestSettings(['customer_default_payment_terms_days'=>'45','customer_default_invoice_cycle_days'=>'60']);

// Vor der Migration: Übersteuerung nicht verfügbar, bisherige Ausgabe unverändert.
contactRoleAssert(!Terms::overrideAvailable($pdo), 'Override reported available without migration 495.');
$before = Terms::snapshot($pdo, 10);
orderingAssertSame("Kundenspezifische Zahlungsbedingungen: 2 % Skonto in 7 Tagen, netto 21 Tage\nFakturenlauf: alle 14 Tage", $before['content'], 'Unmigrated output changed.');

$pdo->query("ALTER TABLE offers ADD COLUMN payment_override_mode TEXT NOT NULL DEFAULT 'customer'");
$pdo->query('ALTER TABLE offers ADD COLUMN payment_override_net_days INTEGER NULL');
$pdo->query('ALTER TABLE offers ADD COLUMN payment_override_invoice_cycle TEXT NULL');
$pdo->query('ALTER TABLE offers ADD COLUMN payment_override_tiers_json TEXT NULL');
App\Core\DatabaseSchema::forget($pdo);
contactRoleAssert(Terms::overrideAvailable($pdo), 'Override unavailable after migration columns.');

// Standard bleibt bitgleich.
orderingAssertSame($before, Terms::snapshot($pdo, 10), 'Default mode changed existing payment output.');

// Formularwerte: Unternehmensstandard leert, Abweichend übernimmt gleiche Prüfregeln wie beim Kunden.
orderingAssertSame(['payment_override_mode'=>'customer','payment_override_net_days'=>null,'payment_override_invoice_cycle'=>null,'payment_override_tiers_json'=>null],
    Terms::overrideFromPost(['payment_override_mode'=>'customer','payment_terms_days'=>'99']), 'Customer mode kept stale override values.');
$custom = Terms::overrideFromPost(['payment_override_mode'=>'custom','payment_terms_days'=>'60','invoice_cycle_mode'=>'period','invoice_cycle'=>' monatlich ',
    'payment_discount_days'=>['20','10'],'payment_discount_percent'=>['1','3,5']]);
orderingAssertSame('custom', $custom['payment_override_mode'], 'Custom mode not stored.');
orderingAssertSame(60, $custom['payment_override_net_days'], 'Net days not stored.');
orderingAssertSame('monatlich', $custom['payment_override_invoice_cycle'], 'Invoice cycle not trimmed.');
orderingAssertSame([['days'=>10,'discount_percent'=>3.5],['days'=>20,'discount_percent'=>1.0]], json_decode($custom['payment_override_tiers_json'], true), 'Tiers not sorted/normalized.');
orderingAssertSame('pro Auftrag', Terms::overrideFromPost(['payment_override_mode'=>'custom','invoice_cycle_mode'=>'order','invoice_cycle'=>'ignored'])['payment_override_invoice_cycle'], 'Per-order cycle not stored.');
$empty = Terms::overrideFromPost(['payment_override_mode'=>'custom','payment_terms_days'=>'','invoice_cycle_mode'=>'period','invoice_cycle'=>'']);
contactRoleAssert($empty['payment_override_net_days']===null && $empty['payment_override_invoice_cycle']===null && $empty['payment_override_tiers_json']===null, 'Empty custom values not stored as NULL.');
foreach ([
    [['payment_override_mode'=>'other'], 'Vorgabe'],
    [['payment_override_mode'=>'custom','payment_terms_days'=>'-1'], 'Zahlungsziel'],
    [['payment_override_mode'=>'custom','payment_terms_days'=>'3651'], 'Zahlungsziel'],
    [['payment_override_mode'=>'custom','payment_terms_days'=>['30']], 'Zahlungsziel'],
    [['payment_override_mode'=>'custom','invoice_cycle_mode'=>'period','invoice_cycle'=>str_repeat('x',121)], 'Fakturenlauf'],
    [['payment_override_mode'=>'custom','payment_terms_days'=>'10','payment_discount_days'=>['10'],'payment_discount_percent'=>['2']], 'Skonto:'],
    [['payment_override_mode'=>'custom','payment_discount_days'=>['10','20'],'payment_discount_percent'=>['1','2']], 'Skonto:'],
    [['payment_override_mode'=>'custom','payment_discount_days'=>[['10']],'payment_discount_percent'=>['2']], 'Skonto:'],
    [['payment_override_mode'=>'custom','payment_discount_days'=>'10','payment_discount_percent'=>'2'], 'Skonto:'],
] as [$post, $expected]) {
    try { Terms::overrideFromPost($post); throw new LogicException('accepted'); }
    catch (LogicException) { throw new RuntimeException('Invalid override accepted: '.json_encode($post)); }
    catch (RuntimeException $error) { contactRoleAssert(str_contains($error->getMessage(), $expected), 'Unexpected message for '.json_encode($post).': '.$error->getMessage()); }
}

// Übersteuerung hat Vorrang; Bezeichnung ohne „Kundenspezifische“ (Nutzerentscheidung 10.11.2026).
$update = $pdo->prepare('UPDATE offers SET payment_override_mode=?,payment_override_net_days=?,payment_override_invoice_cycle=?,payment_override_tiers_json=? WHERE id=10');
$update->execute(array_values($custom));
$snapshot = Terms::snapshot($pdo, 10);
orderingAssertSame("Zahlungsbedingungen: 3,5 % Skonto in 10 Tagen, 1 % Skonto in 20 Tagen, netto 60 Tage\nFakturenlauf: monatlich", $snapshot['content'], 'Override not applied to PDF content.');
orderingAssertSame('offer', $snapshot['payment_terms_source'], 'Override source not reported.');
orderingAssertSame('offer', $snapshot['invoice_cycle_source'], 'Override cycle source not reported.');
$map = Terms::placeholderMap($pdo, 10);
orderingAssertSame('3,5 % Skonto in 10 Tagen, 1 % Skonto in 20 Tagen, netto 60 Tage', $map['{customer.payment_terms}'], 'Variable customer.payment_terms ignores override.');
orderingAssertSame('monatlich', $map['{{customer.invoice_cycle}}'], 'Variable customer.invoice_cycle ignores override.');
orderingAssertSame($before, Terms::snapshot($pdo, 10, true), 'Company standard hint was affected by the override.');

// Leere Felder fallen wie beim Unternehmen auf die Mandanten-Vorbelegung zurück.
$update->execute(array_values($empty));
$fallback = Terms::snapshot($pdo, 10);
orderingAssertSame("Zahlungsbedingungen: netto 45 Tage\nFakturenlauf: alle 60 Tage", $fallback['content'], 'Empty override did not use tenant defaults.');
orderingAssertSame('settings', $fallback['payment_terms_source'], 'Empty override source changed.');

// Andere Angebote desselben Kunden bleiben unverändert.
$pdo->exec("UPDATE offers SET payment_override_mode='customer' WHERE id=10");
$pdo->exec("UPDATE offers SET payment_override_mode='custom',payment_override_net_days=90 WHERE id=11");
orderingAssertSame($before['content'], Terms::snapshot($pdo, 10)['content'], 'Override of one offer leaked to another offer.');

// Beschädigte Skontodaten werden nicht stillschweigend ausgegeben.
$pdo->exec("UPDATE offers SET payment_override_mode='custom',payment_override_tiers_json='{\"days\":1}' WHERE id=10");
try { Terms::snapshot($pdo, 10); throw new LogicException('accepted'); }
catch (DomainException) {}
$pdo->exec("UPDATE offers SET payment_override_mode='customer',payment_override_net_days=NULL,payment_override_invoice_cycle=NULL,payment_override_tiers_json=NULL WHERE id=10");

// Fingerprint offener Formulare bleibt nach der Migration stabil, solange keine Übersteuerung gesetzt ist.
$row = ['id'=>10,'title'=>'A','payment_override_mode'=>'customer','payment_override_net_days'=>null,'payment_override_invoice_cycle'=>null,'payment_override_tiers_json'=>null];
orderingAssertSame(['id'=>10,'title'=>'A'], Catalog::snapshotOffer($row), 'Default override columns changed the offer fingerprint.');
$customRow = ['payment_override_mode'=>'custom'] + $row;
orderingAssertSame($customRow, Catalog::snapshotOffer($customRow), 'Custom override missing from the offer fingerprint.');
$changed = ['payment_override_net_days'=>30] + $row;
orderingAssertSame($changed, Catalog::snapshotOffer($changed), 'Stored override value missing from the offer fingerprint.');

echo "offer_payment_terms_override_test: OK\n";
