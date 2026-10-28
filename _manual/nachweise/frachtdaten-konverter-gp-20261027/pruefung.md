# Umicore: Frachtzahler als Vorlagenwert – 27.10.2026

Lokal umgesetzt und isoliert geprüft, fünf Laufzeitdateien zum Nutzerupload. Keine Online-Schreibzugriffe und keine produktive Abnahme. Read-only SFTP: alle 13 verglichenen Dateien einschließlich aller fünf betroffenen Laufzeitdateien stimmen vor Bereitstellung mit dem lokalen Ausgangsstand überein. Produktiver Datenbankinhalt ist dadurch nicht geprüft.

## Fachlicher Umfang

`umicore-bleidispo` erhält das Feld „Frachtzahler · Geschäftspartnernummer“, Ausgangswert 400056. Der Wert stammt aus der Zuordnung im ursprünglichen HTML-Konverter, nicht aus dem eingelesenen Dokument. Die fachliche Gültigkeit der Nummer in shipping.NET wurde nicht bestätigt. Änderung speichert als Zeichenfolge im bestehenden `freight_converter_templates.values_json`, samt bestehendem atomarem Vorher-/Nachher-Protokoll. Führende Nullen bleiben erhalten; erlaubt sind leer oder 3–12 Ziffern entsprechend der bestehenden GP-Prüfung.

Die Vorschau und beide CSV-Formate nutzen den Vorlagenwert. Leeren entfernt den festen Umicore-Standard, ohne heimlich auf dessen globale Namenszuordnung zurückzufallen. Persönliche DB-Zuordnungen und direkte Vorschaukorrekturen behalten ihren bestehenden Vorrang. Die globale Zuordnung bleibt für andere allgemeine/ältere Namensauflösungen unverändert. Vorlagenänderungen gelten nach erneutem Öffnen des Konverters; historische Exporte und bereits geladene Aufträge bleiben unverändert. Ein geänderter wirksamer GP-Wert wird in der Prüfsignatur berücksichtigt.

Kompatibilität: ältere gespeicherte Umicore-Vorlagen ohne neues Feld erhalten 400056 nur bei unverändertem Auftraggeber. Bei einem abweichenden alten Auftraggeber bleibt dessen bisherige Namensauflösung bis zum expliziten Speichern erhalten; die Verwaltung zeigt einen entsprechenden Hinweis. Kein Umbau anderer Vorlagen.

## Prüfung

- `node tests/freight_converter_test.cjs`: Vorlagenwert, Leeren, persönliche Zuordnung, Altstand, Prüfsignatur sowie bestehende Datums-/CSV-/Parserregressionen erfolgreich.
- `php tests/freight_converter_storage_test.php --audited`: echte lokale MariaDB/AuditedPDO, Speichern/Neu laden/Leeren/Zurücksetzen, führende Nullen, ungültige Werte, alte Datensätze einschließlich geändertem Auftraggeber; bestehende Rollen-, Mandanten-, CAS-, Audit-/Rollback- und Dateispeicherprüfungen erfolgreich.
- `freight_converter_gp_browser.cjs`: echter lokaler Chrome, synthetisches Umicore-XLSX mit zwei Transportzeilen automatisch erkannt; geänderte Nummer 004567 nach DB-Speichern/Neu laden in Vorschau und tatsächlich heruntergeladener 18-Spalten-CSV unverändert. Leeres Feld ergibt fehlende GP-Markierung; Zurücksetzen 400056; normaler Benutzer nur lesend; Client-/Servervalidierung und Fehlerfokus.
- Vorhandene `freight_converter_templates_browser.cjs` und `freight_converter_browser.cjs`: Vorlagen-/Rechte-/Konfliktpfade sowie PDF/XLSX/XLS/CSV/EML/MSG, Handkorrektur, Quellenansicht, 18/26-Spalten-Export und Benutzertrennung erfolgreich.
- Desktop 1440 px und Mobil 390 px visuell geprüft. Gemeinsame wc-section/wc-field/uk-input und vorhandenes Zweispaltenraster, mobil einspaltig; Auftraggeber und Nummer fluchten auf Desktop. Gemeinsamer Rücksprung genau einmal, kein horizontaler Mobilüberlauf. Fehlermeldung mit rotem Rand und Fokus. Screenshots beigefügt; fehlendes Markenlogo ist eine bekannte Grenze der lokalen Fixture. Feste Navigation in gescrollten Ganzseitenbildern kann im Bildinneren erscheinen.
- PHP-/JS-Syntax und strenger Design-System-Audit der geänderten Oberfläche erfolgreich. JSON-Diff enthält ausschließlich die neue Eigenschaft der Umicore-Vorlage. Keine neuen DB-Abfragen, Tabellen, Browserpersistenz oder externen Abhängigkeiten; keine Performanceverbesserung behauptet.

## Sicherheit und Betriebsgrenzen

Bestehende aktuelle Wenzel-/Sysadmin-Berechtigungen, Rollenprüfung in Schreibtransaktion, CSRF/signierter Definitions- und Versionsbezug, CAS und atomare Protokollierung bleiben erhalten und wurden durch die genannten Tests geprüft. Keine neuen Zugriffspfade oder öffentlichen Daten. NIS2-bezogener Umfang bleibt sichere Änderung, Zugriffsschutz und Nachvollziehbarkeit wie im bestehenden Paket; keine Aussage einer rechtlichen oder organisatorischen Konformität. Betriebszuständigkeiten, Backup und Vorfallbehandlung bleiben gemäß Betriebshandbuch.

## Upload und Abnahme

Alle fünf Dateien aus `upload-manifest.json` zusammen hochladen. Keine zusätzliche Migration; vorhandene Basis mit Migrationen 469/470 erforderlich. Aus den vorhandenen Inhalts-Hashes ändern sich die Modul- und Formular-JS-URLs automatisch. Neue Vorlagenseite und Konverter nach normalem Neuladen produktiv prüfen: Nummer sichtbar, Rechte korrekt, neue Asset-URLs. Offene alte Vorlagenformulare wegen verändertem signiertem Definitionsstand neu öffnen. Kein produktiver Schreibtest durchgeführt; shipping.NET-Import, Firefox/Safari und tatsächliche produktive Darstellung bleiben offen. Rückweg: die fünf zusammengehörigen Ausgangsdateien; keine Datenbank zurückspielen, gespeicherte Ereignisse erhalten.
