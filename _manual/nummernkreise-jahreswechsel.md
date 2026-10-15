# Automatischer Jahreswechsel der Nummernkreise

Stand 15.10.2026. Nutzerfreigabe: automatische Umschaltung von Angeboten und Kooperationsvereinbarungen; Kundennummern bleiben fortlaufend. Lokal umgesetzt und geprüft. Nutzerupload und Aktivierung am 15.10.2026 bestätigt; Dateien, Jahresstände, produktive Vorschau und inzwischen regulär vergebene Angebotsnummern lesend geprüft. Nachweisgrenzen siehe Abnahmenachtrag.

## Fachliches Verhalten

- Maßgeblich ist der Zeitpunkt der Nummernvergabe in `Europe/Vienna`, nicht ein nachträglich eingegebenes Belegdatum. Beim ersten Vorgang des neuen Kalenderjahres beginnt jeder betroffene Nummernkreis mit 1. Kein Cronjob und kein manueller Jahreswechsel erforderlich.
- Angebote und Kooperationsvereinbarungen zählen getrennt, ebenso die einzelnen Mandanten. Die bereits bestehenden expliziten Legacy- und Mandantenwege bleiben getrennt; dieses Paket aktiviert keine Mandantenumstellung.
- Beispiel: `WEL26-00696` → `WEL27-00001`. Die gespeicherte Nummer eines bestehenden Angebots, einer Kopie mit bereits zugewiesener Nummer oder einer Vereinbarung wird nicht nachträglich geändert. Historische PDFs und Archive bleiben erhalten.
- Kundennummern laufen jahresübergreifend weiter. Eine Vorschau liest ausschließlich; die nächste Nummer wird erst durch den vorhandenen Vergabeweg reserviert.
- Ein vor dem Jahreswechsel geöffnetes Nummerneinstellungsformular erkennt beim Speichern den veralteten Jahresstand. Die bestehende Konfliktmeldung verlangt erneutes Laden. Offene fachliche Angebotsformulare benötigen keinen zusätzlichen Jahreswechsel-Schritt.
- Bestehende manuelle Vorwärtskorrekturen bleiben möglich. Rücksetzen unter bereits vergebene Nummern wird verhindert. Jahresformate müssen `{yy}`, `{yyyy}` oder `{yymm}` enthalten; der alte Legacy-Angebotsformatter unterstützt zusätzlich sein bisheriges ungekapseltes `yy`.

## Technik und Integrität

Die additive Tabelle `number_range_years` speichert Anfangs- und Folgewert je Speicherbereich, Art und Jahr. Bestehende Zähler bleiben als Kompatibilitätsspiegel bestehen. Vergabe und Spiegel werden unter den vorhandenen Zeilensperren in derselben Transaktion geschrieben. Savepoints erhalten äußere Geschäftstransaktionen. Eine Prüfung auf eine zurückgestellte Systemuhr verhindert die Rückkehr in ein bereits abgeschlossenes Nummernkreisjahr.

Migration 446 übernimmt einmalig den aktuellen Zählerstand in das laufende Jahr, ohne ihn auf 1 zu setzen. Wiederholung – auch im Folgejahr – überschreibt keine Jahresstände. Unbenutzte Jahre benötigen keine Zeilen. Die Migration berührt keine Angebots-/Vereinbarungsnummern und keine Kundenzähler. Vorhandene Kooperationstabellen und beide bisherigen Zählerspeicher sind Voraussetzungen; nach Aktivierung führt die Kooperationsvergabe keine implizit commitfähigen Schema-DDLs mehr aus.

Aktuelle Rechte, Sysadmin-Prüfung, Rollenansicht, Mandantenzuordnung, CSRF, Formularsignatur und Einstellungs-Audit bleiben erhalten. Die Jahreskennung fließt in die bestehende Formularversion ein. Keine neuen Routen, Rechte, Runtime-Abhängigkeiten, Secrets, externen URLs oder Jobs.

## Bereitstellung und Aktivierung

Verbindlicher Umfang: [Uploadmanifest](nummernkreise-jahreswechsel-upload.json). Es enthält sieben PHP-Laufzeitdateien und ausschließlich Migration `446_annual_number_sequences.sql`. Tests sind Entwicklungsnachweise und gehören nicht auf den öffentlichen Webserver.

1. Aktuellen Stand der sechs ersetzten PHP-Dateien sowie der betroffenen Zählertabellen sichern. Parallel entstandene Änderungen erneut vergleichen. Konfigurierte Angebots-/Kooperationsformate auf Jahresvariable prüfen; fremde Formate nicht stillschweigend umschreiben. Produktiv lesend gesehen: `WEL{yy}-{number:5}` und `WEL-KV{yy}-{number:5}`.
2. Zuerst `app/Services/AnnualNumberSequence.php`, danach die sechs übrigen PHP-Dateien gemäß Manifest zusammengehörig übertragen. Bis zur Migration bleibt der bisherige fortlaufende Zählermodus aktiv. Übertragene Dateien vollständig prüfen; laufende alte Requests auslaufen lassen, ohne allgemeine Schreibsperre oder erzwungene Abmeldung.
3. Ausschließlich Migration 446 über den vorhandenen Migrationsweg anwenden. Nicht pauschal weitere offene Projektmigrationen starten. Die normale Datenbankverbindung muss die Geschäftszeitzone verwenden; bei direkter SQL-Ausführung die Sitzung vorab passend zu Wien setzen. Keine fest eingetragenen Test- oder beobachteten Live-Zähler übernehmen.
4. Schema und übernommene aktuelle Jahresstände lesend prüfen. Nummerneinstellungen und neue Angebotsvorschau nach normalem Neuladen kontrollieren. Bereits vergebene Nummern stichprobenartig lesend vergleichen. Der Nutzer startet den Upload selbst.
5. Zielsystemabnahme der nächsten regulären Vergabe einschließlich Protokoll und passendem Mandanten durchführen. Keine operativen Datensätze allein zu Testzwecken anlegen, freigeben oder versenden. Ein produktiver Schreibtest benötigt einen konkret autorisierten Testfall.

Es gibt keine neue CSS-/JavaScript-Datei und keine Layoutänderung. Vorhandene View, gemeinsame Komponenten und Kopf-Rücksprung über `page_back_action()` bleiben unverändert. Keine PDF-Layoutänderung.

## Rückweg

Bei einem Anwendungsfehler die gesicherten sechs PHP-Dateien zurückspielen; die zusätzliche Klasse und Jahrestabelle dürfen verbleiben. Die Kompatibilitätszähler enthalten den zuletzt gespeicherten Folgewert, sodass inzwischen vergebene Nummern nicht durch eine Datenbankrücksicherung verloren gehen. Keine historischen Jahreszeilen löschen, keine Zähler blind zurückstellen. Ein Rückweg auf den alten Code deaktiviert den automatischen künftigen Jahreswechsel; vor dem nächsten Jahreswechsel den Fehler beheben. Bei erneuter Aktivierung wird im laufenden Jahr der höhere konsistente Wert aus Jahresstand und Kompatibilitätszähler verwendet. Bei auffälligen Nummern den konkreten Bereich prüfen und nach bestehenden Notfallregeln behandeln, nicht pauschal die produktive Datenbank zurückspielen.

## Nachweise und Grenzen

Isolierte Arbeitskopie ohne Produktionskonfiguration unter `/private/tmp/weconnect-number-year-20261015/work`; MariaDB 10.11 ausschließlich über lokalen Socket, synthetische Daten, Datenverzeichnis-/Instanzmarkerprüfung und deaktivierte Events. Keine Produktivschreib- oder Versandtests.

- Native MariaDB: laufendes Jahr, Wiener Mitternacht mit UTC-Eingang, Folgejahr, übersprungene Jahre, kein Monatsreset, Mandanten-/Arten-Trennung, fortlaufende Kunden, unveränderte Historie, reine Lesevorschau, zukünftiges gespeichertes Jahr, veraltete Formulare, Wiederholung der Migration und Einstellungen/Audit/Savepoint-Rollback bestanden.
- Vier parallele Serien mit insgesamt 160 Vergaben geprüft: Legacy-Angebote, Legacy-Kooperationen, Mandantenangebote und Mandantenkooperationen jeweils eindeutig 1 bis 40. Ein tatsächlich wartender Einstellungsspeicher unter REPEATABLE READ erhält zwischenzeitlich vergebene Nummern.
- Rechtefälle: Sysadmin ohne Einzelgrant, normaler Benutzer, gesperrtes Konto, Superadmin und Rollenentzug. Vorhandener Einstellungs-MariaDB-Test sowie Nummern-, Kopier-, Kooperations-, Formularspeicher-, Formulardaten-, Struktur- und PHP-Runtime-Regressionen bestanden. Der bestehende Kopiertest meldet unverändert fehlendes `wc.email` in seiner Benachrichtigungsfixture; Testausgang erfolgreich.
- Echter lokaler Controller über HTTP: Speichern/Neuladen, CSRF 419, veraltete Version 409, falscher Mandantenbezug 409, ungültige Eingabe 422 und alter unzulässiger Firmen-POST bestanden. Synthetischer Jahreswechsel zeigt Angebot 1, Kooperation 1 und unveränderten Kundenzähler.
- Sichtprüfung der unveränderten Einstellungsformularfläche auf Desktop und 390 px mit vorhandenen View-/CSS-Komponenten. Die isolierte Browserfixture ersetzt Login und globalen Seitenkopf; sie belegt keine produktive Anmeldung, vollständige globale Navigation oder Zielsystemabnahme. Die Angebotsanlage wurde durch Service-Regression geprüft, nicht vollständig produktiv durchgeklickt. Historische PDF-Inhalte werden nicht neu gerendert.
- Die sechs betroffenen vorhandenen Laufzeitdateien wurden lesend über Plesk heruntergeladen und vor Bereitstellung erneut byteweise gegen den lokalen Ausgangsstand verglichen. SFTP-Port 22 war nicht erreichbar; keine Synchronisierungskonfiguration verändert. Der Projektordner enthält weitere unabhängige Änderungen: ausschließlich das Manifest beschreibt dieses Paket.

Reproduzierbare Tests: `php tests/annual_number_sequence_mariadb_test.php` und `python3 tests/annual_number_http_test.py`. Für HTTP die synthetische Fixture `tests/support/annual_number_preview.php` auf der geschützten lokalen Nummerierungs-Testinstanz initialisieren und mit PHP auf `127.0.0.1:8937` starten. Die Fixture darf nicht produktiv betrieben werden.

## Sicherheit, Betrieb und offene Abnahme

Im betroffenen Umfang: Integrität durch Sperren, eindeutige Jahresschlüssel, Kollisionsprüfung und atomare Speicherung; Zugriffsschutz durch bestehende aktuelle Rollen-/Mandantenregeln; Verfügbarkeit durch additive Migration ohne flächigen Datenumbau; Wiederherstellbarkeit durch Zählerspiegel und datenerhaltenden Rückweg. Keine Änderung an MFA, Kryptografie oder Secret-Verwaltung. Abhängigkeiten bleiben unverändert. Jahresanfang/Folgewert und bestehendes Einstellungs-/Geschäftsaudit bleiben nachvollziehbar; ein Jahreswechsel ist kein neuer separater Audit-Ereignistyp.

Am 15.10.2026 geprüfte österreichische Primärquelle: [NISG 2026, insbesondere §§ 2, 24, 32 und 51](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). Europäischer Rahmen: [Richtlinie (EU) 2022/2555, Artikel 20, 21 und 23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de). Konkrete organisatorische Betroffenheit, gesetzliche Übergangsregeln und Verantwortlichkeiten sind betrieblich zu klären; keine NIS2-Konformitätsbehauptung durch diesen Code. Zuständigkeiten, Incident-/Meldewege, Backup und Wiederherstellung siehe [Sicherheit und Notfall](07-sicherheit-und-notfall.md).

Ursprünglich offene Übergabepunkte: Nutzerupload, Migration 446 und Zielsystemprüfung. Aktualisierter Stand siehe folgenden Abnahmenachtrag.


## Abnahmenachtrag 15.10.2026, 12:14 Uhr Europe/Vienna

Nach Nutzerbestätigung „erledigt“ ausschließlich lesend geprüft:

- SFTP wieder erreichbar; alle acht Dateien erneut heruntergeladen. Sämtliche SHA-256-Werte stimmen mit dem freigegebenen Uploadmanifest überein.
- Produktive Datenbank über SSH und eine ausdrücklich schreibgeschützte Transaktion (`START TRANSACTION READ ONLY`) geprüft. Tabelle `number_range_years` vorhanden, acht Jahreszeilen für 2026: Legacy und drei Mandanten, jeweils Angebote/Kooperationen. Damit ist das Aktivierungsschema vorhanden; keine Migration durch den Agenten ausgeführt.
- Aktiver Legacy-Angebotsjahreszähler: Anfangswert 697, Folgewert 700; bisheriger Zählerspiegel ebenfalls 700. Die regulär gespeicherten Angebote `WEL26-00697`, `WEL26-00698`, `WEL26-00699` sind vorhanden. Kooperationen stehen konsistent auf 3, Kunden fortlaufend auf 15758. Die vorbereiteten Mandantenstände bleiben getrennt vom aktiven Legacy-Weg.
- Nummerneinstellungsseite im Zielsystem normal neu geladen: Vorschauen `WEL26-00700`, `WEL-KV26-00003`, `K15758`; keine Rücksetzung bei Aktivierung. Keine Einstellungen gespeichert und keine operativen Testdatensätze angelegt.

Upload und technische Aktivierung bestätigt. Produktive Fortsetzung der Angebotsvergabe und Vorschau lesend belegt. Seit Aktivierung ist anhand des unveränderten Kooperationszählers noch keine neue Kooperationsvergabe nachgewiesen; hierfür gelten weiterhin die bestandenen isolierten Tests. Der tatsächliche Jahreswechsel bleibt in den isolierten Mitternachtstests geprüft und wurde nicht durch Verstellen produktiver Uhrzeit oder Daten simuliert. Eine vollständige erneute Desktop-/Mobil- und Workflowabnahme im Zielsystem wird nicht behauptet; dieses Paket verändert keine View oder Assets.
