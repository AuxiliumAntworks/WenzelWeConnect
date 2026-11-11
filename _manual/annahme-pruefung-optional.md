# Angebotsprüfung: „Schriftliche Angebotsannahme“ optional (10.11.2026)

Nutzerauftrag 10.11.2026: „Schriftliche Angebotsannahme“ ist komplett optional und darf nicht in der Angebotsprüfung auftauchen.

## Ursache (belegt)
- Migration 476 legte die Bausteinkategorie `acceptance_signature` ohne `is_validation_relevant` an; Spaltenstandard ist 1.
- Produktiv (lesend geprüft 10.11.2026): `offer_block_groups` id 33 `acceptance_signature` mit `is_required_offer=0`, `is_required_pdf=0`, `is_validation_relevant=1`.
- `OfferValidationService::checklist()` meldet für Angebote mit regulärer Fracht jede prüfrelevante, aber fehlende Kategorie als gelben Hinweis „Prüfrelevante Kategorie fehlt: …“.

## Änderung
- Migration `496_acceptance_signature_not_validation_relevant.sql`: setzt für `acceptance_signature` Pflicht Angebot/PDF und „prüfrelevant“ auf 0 (wie „Zoll“, Migration 076). Keine Codeänderung.
- Angebote, Bausteine, Snapshots, PDFs, Archive unverändert. Der Baustein bleibt im Katalog wählbar.
- Die Einstellung bleibt in den Bausteinkategorien („prüfrelevant“) wartbar; wird sie dort wieder gesetzt, erscheint der Hinweis wieder.

## Prüfung (lokal)
- `tests/acceptance_signature_validation_optional_mariadb_test.php` (isolierte MariaDB): 476 reproduziert die prüfrelevante Kategorie über `OfferValidationService::requiredGroups()`; 496 zweifach ausgeführt entfernt sie, übrige Kategorien unverändert.
- `tests/migration_inventory_test.php`, `tests/migration_runner_test.php` grün.
- Nicht durchgeführt: `php tools/migrate.php migrate --dry-run` (würde die Projekt-`.env` mit Produktivzugang lesen); produktive Sichtprüfung der Angebotsprüfung nach Ausführung.

## Upload
1. `_database/migrations/496_acceptance_signature_not_validation_relevant.sql` hochladen.
2. `php tools/migrate.php migrate` ausführen.
3. Ein Angebot mit regulärer Fracht ohne Annahme-Baustein öffnen: Hinweis „Schriftliche Angebotsannahme“ darf nicht erscheinen.

Sicherung: `../WeConnect-Sicherungen/20261110-annahme-pruefung/`.
