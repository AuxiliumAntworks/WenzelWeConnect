# Translogica-Abgleich: Hauptadresse gegen VIES prüfen

**Stand 19.11.2026 (Ist-Prüfung per Hashabgleich und lesender Abfrage, ca. 09:45):** Grundstand hochgeladen (Server-mtime 08:25 UTC), Migration 520 ausgeführt, Warteschlange läuft (165 erledigt, 2027 offen um 09:40). **Nicht hochgeladen** sind der Nachtrag Schwellwerte/Rechnungsadresse und der Nachtrag Live-Status: `TranslogicaViesThresholds.php` fehlt auf dem Server; Controller, Ansicht, CSS, `TranslogicaViesMatch`, `TranslogicaSyncComparison`, `TranslogicaSyncRunService` und `TranslogicaSyncWeConnectData` weichen ab. Nicht produktiv abgenommen. (Korrektur: Diese Notiz meldete vorher „nicht hochgeladen, Migration 520 nicht ausgeführt“.)

## Auftrag und Entscheidungen

Anlass: TL-Nr. 203233 (Agrana Stärke GmbH). Laut UID ist der Firmensitz in 1020 Wien, verrechnet wird nach 3950 Gmünd. Der Testlauf hätte die Wiener Adresse in WeConnect durch Gmünd ersetzt.

Die Entscheidungen des Nutzers (Nr. 21–27 in `_docs/translogica-datenmodell.md`) gelten für **alle Mandanten**:

- **VIES ist maßgeblich**, wo VIES eine Adresse liefert. DE und ES liefern keine, Drittländer sind nicht in VIES.
  - Weicht die TL-Hauptadresse von VIES ab, wird sie **Niederlassung**. Ist sie für den FiBu-Export freigegeben, wird sie zusätzlich **Rechnungsadresse**.
  - Weicht die bisherige WeConnect-Hauptadresse von VIES ab, wird die VIES-Adresse Hauptadresse. Die bisherige Adresse wird Niederlassung.
- **Schreibweise:** Unterscheidet sich die TL-Adresse nur in Groß-/Kleinschreibung von VIES, gilt die TL-Schreibweise. Sonst gilt VIES.
- **Ohne VIES-Adresse:**
  - Bestandskunde am gleichen Ort: Die Hauptadresse wird nach TL aktualisiert.
  - Bestandskunde an einem anderen Ort: Der Sitz bleibt. Die TL-Adresse wird Niederlassung und gegebenenfalls Rechnungsadresse.
- **Neue Unternehmen mit mehreren TL-Nummern zur selben UID** werden ein Unternehmen.
  - Mit VIES-Adresse: Hauptadresse ist die TL-Adresse, die VIES entspricht. Gibt es keine, ist es die VIES-Adresse.
  - Ohne VIES-Adresse: Hauptadresse ist die FiBu-Adresse mit den meisten Rechnungen seit 2022. Ist sie nicht eindeutig, entsteht der Prüffall „Abgleich offen“.
- **VIES noch ausstehend oder Adresse nicht zerlegbar:** Bis zur Prüfung gilt vorläufig die TL-Adresse. Die UID wird über eine Warteschlange erneut geprüft.
- **Schwellwerte (Nutzerauftrag 19.11.2026):** Sie sind in den Einstellungen pflegbar, die Startwerte 92/72 wurden übernommen. Neuer Abschnitt „Schwellwerte VIES-Abgleich“ auf der Seite „Translogica-Abgleich“, Speichern nur durch aktive Sysadmins, mit Protokolleintrag. Der Wert wird global in `offer_settings` (`translogica_vies_thresholds`) gespeichert und gilt ab dem nächsten Testlauf.
  - **Gleich:** gleicher Ort und Straße normalisiert gleich, oder Übereinstimmung ab „Gleich ab“ bei gleichen Hausnummern.
  - **Prüffall:** Übereinstimmung ab „Prüffall ab“. Sonst gilt die Adresse als verschieden.
  - Die vorhandene Ähnlichkeitsberechnung übergeht einstellige Zahlen („Hofer Straße 1“ = „Hofer Straße 6“: 100 %). Abweichende Hausnummern gelten deshalb nie als gleich, höchstens als Prüffall. Die bestehende UID-Prüfung bleibt unverändert.
- **Rechnungsadresse auch an der Hauptadresse (Nutzer 19.11.2026):** Ist die Hauptadresse die für den FiBu-Export freigegebene TL-Adresse, trägt sie zusätzlich „+ Rechnungsadresse“.

Der Testlauf **zeigt nur an**. Er schreibt nichts in Kunden oder Adressen. Der echte Import ist noch nicht gebaut.

## Umsetzung

- **`app/Services/TranslogicaViesMatch.php`** (neu): Vergleichslogik ohne Datenbank. Enthält Land, Zerlegung der VIES-Adresse (`ShippingnetAddressFormatService::text`), Gleichheit, Ähnlichkeit (`VatComparisonService`) und Schreibweise.
- **`app/Services/TranslogicaViesQueue.php`** (neu): VIES-Warteschlange.
  - Je Worker-Aufruf höchstens 15 UIDs bzw. 40 s, mit eigener MariaDB-Sperre.
  - Ergebnisse werden in `customer_vat_checks` gespeichert (`check_source = 'translogica'`, ohne Kunden-ID).
  - Fehlversuche werden wiederholt, zuerst nach 15 Minuten, dann mit jeweils doppeltem Abstand bis höchstens 24 Stunden.
- **`app/Services/TranslogicaViesThresholds.php`** (neu): lädt die Schwellwerte, prüft sie (Gleich ab 1–100, Prüffall ab 0–100 und kleiner als Gleich ab), speichert sie nur für aktive Sysadmins und protokolliert jede Änderung. Ein ungültig gespeicherter Wert fällt auf die Startwerte zurück.
- **`TranslogicaSyncComparison`:** plant die Rollen von Haupt- und Niederlassungsadresse, fasst neue Unternehmen je UID zusammen und führt die neue Kategorie „VIES abweichend“.
- **`TranslogicaSyncRunService`:** Nach jedem Testlauf werden UIDs ohne VIES-Prüfung eingereiht. Der Testlauf selbst fragt VIES nicht ab.
- **`SystemCronService::translogicaSyncWorker`:** arbeitet die Warteschlange im vorhandenen Worker ab. Eine neue Plesk-Aufgabe ist nicht nötig.
- **Ansicht:** umgesetzt wie am 19.11.2026 freigegeben. Neu ist der Kategorie-Button „VIES abweichend“.
  - Unter „Rolle“ stehen: „Hauptadresse aus VIES“, „Hauptadresse bleibt (WeConnect)“, „Hauptadresse über TL-Nr. …“ bzw. „Hauptadresse (vorläufig TL)“, die Zeilen „TL-Adresse: Niederlassung + Rechnungsadresse“ und „Bisherige Hauptadresse: Niederlassung“ sowie die Zustände „VIES-Prüfung ausstehend“, „keine VIES-Adresse (DE/ES/Drittland)“ und „UID laut VIES ungültig“.
  - Unter „Abweichungen und Hinweise“ steht die VIES-Zeile mit Adresse, Übereinstimmung in % und Schreibweise, dazu „Gleiche UID wie TL-Nr. … → ein Unternehmen“.
  - Im Kasten „Letzter Testlauf“ steht neu die Zeile „VIES-Prüfungen: N offen“ (vom Nutzer am 19.11.2026 bestätigt).
  - Neu ist der Abschnitt „Schwellwerte VIES-Abgleich“ vor dem Wochenreport, im Muster des Absender-Formulars: zwei Zahlenfelder nebeneinander, auf Mobil untereinander. Bei ungültigen Werten werden das Feld rot markiert und die Meldung direkt am Feld angezeigt (`aria-invalid`, `aria-describedby`), der Fokus springt auf das erste fehlerhafte Feld, und die Eingaben bleiben erhalten.
- **Live-Status VIES und Warteschlange (Nutzerauftrag 19.11.2026, Nachtrag):** Im Kasten „Letzter Testlauf“ stehen jetzt „VIES-Prüfungen: N offen“ und die neue Zeile „VIES“. Beide werden alle 10 s aktualisiert, solange UIDs offen sind oder ein Testlauf läuft, und pausieren im Hintergrund-Tab. Bei „keine offen“ endet die Aktualisierung. Entscheidungen des Nutzers: nur „offen gesamt“, VIES-Zustand aus den letzten Worker-Versuchen (keine eigene VIES-Abfrage), 10 s, Platz im bestehenden Kasten (keine neue Karte). Der Nachtrag ist eine globale Sysadmin-Seite ohne Mandantenbezug.
  - „VIES“: „erreichbar“ (grün) bzw. „gestört“ (rot, mit letzter Fehlermeldung) nach dem zuletzt bearbeiteten Eintrag sowie „letzte Abfrage TT.MM.JJJJ HH:MM:SS“. Vor dem ersten Versuch steht „noch keine Abfrage“. „VIES-Adresse nicht zerlegbar“ zählt als erreichbar. Haben mehrere Einträge denselben Zeitstempel, entscheidet ein echter Fehler.
  - Technik: `TranslogicaViesQueue::liveStatus()` (eine Abfrage), Darstellung `App\Views\TranslogicaViesStatusRenderer` (für Erstdarstellung und JSON gleich), Endpunkt `GET /system/settings/translogica-sync/vies-status` (`Router::SUPERADMIN` + Sysadmin-Prüfung wie die Seite, `Cache-Control: no-store`, 503 ohne Migration 520). Keine Migration.
  - Last: Der Zähler nutzt `idx_translogica_vies_queue_due`. Für den letzten Versuch werden die Warteschlangenzeilen gelesen (Produktiv 2.192 Zeilen = eine je UID, `EXPLAIN` am 19.11.2026). Je offener Seite gibt es eine Abfrage pro 10 s.
- **Migration 520** (additiv, wiederholbar): Tabelle `translogica_vies_queue` und Index `idx_customer_vat_checks_uid`.

## Upload und Aktivierung

1. Migration `520_translogica_vies_queue.sql` hochladen und **einzeln ausführen**, nicht mit `tools/migrate.php migrate`. Kontrolle: `SHOW TABLES LIKE 'translogica_vies_queue'` liefert 1 Zeile.
2. Die Dateien aus `translogica-vies-abgleich-upload.json` hochladen.
3. Auf der Seite „Translogica-Abgleich“ „Testlauf starten“. Der Lauf reiht die UIDs ohne VIES-Prüfung ein. Der Worker prüft dann etwa 15 pro Minute; für rund 2.300 UIDs sind das etwa 2,5 Stunden.
4. Wenn „VIES-Prüfungen: keine offen“ angezeigt wird, erneut „Testlauf starten“. Danach unter „VIES abweichend“ und „Prüffall“ die Fälle und Prozentwerte durchsehen. Bei Bedarf die Schwellwerte anpassen und den Testlauf wiederholen.

## Prüfungen

- `tests/translogica_sync_vies_test.php`: Länder, Zerlegung, Gleichheit (auch ß/ss und führende Nullen), Schreibweise, Bestandskunde Agrana (Sitz bleibt, Gmünd als Niederlassung + Rechnungsadresse), veraltete Adresse (VIES zieht, bisherige Adresse wird Niederlassung), DE ohne VIES, neue Unternehmen, UID-Gruppen mit und ohne VIES, Gleichstand als Prüffall, ausstehend, ungültig, nicht zerlegbar.
- `tests/translogica_vies_queue_mariadb_test.php` (isolierte MariaDB, AuditedPDO, produktiver `sql_mode`):
  - Migration 520 zweimal ausgeführt
  - Einreihen, Sperre, Höchstzahl, Wiederholung mit wachsendem Abstand
  - Speicherung ohne Kunden-ID, letzte Prüfung je UID
  - Einreihen aus dem Testlauf (DE wird nicht eingereiht), Ergebnisseite mit Kategorie „VIES abweichend“
- Schwellwerte: Zonen, Hausnummer-Schutz, Prüfbereich als Prüffall, niedrige Schwelle; „Rechnungsadresse“ an der Hauptadresse (auch gesperrt und „Sitz bleibt“); MariaDB: Startwerte, kein Speichern ohne Sysadmin bzw. bei inaktivem Konto, Feldprüfung, Rückfall bei defektem Wert, Werte im Laufergebnis.
- Weiterhin grün: `translogica_sync_comparison_test.php`, `translogica_sync_run_mariadb_test.php` (Erwartung um die Kategorie `vies` ergänzt), `translogica_sync_report_mariadb_test.php`, `composer check`.
- Ausgangsstand-Vergleich: `monolith_growth_guard_test.php` ist vorher und nachher mit derselben Meldung rot. `router_declarative_permissions_test.php` und `tenant_route_policy_test.php` brauchen eine Datenbankverbindung und laufen in der Arbeitskopie vorher und nachher nicht. Routen wurden nicht geändert.
- **Laufzeit** (4.000 synthetische Gruppen): Vergleich vorher 0,02 s, nachher 0,11 s; Spitzenspeicher 31,1 → 36,0 MB. Zusätzlich gibt es je Testlauf 2 gebündelte Abfragen (letzte VIES-Prüfung je UID, offene UIDs) und das Einreihen in Blöcken zu 300.
- **Sichtprüfung** mit synthetischen Daten, gerendert aus der echten Ansicht mit den Stylesheets der Anwendung: Desktop 1440 px und Mobil 390 px, ohne horizontalen Überlauf. Nachweise: `_manual/nachweise/translogica-vies-20261119/` (Gesamtseite sowie Schwellwerte normal und mit Feldfehler; Feldpaare und Button fluchten, der rote Rand bleibt im Fokus). Der Seitenkopf mit Rücksprung ist unverändert, kommt aus dem Layout und war hier nur vereinfacht dargestellt.
- **Live-Status (Nachtrag):** MariaDB-Test um `liveStatus()` und den Renderer ergänzt (ohne Migration `null`, „noch keine Abfrage“, gestört mit Fehlertext, erreichbar, „nicht zerlegbar“ = erreichbar). Browserprüfung mit gerenderter echter Ansicht und simuliertem Endpunkt (Playwright, simulierte Uhr): erste Abfrage nach 10 s, Wechsel erreichbar → gestört, 503 lässt die Anzeige stehen, bei „keine offen“ keine weiteren Abfragen. Desktop 1440 px und Mobil 390 px in allen drei Zuständen ohne horizontalen Überlauf. Nachweise: `_manual/nachweise/translogica-vies-live-20261119/`. Die Statusabfrage lief lesend gegen die Produktivdaten (Ergebnis plausibel: 1967 offen). `router_declarative_permissions`/`tenant_route_policy`/`monolith_growth_guard` vorher und nachher mit identischer Ausgabe (ohne Datenbank nicht ausführbar bzw. bekannte Meldung). Nicht geprüft: Pausieren im Hintergrund-Tab (nur im Code), Darstellung im Zielsystem.
- **Nicht geprüft:** echter VIES-Abruf aus dem Worker, Lauf gegen Translogica, Darstellung im Zielsystem.

## Bestandskunden-Vergleich

Auswertung vom 19.11.2026: `WeConnect-Auswertungen/translogica-bestandskunden-vergleich-20261119.xlsx` (Testlauf 1, gespeicherte VIES-Prüfungen, nur gelesen).

Sicherung: `../WeConnect-Sicherungen/20261119-translogica-vies/` (Stand vor dem Grundstand) und `../WeConnect-Sicherungen/20261119-translogica-vies-live-status/` (Serverstand 19.11.2026 von Controller, Ansicht, `routes.php`, `TranslogicaViesQueue.php`), jeweils mit Rücksicherungsanleitung.
