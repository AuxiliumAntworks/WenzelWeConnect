# Migration 513 – nicht angewendete Teile älterer Migrationen nachziehen

Nutzerauftrag 18.11.2026: Alles aus der Ist-Prüfung ([migrationsstatus-produktion.md](migrationsstatus-produktion.md)), was keine neue Funktion auslöst, nachziehen. Mandantenumfang: alle Mandanten (Nutzerentscheidung 18.11.2026). Zusätzlich ausdrücklich gewählte Grenzfälle: 201, 057, 241/283 und 257. 257 entfällt, siehe unten.

## Inhalt von `513_backfill_missing_migration_effects.sql`

| Herkunft | Änderung | Produktivumfang (lesend geprüft 18.11.2026) |
|---|---|---|
| 094, 240 | Indizes `idx_wenzel_contacts_area/_role/_deleted_at` | 62 Zeilen |
| 135 | Index `idx_intermodal_geocode_updated` | 5 Zeilen |
| 141 | Index `idx_leads_deleted_at` | 1.202 Zeilen |
| 259 | Index `idx_tender_notes_updater` | 95 Zeilen |
| 032 | Spalte `wenzel_contacts.signature_height_px` (INT, Standard 32) | Ohne Wirkung: Der px-Wert dient nur als Rückfall, wenn keine mm-Höhe vorliegt. `signature_height_mm` ist NOT NULL, Standard 8,00, alle 62 Kontakte > 0. |
| 241 | Fremdschlüssel der Antworten auf Verbesserungsvorschläge (Vorschlag: CASCADE, Absender: SET NULL) | 40 Antworten, 0 verwaist |
| 283 | `fk_newsletter_delivery_recipient` CASCADE → SET NULL; `fk_newsletter_campaign_list` RESTRICT → SET NULL | Versandnachweise bleiben erhalten, wenn ein Excel-Listen-Neuimport Empfänger löscht (`NewsletterService.php:500`). Listen mit Kampagnen archiviert der Code ohnehin nur. 603 Versandzeilen, 37 Kampagnen. |
| 046 | Beschreibungstext `offer_number_year` | 1 Zeile, Wert unverändert |
| 201 | `country_code` 'A' → 'AT' | 1 Kunde (5690), 0 Adressen |
| 057 | Altschlüssel `has_ramp/has_forklift/needs_tail_lift` aus `route.destinations`-Instanzen entfernen | 40 Instanzen. Kein Code liest die Schlüssel. `updated_at` bleibt unverändert. |

Nicht enthalten, weil Funktionen aktiviert würden: 064 (Kundenbetreuer-Erinnerung), 085 (Downloadzeitpunkt → Status/Bearbeitungssperre), 289 (Kundenzuordnung von Newsletter-Rückmeldungen), 303 (Shippingnet-Nummer), 384 (Newsletter-Mandantentrennung). Ebenfalls nicht enthalten: 071 und 204/205 (ohne Nutzen bzw. Baustein deaktiviert).

## 257 entfällt (Nutzerentscheidung 18.11.2026, Variante C)

Die Mail-Vorlagen laufen produktiv über die Mandanten-Mailvorlagen (`mail_template_binding` aktiv, `TenantMailTemplateStore`). Der Wert in `offer_settings`, den 257 ändert, wird daher nicht mehr gelesen. Die Mandanten 1, 2 und 3 haben eigene Vorlagen mit dem alten Betreff „Angebot versendet: {offer.number} · {customer.name}“. Die Grundvorlage (0) enthält den Angebotstitel bereits. Wirksam wäre 257 nur durch Änderung der Mandantenvorlagen. Das geht über die ursprüngliche Migration hinaus und betrifft Vorlagen, die je Mandant gepflegt werden. Entscheidung: 257 wird nicht nachgezogen; den Angebotstitel ergänzen die Mandanten bei Bedarf selbst in den Mail-Einstellungen (mit dem dortigen Änderungsverlauf).

## Prüfung (lokal, isolierte MariaDB 10.11)

- Alle Migrationen in eine frische Datenbank nachgespielt.
- Danach den abweichenden Produktivzustand nachgestellt: Indizes, Spalte und FKs aus 241 entfernt, Löschregeln 283 auf CASCADE/RESTRICT gesetzt.
- Synthetische Daten angelegt: Instanz mit und ohne Altschlüssel, Kunde 'A' und 'DE', alte Beschreibung.
- 513 über `MigrationRunner::splitStatements` ausgeführt. Ergebnis von Lauf 1: alle sechs Indizes, Spalte `int(10) unsigned NOT NULL DEFAULT 32`, alle vier FK-Regeln wie vorgesehen, Beschreibung neu, Kunde AT, Altschlüssel entfernt. `updated_at` und die Instanz ohne Altschlüssel blieben unverändert. Laufzeit 677 ms.
- Lauf 2: kein Fehler, Zustand identisch (wiederholbar).
- Der Test fand einen Syntaxfehler (`ADD CONSTRAINT IF NOT EXISTS` → richtig `FOREIGN KEY IF NOT EXISTS`). Er ist behoben.
- Skript: `nachweise/migrationsstatus-20261118/test513.php`.
- Nicht durchgeführt: `tools/migrate.php migrate --dry-run`, weil er die Projekt-`.env` (Produktion) lädt; die Rücksicherungs-SQL wurde nicht ausgeführt.

## Sicherung

`../WeConnect-Sicherungen/20261118-migrationsnachholung/` enthält die vorherigen Daten (40 Instanzen, 1 Kunde, 1 Einstellung), `SHOW CREATE TABLE` der 7 Tabellen, `ruecksicherung.sql`, `LIESMICH.md` und `SHA256SUMS`.

## Ausführung (Nutzer)

1. `_database/migrations/513_backfill_missing_migration_effects.sql` hochladen.
2. Nicht `tools/migrate.php migrate` verwenden, denn das Register ist unvollständig. Den Inhalt von 513 einzeln ausführen.
3. Danach melde ich die lesende Nachprüfung.

Status: im Projektordner bereitgestellt, lokal geprüft, nicht hochgeladen, nicht ausgeführt.
