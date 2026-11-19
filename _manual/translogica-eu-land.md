# Translogica-Abgleich: „EU-Land“ (19.11.2026)

Nutzerauftrag 19.11.2026: Das Translogica-Feld „EU-Land“ in WeConnect anlegen und aus der Länderzuordnung berechnen.

## Befund
- In Translogica ist „EU-Land“ ein Kennzeichen des Landes (`Country.IsCountryOfEU`), kein Adressfeld.
- WeConnect führt dasselbe Kennzeichen in den Tarifländern (`freight_countries.is_eu`, Einstellungen → Tarifländer, Migration 077).
  Alle Länder der Kunden und Niederlassungen sind dort eingetragen (prod lesend geprüft 19.11.2026); 56 Niederlassungen haben kein Land.
- Translogica führt San Marino (SM, 4 Adressen) als EU-Land und Malta mit dem Kürzel „M“. Die 27 EU-Staaten in WeConnect sind korrekt.

## Entscheidungen (Nutzer 19.11.2026)
- Live berechnen, kein Datenbankfeld, keine Migration.
- Anzeige nur im Translogica-Abgleich (aufklappbare Detailzeile), bei Haupt- und Niederlassungen, mit TL- und WeConnect-Wert.
- San Marino: WeConnect zeigt „nein“; die bekannte Abweichung zu TL wird nicht markiert (assoziiert, kein EU-Mitglied).
- Alle Mandanten.

## Umsetzung
- `App\Services\CountryEuMembership::codes()` liest die EU-Länder einmal je Seitenaufruf (eine Abfrage).
- `TranslogicaSyncController` übergibt die Liste, `TranslogicaSyncComparison::fieldRows()` füllt damit die WeConnect-Spalte der Zeile „EU-Land“.
  Markierung bei Abweichung wie bei den übrigen Feldern; ohne WeConnect-Land „—“ ohne Markierung; Länder in `TL_EU_KNOWN_DEVIATIONS` (SM) ohne Markierung.
- Fehlt die Länderzuordnung (leere Liste), bleibt die WeConnect-Spalte leer, damit nichts falsch markiert wird.
- Gemeinsames Muster: bestehende Feldtabelle der Detailzeile (`wc-tl-sync__compare`), keine neuen Styles.

## Prüfung
- Tests: `translogica_sync_comparison_test.php` (neuer Abschnitt 16, inkl. SQLite-Test für `CountryEuMembership`), `translogica_sync_vies_test.php`,
  `customer_contact_function_mailbox_test.php`, drei Translogica-MariaDB-Tests, `tools/check-class-imports.php` – alle grün.
- Visuell: Detailzeile mit synthetischen Daten und echtem CSS, Desktop 1280 px und Mobil 390 px, kein horizontaler Scroll
  (`_manual/nachweise/translogica-eu-land-20261119/`). Zielsystem nicht geprüft.

## Upload
Manifest `_manual/translogica-eu-land-upload.json`. Keine Migration. Sicherung: `../WeConnect-Sicherungen/20261119-translogica-eu-land/`.
Status: lokal geprüft, bereitgestellt, nicht hochgeladen.
