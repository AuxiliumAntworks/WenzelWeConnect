# Translogica-Import, Paket A: TL-Nummer je Mandant, Rechnungsadresse, Import-Tabellen

Stand 19.11.2026. Status: lokal geprüft, im Projektordner bereitgestellt, nicht hochgeladen, Migration 527 nicht ausgeführt, nicht produktiv abgenommen. Konzept und Entscheidungen: `_docs/translogica-import-konzept.md`. Gilt für alle Mandanten.

## Inhalt

- **Migration 527** (`527_translogica_import_foundation.sql`, Inhalt einzeln ausführen):
  - `customer_external_ids.tenant_id` mit Index; vorhandene Translogica-Einträge (aus CAS) erhalten den Mandanten Wenzel (tenant_id 1, Nutzerentscheidung). Andere Quellen bleiben ohne Mandant.
  - `is_billing` an `customers` (Hauptadresse) und `customer_addresses`.
  - Tabellen `translogica_import_runs`, `translogica_import_log` (Zeilenprotokoll mit Vor-/Nachwerten) und `translogica_row_decisions` für Paket B/C; noch ohne Nutzung.
- **TL-Nummer je Mandant** (`App\Services\TranslogicaTenantNumbers`, `CustomerExternalMappingService` mit optionalem Mandanten):
  - Kundenformular „Logistik“ und Niederlassungsformular „Translogica“: je Mandant mit Translogica-Firma ein eigenes Feld im Zwei-Spalten-Raster (Nutzerentscheidung: immer alle Mandanten, im Raster weiterlaufend).
  - Änderbar nur der eigene Mandant (Bestandspfad: Bestandsmandant über `TenantLegacyOwner`, Mandantenpfad: Kontextmandant); aktive globale Sysadmins alle (`SysadminAccess`). Andere Mandanten nur lesend mit Hinweis „Nur im Mandanten … änderbar“.
  - Eindeutigkeit „nur bei einer Adresse aktiv“ je Mandant. Leeres Feld deaktiviert nur die Zuordnung dieses Mandanten.
  - Kundenübersicht „Systemnummern“: je Mandant eine Zeile „TL Kundennummer“ mit Mandantenname; die alte TL-Systemnummer (`customer_system_numbers`) wird dann nicht mehr angezeigt und nicht mehr geschrieben (bleibt in der Datenbank).
  - Ohne Migration 527 bleibt das bisherige Einzelfeld (Kompatibilität während des Uploads).
- **Rechnungsadresse**: Kundenformular „Hauptadresse ist Rechnungsadresse“ (volle Breite nach Land/Bundesland), Niederlassungsformular Checkbox „Rechnungsadresse“ unter „Adresstyp“, Badge „Rechnungsadresse“ in der Adressliste (Spalte „Typ“). Darstellung freigegeben 19.11.2026.
- **Testlauf**: Zuordnung über TL-Nummer **und** Mandant (`by_tl_no_tenant`); alte TL-Systemnummern gelten für den Bestandsmandanten.

## Prüfungen

- `tests/translogica_tenant_numbers_mariadb_test.php` (neu): Migration 527 zweimal, Altbestand → Wenzel, Rechte (Bestandspfad, Mandantenkontext, aktiver/inaktiver Sysadmin), Speichern/Laden je Mandant, Eindeutigkeit je Mandant (gleiches Unternehmen erlaubt, anderes Unternehmen im selben Mandanten abgewiesen, anderer Mandant erlaubt), fremder Mandant unverändert, Leeren, zwei Adressen desselben Mandanten abgewiesen, bisheriges Verhalten ohne Mandant, Testlauf-Zuordnung über Nummer + Mandant.
- Migration 527 gegen das produktive Schema (`SHOW CREATE TABLE`, lesend) in der isolierten MariaDB zweimal ausgeführt.
- Regression Kunden-, Umsatz- und Translogica-Tests: siehe `nachweise/translogica-import-paket-a-20261119/regression.txt`.
- Sichtprüfung Desktop 1440 / Mobil 390 mit echtem CSS: Kundenformular (Logistik, Stammdaten), Niederlassungsformular (Kopf, Translogica, langer Inhalt), kein horizontaler Scroll, keine JS-Fehler, Feldpaare fluchten. Zielsystem nicht geprüft.

## Offen / Hinweise

- Umsatzmodul: manuelle Zuordnung (`/system/revenue/mapping-save`) nutzt weiter die Nummer ohne Mandanten; die Zuordnung über Nummer + Mandant kommt mit dem Umsatzteil (Konzept).
- Vor Ausführung von Migration 527 die betroffenen IDs (`source='translogica' AND tenant_id IS NULL`) sichern (wird mit der Übergabe erledigt).
