# Angebotsvorlagen: Prüffehler am Formular statt „Datenbankfehler“

Stand 05.11.2026: lokal geprüft, vom Nutzer hochgeladen (Server per Hash geprüft, ausgelieferte Assets hashgleich); angemeldete Prüfung der Produktivseite offen.

## Anlass und festgestellte Ursache

Produktiv auf `/system/settings/block-templates` beim Anlegen einer neuen Vorlage: Fehlerseite „Vorlage konnte nicht gespeichert werden – Datenbankfehler“. Der Nutzer hat aus dem Seitenquelltext die eigentliche Meldung ausgelesen: „Die Vorlage enthält keine Leistungsgruppe.“ (`OfferServiceGroupService::templatePlan()`).

- Kein Datenbankfehler: „Datenbankfehler“ ist ein fester Untertitel von `settings/block-templates-error.php`, der bei jeder abgefangenen Ausnahme erscheint.
- Die Meldung selbst steht in einer roten Box, die `global-toast.js` in eine 5-Sekunden-Einblendung umwandelt; danach war sie nicht mehr sichtbar. Abgefangene Ausnahmen werden nicht protokolliert.
- Seit den Leistungsgruppen benötigt jede gespeicherte Vorlage mindestens eine Gruppe. Eine neue Vorlage hat zunächst keine; sie entsteht nur über „Leistungsgruppe hinzufügen“. Die Meldung bedeutet, dass beim Speichern keine Gruppe angelegt war.
- Lokal mit synthetischen Daten nachgestellt (identische Meldung). Serverdateien vorher per Hash mit dem lokalen Stand verglichen: identisch.

Datenstand produktiv (lesend, 05.11.2026): gespeicherte Leistungsgruppen nur bei „Standard Stückgut“ und „Standard Spot“. „Standard Lagerlogistik“, „Standard LTL/FTL“ und „Standard Seefracht“ haben keine gespeicherten Gruppen; beim Öffnen und Laden ins Angebot wird – wie bisher – automatisch eine Gruppe vorgeschlagen, wenn die Bausteine eindeutig einer Leistung zugeordnet sind.

## Verhalten nach der Korrektur (Nutzerfreigabe 05.11.2026)

Globale Pflichtfeldregel (`AGENTS.md`, `_docs/grafik-und-designregeln.md` „Formulare“):

- Browser: Ohne Leistungsgruppe wird nicht abgeschickt. Bereich „Leistungsgruppen der Vorlage“ rot umrandet (`--wc-color-danger`), Meldung `.wc-field__error` im Bereich, per `aria-describedby` mit „Leistungsgruppe hinzufügen“ verknüpft, Sprung und Fokus dorthin. Nach Hinzufügen einer Gruppe bzw. Ändern einer Zuordnung wird die Markierung entfernt.
- Server: Prüffehler der Leistungsgruppen (fehlende Gruppe, Baustein ohne Gruppe, unzulässige Zuordnung, inaktiver Baustein, zu lange Bezeichnung) und doppelter Vorlagenname liefern HTTP 422 mit demselben Formular. Name, Code (nur neue Vorlage), Beschreibung, Sortierung, aktiv, Bausteinauswahl, Gruppen, Zuordnungen und Reihenfolgewerte bleiben erhalten; Namensfeld mit `aria-invalid`. Beim Laden springt die Seite zum ersten Fehler.
- Unverändert: Fachregel „mindestens eine Leistungsgruppe“, alle Prüfungen, Rechteprüfung (`authorizeActor` bleibt Fehlerseite), Revisionskonflikt („Die Vorlage wurde inzwischen geändert …“) und technische Fehler weiter auf der bisherigen Fehlerseite. Keine neue Route, keine Migration, keine `.env`-Änderung.
- Grenze: Im deaktivierten Altpfad ohne Leistungsgruppen (produktiv nicht aktiv) wird der doppelte Name markiert, aber ohne automatischen Sprung, weil das Skript nur mit Leistungsgruppen geladen wird.

Verwendete Muster: `.wc-field__error`, `aria-invalid`/`aria-describedby`, `--wc-color-danger`; Kopf-Rücksprung `page_back_action()` unverändert (je Größe genau einer). Assets werden mit Inhaltshash eingebunden (bestehender Mechanismus der Teilansicht).

## Prüfnachweise (lokal, synthetische MariaDB-Instanz `-servicegroups`)

- `php tests/offer_block_template_field_errors_mariadb_test.php`: fehlende Gruppe (422, Eingaben erhalten und escaped, nichts gespeichert), unvollständige Zuordnung (Gruppe/Titel/Zuordnung/Reihenfolge 70 erhalten), gültiges Speichern (302, gespeicherte Gruppen), doppelter Name (Namensfeld markiert), Bearbeitung einer bestehenden Vorlage (422, Datensatz und Positionen unverändert, Revision unverändert), Revisionskonflikt (bisherige Fehlerseite).
- Bestand grün: `offer_block_template_insert_id_test`, `offer_block_template_display_order_test`, `offer_template_compact_view_test`, `offer_controller_dispatcher_free_test`, `settings_tenant_navigation_test`, `offer_service_groups_mariadb_test`, `tools/check-class-imports.php`, `php_runtime_policy_test`, PHP-/JS-Syntax.
- Im Ausgangsstand ebenso rot (nicht durch dieses Paket): `offer_block_sector_presentation_test` (doppelt deklarierte Testfunktion) und `monolith_growth_guard_test` (`app/Views/offers/pdf/styles.php`).
- Browser (Playwright, 1440 × 900 und 390 × 844): Browserprüfung, Serverfehler, Namensfehler, Korrektur; Rahmen-/Textfarbe `rgb(180, 35, 24)`, Fokus korrekt, kein horizontaler Überlauf, keine JS-Fehler. Screenshots: `_manual/nachweise/vorlage-leistungsgruppen-pflicht-20261105/`. Die PHP-Warnung `$hasHeaderLogo` im Seitenkopf stammt aus der Test-Fixture und trat bereits vor der Änderung auf.

Performance: keine zusätzlichen Datenbankabfragen im Erfolgsfall; im Fehlerfall dieselben Abfragen wie beim normalen Seitenaufruf (nach Rollback). Keine Messung durchgeführt, keine Verbesserung behauptet.

NIS2-Bezug (eng): Eingaben werden beim erneuten Anzeigen escaped, CSRF-/Rechteprüfung unverändert, keine neuen Rechte oder Routen. Keine Aussage zur NIS2-Konformität.

## Upload, Rückweg, offene Punkte

Upload in der Reihenfolge laut `_manual/vorlage-leistungsgruppen-pflicht-upload.json` (6 Dateien, davon 1 neu). Test und Nachweise nicht hochladen.

Sicherung: `../WeConnect-Sicherungen/20261105-vorlage-leistungsgruppen-pflicht/` (Serverstand = lokaler HEAD per Hashabgleich). Rückweg: die fünf gesicherten Dateien zurückspielen und `app/Services/OfferBlockTemplateFieldException.php` löschen; keine Datenänderung.

Produktiv (05.11.2026, Desktop, Nutzer): Ablehnungen „leere Gruppe“ und „Baustein ohne Gruppe“ blieben am Formular mit erhaltenen Eingaben und roter Markierung; danach Vorlage „Standard Intermodal“ (ID 10, Gruppe Intermodal, 3 Bausteine) gespeichert. Ausgelieferte Assets hashgleich.

Noch offen: Markierung ohne Absenden (ohne jede Gruppe) auf der Produktivseite (Desktop/Mobil) prüfen. Kein produktiver Speichertest ohne konkret freigegebenen Testfall.
