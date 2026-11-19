# Länder-ISO-Korrektur (Migration 519)

Stand 18.11.2026: lokal geprüft und im Projektordner bereitgestellt. **Nicht hochgeladen, nicht ausgeführt.**

## Auftrag

Auftrag des Nutzers (18.11.2026): eine Korrektur-Migration vorbereiten. Länder werden als ISO-3166-Alpha-2-Code gespeichert, so legen es Migration 201 und AGENTS.md fest. Migration 201 korrigierte aber nur die Österreich-Schreibweisen. Aus dem CAS-Import vom 09.07.2026 stehen in `customers.country_code` noch Altkürzel.

## Änderung (je Datensatz belegt, produktiv lesend geprüft)

| alt | neu | Unternehmen | Beleg |
|---|---|---:|---|
| D | DE | 75 | UID-Präfix DE, 70× auch Translogica DE; 1× österreichische UID, aber Translogica und Adresse in Deutschland |
| I | IT | 5 | UID und Translogica |
| B | BE | 2 | UID und Translogica |
| SC | CH | 4 | UID CHE, 1× auch Translogica |
| SL | SI | 3 | UID SI, 1× auch Translogica |
| F, S, NI, UN | FR, SE, NL, HU | je 1 | UID, teils auch Translogica |
| GL | AT | 1 | UID AT und Translogica AT |
| PO | PL | 1 | Łódź 93-231, polnische NIP |

Zusätzlich bekommen 4 Niederlassungen ohne Land ein Land. Sie sind mit Translogica verknüpft, und PLZ und Ort stimmen überein:

| ID | Land |
|---:|---|
| 1257 | DK |
| 1272 | RO |
| 1261 | BE |
| 1310 | HU |

Die übrigen **56 Niederlassungen ohne Land bleiben unverändert**, weil es keinen Beleg gibt. Die Entscheidung dazu ist offen.

Die Migration ändert nur Datensätze, die noch den belegten Altwert bzw. ein leeres Land haben. Sie ist wiederholbar, und parallel geänderte Werte bleiben erhalten.

## Ausführung

1. `519_normalize_cas_country_codes.sql` hochladen und **einzeln ausführen**, nicht mit `tools/migrate.php migrate`.
2. Kontrolle: `SELECT country_code, COUNT(*) FROM customers WHERE CHAR_LENGTH(country_code) <> 2 OR country_code IN (\x27SC\x27,\x27SL\x27,\x27PO\x27,\x27UN\x27,\x27NI\x27,\x27GL\x27) GROUP BY country_code` liefert keine Zeilen.

## Prüfung

`tests/country_code_normalization_519_mariadb_test.php`: isolierte MariaDB, produktiver sql_mode, zweimal ausgeführt. Geprüft:
- alle 95 Unternehmen und 4 Niederlassungen,
- unbeteiligte Datensätze bleiben unverändert,
- ein parallel geänderter Wert bleibt erhalten.

## Sicherung

`../WeConnect-Sicherungen/20261118-laender-iso-korrektur/` enthält die Vorher-Werte aller betroffenen Datensätze, die Belege, `SHA256SUMS` und `LIESMICH.md`.
