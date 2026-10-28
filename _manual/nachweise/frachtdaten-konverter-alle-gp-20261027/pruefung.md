# Frachtzahler-Geschäftspartnernummer in allen Vorlagen – 27.10.2026

## Stand und Umfang

Alle 23 auswählbaren Vorlagen enthalten „Frachtzahler · Geschäftspartnernummer“. 17 bestehende feste Zuordnungen aus GP_NUMMERN wurden in die betreffenden Vorlagendefinitionen übernommen, einschließlich der bereits vorhandenen Umicore-Nummer. Transportex und Hamofa besitzen keine hinterlegte Nummer. Transporeon, die beiden allgemeinen Vorlagen und die Pengg-Excel-Ergänzung starten ohne feste Nummer. Das interne, nicht auswählbare Testformular bleibt unverändert.

Keine Nummer wurde neu recherchiert oder als in shipping.NET verifiziert ausgegeben. Sämtliche anderen Template-Definitionen bleiben inhaltsgleich. Die Erweiterung gilt für Anzeige, bestehende Administratorbearbeitung, Datenbankspeicherung, Vorher-/Nachher-Protokollierung und CSV-Verwendung. Vier Laufzeitdateien zum Nutzerupload, keine weitere Migration; vorhandene Migrationen 469/470 vorausgesetzt. Kein Online-Schreiben.

## Verarbeitung und Kompatibilität

- Fester Auftraggeber: Vorlagenwert wird in Vorschau und CSV verwendet. Ein geleertes Feld unterdrückt die bisherige versteckte Standard-Namenszuordnung dieser festen Vorlage; persönliche GP-Korrekturen bleiben verfügbar.
- Wechselnder Auftraggeber (Transporeon/allgemein): leeres Feld erhält die bisherige dokumentabhängige Namensauflösung einschließlich MM-Holz-Sonderregel. Eine eingetragene Vorlagennummer ersetzt diese Ermittlung. Bereits numerisch vorliegende Auftraggeber und direkte Vorschaukorrekturen bleiben maßgeblich; persönliche GP-Korrekturen haben Vorrang vor der konfigurierten Vorlagennummer.
- Pengg-Excel liefert weiterhin keine eigenen Transportzeilen. Eine eingetragene Nummer wird ausschließlich auf PDF-Aufträge mit tatsächlich passenden Auftrags-/Positionsnummern angewendet. Ohne Treffer kein Einfluss; bei leerem Feld gilt die PDF-Vorlage. Die Zuordnung erfolgt im vorhandenen Nachbearbeitungslauf, ohne zusätzliche Datei- oder Datenbanklesevorgänge.
- Gespeicherte alte Vorlagen ohne GP-Feld bleiben ladbar. Bei unverändertem festen Auftraggeber wird der Ausgangswert ergänzt. Bei geändertem festen Auftraggeber bleibt die bisherige Namensauflösung bis zum ausdrücklichen Speichern erhalten, mit sichtbarem Hinweis. Dies gilt sowohl für fest.auftraggeber als auch Regeln mit typ=fest. Dynamische Vorlagen werden ohne feste Nummer ergänzt. Bestehende gespeicherte GP-Werte werden nicht überschrieben.
- Neue Konverterseiten laden die DB-Werte; offene Seiten und historische Exporte bleiben unverändert. Die vorhandene Prüfsignatur enthält die wirksame GP-Nummer.

## Prüfungen

- PHP-/JavaScript-Syntax und strenger Design-System-Audit der geänderten View erfolgreich.
- `freight_converter_test.cjs`: alle 23 Templates mit Feld, bekannte Ausgangswerte, konfigurierter Wert, Leeren fester Vorlagen, dynamische Namensauflösung, MM-Holz-Sonderregel mit/ohne feste Nummer, numerischer Auftraggeber, persönliche Korrektur, passende/nicht passende Pengg-Ergänzung, Prüfsignatur und Bestandsregressionen erfolgreich.
- `freight_converter_storage_test.php --audited`: echte isolierte MariaDB/AuditedPDO; alte Datensätze für alle 23 Vorlagen ohne GP-Feld, geänderter fester Regel-Auftraggeber, alle 23 Speichern/Neu laden/Zurücksetzen, führende Nullen, ungültige Nummern. Bestehende aktuelle Rechte-, Mandanten-, Revisions-, Protokoll-/Rollback- und Dateispeichertests erfolgreich.
- `freight_converter_all_gp_browser.cjs`: alle 23 Detailansichten auf 1440 und 390 px, exakt ein GP-Feld und gemeinsamer Kopfrücksprung, fluchtende Eingabekanten, kein horizontaler Überlauf; Datenbankspeichern/Neu laden einer allgemeinen Excel-Vorlage, echte XLSX-Datei und tatsächliche 18-/26-Spalten-CSV mit 009876, Zurücksetzen und schreibgeschützter Leser erfolgreich.
- Bestehender Vorlagen-Browsertest: Feldvalidierung/Fokus, lange Inhalte, gemeinsame Aktionen, konkurrierende Formulare, CSRF/signierter Vorlagenbezug, Rollen und tatsächliche PDF-Verarbeitung erfolgreich. Ein Testlauf las die Kataloganzahl vor Abschluss der Navigation (0 statt 23); der Test wartet nun ausdrücklich auf Ziel-URL und Katalogdarstellung und bestand anschließend.
- Bestehende Umicore- und allgemeine Import-/Export-Browserregressionen erfolgreich: PDF/XLSX/XLS/CSV/EML/MSG, Quellenansichten, Handkorrektur, Duplikate, Benutzertrennung, Originaldateiablage und beide CSV-Formate. Keine operativen Daten verwendet.
- Gemeinsame wc-section/wc-field/uk-input, bestehendes zweispaltiges Raster mit mobilem Umbruch und page_back_action bleiben erhalten. Visuell geprüft: feste bekannte/unbekannte Nummer, dynamische Vorlage und Pengg-Ergänzung; Desktop/Mobil-Nachweise beigefügt. Lokale Fixture ersetzt Anmeldung/Datenbank und besitzt kein produktives Markenlogo. Keine produktive Darstellungsabnahme behauptet.

## Zugriff, Betrieb und offene Abnahme

Keine neuen Routen, SQL-Abfragen, Tabellen oder Abhängigkeiten. Bestehende Wenzel-/globale Sysadmin-Prüfung, aktuelle Schreibrechte in der Transaktion, CSRF, signierter Definitions-/Versionsbezug, CAS und atomare Ereignisse bleiben erhalten; Regressionen oben. Keine Browserpersistenz ergänzt. Performance: gleiche mengenbegrenzte Vorlagenabfrage, keine zusätzlichen Datei-/DB-Zugriffe pro Transport; keine Gesamtleistungsverbesserung behauptet.

NIS2-bezogener technischer Umfang bleibt Zugriffsschutz, sichere Änderung und Nachvollziehbarkeit gemäß bestehendem Paket/Betriebshandbuch. Keine neue Aussage zur rechtlichen Betroffenheit oder organisatorischen Konformität. Betriebliche Backup-/Vorfallzuständigkeiten bleiben bestehen.

Read-only SFTP-Abgleich vor Bereitstellung: 13 Dateien einschließlich der vier betroffenen Laufzeitdateien stimmen mit dem lokalen Ausgangsstand überein. Dies belegt den Dateistand, nicht produktive Datensätze. Alle vier Dateien aus upload-manifest.json gemeinsam hochladen; keine zusätzliche Migration. Die vorhandene Modul-URL wird über JSON-/JS-Inhaltshashes erneuert. Alte offene Vorlagenformulare neu öffnen (signierter Definitionsstand geändert). Nach Upload neue Vorlagenansichten und Konverter normal neu laden und produktiv prüfen. Firefox/Safari, echte Kundenlayouts aller Vorlagen und shipping.NET-Testimport bleiben offen. Rückweg: zusammengehörige Ausgangsdateien zurückspielen, keine Datenbank oder historischen Ereignisse zurücksetzen.
