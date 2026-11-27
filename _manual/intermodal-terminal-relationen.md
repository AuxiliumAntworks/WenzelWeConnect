# Intermodal-Umschlagplätze: Relationen (angebotene Strecken)

Nutzerauftrag 25.11.2026: Die Seite `/system/settings/intermodal-terminals` wird um die angebotenen
Relationen ergänzt, z. B. „Terminal Batajnica → Terminal Duisburg“. Start und Ziel werden aus den angelegten
Umschlagplätzen gewählt.

## Entscheidungen (Nutzerantworten 25.11.2026)

| Punkt | Entscheidung |
| --- | --- |
| Mandanten | Global für alle Mandanten wie die Umschlagplätze (keine `tenant_id`) |
| Wirkung | Nur Katalog/Übersicht; der Intermodal-Baustein im Angebot bleibt unverändert |
| Richtung | Checkbox „vice versa“ (Anzeige ↔), keine getrennten Einträge je Richtung nötig |
| Felder | Start, Ziel, vice versa, Abfahrten/Frequenz (Freitext), Laufzeit (Freitext), Sortierung, Hinweis, aktiv |
| Hinweis | Textarea mit Editor.js und Variablenauswahl (Variablensatz „Angebotstext“ wie „Vorbelegung Ladungssicherung“). Der Hinweis wird nirgends ausgegeben; eingefügte Variablen bleiben als Platzhalter `{…}` stehen |
| Platzierung | Neuer Abschnitt „Relationen“ unter den Umschlagplätzen, gleiches Muster: Tabelle 2/3, Formular Anlegen/Bearbeiten 1/3, mobil untereinander |
| Terminal löschen | Verhindert, solange eine Relation den Umschlagplatz verwendet (Meldung; Deaktivieren bleibt möglich). Zusätzlich Fremdschlüssel `ON DELETE RESTRICT` |
| Duplikate | Ein Terminalpaar nur einmal; ist „vice versa“ gesetzt, ist auch die Gegenrichtung belegt (gilt in beide Richtungen). Start ≠ Ziel |

## Umsetzung

- Migration `540_intermodal_terminal_relations.sql`: neue Tabelle `offer_intermodal_terminal_relations`
  (eindeutiger Index auf Start/Ziel, zwei Fremdschlüssel auf `offer_intermodal_terminals`). Additiv, wiederholbar,
  keine Änderung an Bestandsdaten. Die 2026-11-05 aus der Oberfläche entfernten Tabellen
  `offer_intermodal_rail_segments`/`offer_intermodal_connections` (Migration 314) werden nicht verwendet.
- `App\Services\IntermodalTerminalRelationCatalog`: Liste (eine Abfrage mit Terminalnamen), feldbezogene Prüfung,
  Speichern mit Duplikatprüfung in derselben Transaktion, Löschen, Nutzungszählung je Umschlagplatz.
  Schemaprüfung nur über `DatabaseSchema::tableExists()`; ohne Migration zeigt die Seite einen Hinweis.
- `OfferSettingsController::intermodalTerminals()`: Formular mit `form=relation` wird an
  `intermodalRelationPost()` übergeben; Prüffehler bleiben mit Eingaben und Feldmeldungen auf der Seite (HTTP 422).
  Audit: `intermodal_terminal_relation.created|updated|deleted`. Keine neue Route, Zugriff wie bisher `offers.templates`.
- Ansicht `app/Views/settings/intermodal-terminals.php`: Abschnitt „Relationen“; inaktive Umschlagplätze sind nur
  wählbar, wenn sie in der bearbeiteten Relation bereits stehen („(inaktiv)“).
- `public/assets/admin/intermodal-terminal-relations.js` (Inhalts-Hash in der URL): globale Pflichtfeldregel –
  rot markieren, `aria-invalid`, Meldung am Feld, Fokus auf das erste fehlerhafte Feld, Markierung nach Korrektur entfernen.

## Ausrichtung an den Designregeln

- Gemeinsames Muster der Seite (Aktionsleiste mit Titel/Untertitel, `w-table-card` mit automatischer Mobilkartenansicht,
  `w-form-panel`). Das Formular steht im 1/3-Panel wie bei den Umschlagplätzen untereinander; eine Zweispaltigkeit
  wäre in dieser Breite nicht lesbar (Nutzerentscheidung „gleiches Muster“).
- Rücksprung unverändert über `page_back_action()` im Seitenkopf (genau einmal, Desktop und Mobil geprüft).
- Fehlerdarstellung: `wc-field__error`, `aria-invalid`/`aria-describedby`, `--wc-color-danger`.
- Leerer Zustand „Noch keine Relationen angelegt.“; zuletzt gespeicherte Zeile mit `wc-record-highlight` und Text
  „Zuletzt gespeichert“.
- Bekannte Grenze: Ein Fehler im Hinweisfeld (nur bei über 60 000 Zeichen) zeigt die Meldung unter dem Editor,
  der Editorrahmen selbst wird nicht rot.

## Prüfungen (lokal, 25.11.2026)

- `tests/intermodal_terminal_relations_mariadb_test.php` (isolierte MariaDB 10.11, eigene Instanz
  `/private/tmp/weconnect-mariadb-501-relations`, weil die gemeinsame Instanz beschädigt war): Migration 540 zweimal,
  Umschlagplätze unverändert, Fremdschlüssel, Pflicht-/Duplikat-/Gegenrichtungsregeln, Bearbeiten, Löschen,
  Rückrollen – grün.
- `php tools/migrate.php migrate --dry-run` gegen leere Test-DB: 540 geplant, keine Fehler.
- `tests/intermodal_terminal_relations_browser_test.cjs` gegen eine lokale Webinstanz mit Produktivschema
  (449 Tabellen, nur Struktur, lesend per `SHOW CREATE TABLE`) und synthetischen Daten: Desktop 1440 px und Mobil
  390 px, leerer Zustand, Pflichtfeldfehler (rot, Fokus, Entfernen nach Korrektur), Start = Ziel, Anlegen mit
  vice versa und Variable, Gegenrichtung abgelehnt (HTTP 422, Eingaben erhalten), Bearbeiten, Löschsperre für
  verwendete Umschlagplätze, Relation löschen, kein horizontaler Überlauf – grün. Vor Migration: Hinweis erscheint,
  Umschlagplätze unverändert nutzbar.
- Regression (Arbeitskopie gegen Ausgangsstand, gleiche Ergebnisse): `intermodal_controller_structure_test`,
  `intermodal_catalog_route_test`, `intermodal_relation_extension_test` grün; `monolith_growth_guard_test` und
  `router_declarative_permissions_test` bereits im Ausgangsstand rot (identische Ausgabe), `tenant_route_policy_test`
  grün; `composer check` grün.
- Nachweise: `_manual/nachweise/intermodal-terminal-relationen-20261125/`.

## Folgepaket 25.11.2026: Rücksprung und Bearbeiten-Button

- Upload-Stand (lesend geprüft 25.11.2026): Paket Relationen vollständig auf dem Server (08:33 UTC), Tabelle
  `offer_intermodal_terminal_relations` vorhanden, also Migration 540 ausgeführt. Produktive Sichtprüfung offen.
- Nutzerentscheidung: Seitenkopf nur noch mit „Zur Intermodal-Übersicht“; die Seite steht in der Ausnahmeliste von
  `App\Admin\SettingsNavigation::backButton()` (automatisches „Zurück zu den Einstellungen“ entfällt nur hier).
- „Bearbeiten“ in beiden Tabellen einzeilig über `uk-text-nowrap` an der Aktionszelle.
- Manifest `intermodal-ruecksprung-button-upload.json`, Sicherung `../WeConnect-Sicherungen/20261125-intermodal-ruecksprung-button/`.

## Offen

- Folgepaket hochladen; produktive Sichtprüfung beider Pakete.

## NIS2 / Sicherheit

Zugriff unverändert über das bestehende Recht `offers.templates` (Sysadmin über die gemeinsame Prüfung), CSRF wie
bisher, Prepared Statements ohne wiederholte Platzhalter, Ausgabe escaped, Auditprotokoll für Anlegen/Ändern/Löschen.
Keine personenbezogenen Daten, keine externen Aufrufe.
