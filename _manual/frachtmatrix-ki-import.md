# Frachtmatrizenimport mit KI – Übergabe 14.10.2026

Aktueller Stand und Upload: [vereinfachter Prompt und getrennte Zuordnung](frachtmatrix-ki-zuordnung.md). Die nachfolgenden ursprünglichen Prüfangaben sind historisch; aktuelle echte Modellprüfungen und Grenzen stehen im Folgepaket. Vollständiger aktueller Laufzeitumfang: 17 Dateien.

Stand des Grundpakets: beim Abschlussvergleich vollständig auf dem Server nachgewiesen; die zunächst fehlende Schema-JSON-Datei wurde zwischenzeitlich nachgeladen. Auch die [Schema-Korrektur und Screenshot-Erweiterung](frachtmatrix-ki-screenshots.md) ist inzwischen vollständig auf dem Server nachgewiesen. Neuer Folgeauftrag: [flexible Zuordnung, GPT-5.4 mini und Schlüsselquelle](frachtmatrix-ki-flexibel.md); dessen Upload und produktive Abnahme bleiben offen.

## Bedienung und Einstellungen

Im Angebot unter **Frachtkosten erfassen → Excel-Tabelle einfügen** steht **Mit KI erkennen** neben dem bisherigen **Matrix importieren**. Die Erkennung startet ausschließlich durch diesen eigenen Button. Der bisherige direkte Import bleibt erhalten; kein automatischer KI-Aufruf bei Fehlern.

Absender, Lademittel und Preisbasis wie bisher auswählen. Excel-Zellen beziehungsweise CSV/TSV-Text einfügen; alternativ eine CSV-, TSV- oder Textdatei auswählen. Nur eine Quelle verwenden. Auf Folgeauftrag zusätzlich Screenshots als PNG/JPG/WebP; siehe [Ergänzung](frachtmatrix-ki-screenshots.md). Excel-Dateien und PDFs bleiben ausgeschlossen.

Die KI ordnet Originalzellen zu. PHP prüft Zellkoordinaten und Zelltexte, Preise, Staffeln, Zonengeografie und Vollständigkeit und führt die vorhandene Preisberechnung aus. Die Vorschau zeigt die tatsächlich zu speichernden Preise, die Geografie, Hinweise und aufklappbar die Quelltabelle. **Geprüfte Matrix importieren** ersetzt erst nach Bestätigung die Matrix des betroffenen Angebotsbausteins. Es erfolgt dabei kein zweiter Modellaufruf. Fehler erzeugen keinen Teilimport; die Eingaben bleiben für die Rückkehr erhalten.

Unter **Einstellungen → KI-Einstellungen → Frachtmatrizenimport** sind Standardanweisung, Zusatzregeln, Modell, Aktivierung und Anweisungsversionen über die vorhandene Oberfläche wartbar. Grundlage ist Abschnitt 3.1 von `_docs/frachtmatrix-ki-import-prompt.md`. Ein leeres Anweisungsfeld verwendet wieder den Standard. Technische Sicherheitsprüfungen lassen sich über einen Prompt nicht abschalten.

Der gemeinsame OpenAI-Hauptschalter, der vorhandene Schlüssel und die konfigurierte Verarbeitungsregion gelten auch hier. `OpenAiEndpoint` wählt ausschließlich den globalen oder EU-Endpunkt; eine ungültige Region führt zum Fehler, ohne Ausweichaufruf. Die parallele Regionsumstellung bleibt erhalten. Der neue Bereich ist wie die bisherigen Erkennungsprofile standardmäßig freigegeben, verwendet die KI aber nur bei aktivem Hauptschalter, gültigem Zugang und ausdrücklichem Klick.

## Grenzen und sicherer Abbruch

- Maximal 1 MB Eingabe, 2.500 Zeilen, 250 Spalten, 15.000 belegte Zellen, 100 Zonen und 100 Staffeln. Diese technischen Obergrenzen sind keine Zusicherung, dass jede so große Tabelle innerhalb des Modelllimits erkannt wird.
- Fünf Erkennungsversuche je Sitzung/Minute; 5 Sekunden Verbindungsaufbau, maximal 180 Sekunden Anfrage, 4 MB Antwort und 32.768 Ausgabetokens. Abgebrochene oder unvollständige Antworten werden verworfen. Die produktiven Proxy-/PHP-FPM-Zeitlimits sind vor dem Einsatz großer Tabellen zu prüfen; nicht pauschal projektweit erhöhen.
- Vorschauen bleiben 30 Minuten in der eigenen Sitzung, höchstens drei gleichzeitig. Sie sind an Benutzer, Rollenansicht, Impersonation, Arbeitsbereich, Angebot und Baustein gebunden. Angebot oder Matrix nach der Vorschau geändert: erneut erkennen, damit parallele Änderungen nicht überschrieben werden.
- Geprüfte Varianten: Palettenmengen FP/VP, gedrehte Tabellen, wiederholte Zonenblöcke, Lademeter, Palettenobergrenzen mit Komplettladung, Sendungsgewicht mit Zusatzgewicht, Palettengewicht, Paketgewicht, Einzelpreise, IBC-Orte und Paket-Länder mit Rückholer.
- Kein neues fachliches Speicherformat: Gemischte Geografie, Gewichtsintervalle, reguläre Preise je 100 kg, nicht abbildbare Sonderwerte, mehrdeutige Beträge wie `1.250` und nicht zugeordnete Zahlen im Tabellenbereich führen zum Abbruch. Für Palettenobergrenzen und Palettengewicht gelten die vorhandenen Textzonenformate. Paket-Ländermatrizen benötigen die ausdrücklich beschriftete Rückholerspalte des bestehenden Zielformats. WP-Zeilen innerhalb des erkannten Bereichs werden nicht stillschweigend übernommen oder übersprungen, sondern führen zur Rückfrage durch einen Fehlerhinweis.
- Die Erkennung bleibt ein Vorschlag. Exakte Zellprüfung verhindert erfundene Werte, beweist jedoch nicht die fachlich richtige Interpretation beliebiger Quellen oder die Erfassung sämtlicher Tabellen außerhalb des erkannten Bereichs. Daher verbindliche Vorschau und noch offener echter Modelltest.

## Zugriff, Daten und Betrieb

Die bestehende Fracht-Route prüft Anmeldung, Geräte-/Sitzungsschutz, `offers.edit`, Angebotszustand und CSRF vor der Erkennung/Bestätigung. Keine neue öffentliche Route und keine Erweiterung von `public/index.php` oder Übergangs-Handlern. Die neue Controller-/Service-/View-Struktur verwendet den bestehenden Speicherweg. Aktive globale Sysadmins behalten den Vollzugriff über die gemeinsame Live-Prüfung; Konto- und Rechteentzug werden beim Schreiben erneut geprüft. Technisch gesperrte Mandantenpfade werden nicht aktiviert oder über den Legacy-Pfad umgangen.

Übertragen werden ausschließlich die ausdrücklich eingegebene Tabelle einschließlich Kopftexten, die ausgewählte Preisbasis sowie Land und Lademittel. Keine zusätzliche Abfrage von Kundenadressen. `store: false`, keine Werkzeuge, keine Recherche und keine URL aus Tabellenzellen. Vor Eingabe unnötige personenbezogene Kopftexte entfernen. `store: false` ist keine Zusicherung vollständiger Aufbewahrungsfreiheit beim Anbieter; bestehende Vertrags-/Datenkontrollen und EU-Projektfreigaben bleiben Betreiberaufgabe.

Quelltext und Zuordnung liegen vorübergehend im bestehenden serverseitigen Sitzungsspeicher, nicht in URLs oder versteckten Browserfeldern. Serverseitige Session-Aufbewahrung und Zugriffsschutz gelten weiter. Der allgemeine KI-Aufrufnachweis `freight_matrix` enthält nur die bisherigen Metadaten/Tokenwerte. Beim bestätigten Import werden Matrix, Angebotskopie und der inhaltsfreie Audit `freight.matrix.ai.imported` atomar gespeichert. Dieser Audit enthält Akteur, Objekt-IDs, Preisbasis und Quellhash, keine Tabellenpreise, Prompts oder Schlüssel. Kann der Audit nicht gespeichert werden, wird der gesamte KI-Import zurückgerollt.

Keine neue Bibliothek oder Datenbankmigration. Für die spätere Screenshot-Erweiterung zusätzlich PHP-GD erforderlich. Vorhandene PHP-Erweiterungen cURL, mbstring, iconv und PDO sowie lesbare Ressourcen unter `app/Resources/ai/` erforderlich. Aufrufprotokoll-Fallback und Aufbewahrung: [Integrationen](06-integrationen.md). Schlüssel ausschließlich über die vorhandene verschlüsselte Konfiguration beziehungsweise deren `.env`-Anbindung; keine Schlüssel im Paket.

## Prüfnachweise

Isolierte Arbeitskopie außerhalb des Uploadkontexts; keine produktiven Angebotsdaten verändert. Bestehende Serverdateien und Oberfläche vor Implementierung lesend aufgenommen. Vor Übergabe erneut abgeglichen; zwischenzeitlich ausgelieferte Regionswahl in die Arbeitskopie übernommen.

- `freight_matrix_ai_test.php`: zwölf synthetische Layout-/Preisbasisfälle, falsche Zelltexte/-achsen/-werte, doppelte/fehlende Werte, Geografiegrenzen, Abbruch/Refusal/unvollständiges JSON, Grenzen, Datenminimierung, Metadatenlogging und globale/EU-Endpunktwahl.
- `freight_matrix_ai_draft_test.php`: Sysadmin ohne Einzelgrant, normale Rechte, Sperrung/Entzug, Kontextwechsel, fremdes Angebot/Baustein, Manipulation, Ablauf, begrenzte Einmalbestätigung und parallele Änderungen.
- `freight_matrix_ai_controller_test.php`: Vorschau ohne fachliche Schreibwirkung, erhaltene Quelle, ungültige Angaben/Aktionen/Dateien/Tokens und Ratenbegrenzung.
- `freight_matrix_ai_settings_test.php`: Originalprompt, Speichern/Neuladen, getrennte Profile, bereits offene alte Formulare, inaktive Version und Aktivierung.
- `freight_matrix_ai_storage_test.php`: native, socketgebundene lokale MariaDB mit ausschließlich synthetischen Daten; FP/VP/Lademeter, Wiederholung, gespeicherte Preise und Angebotskopie, unbeteiligte Angebote, Audit, Rechteentzug, Manipulation, konkurrierende Änderung und vollständiger Rollback. Bestehender `offer_freight_import_price_basis_test.php` ebenfalls bestanden.
- Bestehende Import-/Feedback-/Zonenregressionen und KI-Einstellungs-/Anweisungs-/Versionstests bestanden. PHP-Syntax und Klassenimporte bestanden; Design-System-Audit für die bestehende Frachtansicht und die neue Vorschau bestanden. Kein Umbau unbeteiligter Bestandsbereiche.
- Browser lokal: gesamtes Importformular vorher/nachher, Desktop 1440 und Mobil 390, leere/befüllte Quelle und lange Namen; mobile Feldpositionen bis einschließlich Quelltextfeld identisch. Vorschau für Paletten und Länder, Fehlerzustand ohne Speicherbutton, Quelltabelle, Prompt/Versionen/Modellwahl geprüft. Gemeinsamer Kopfrücksprung jeweils einmal, `wc-form-grid`, `wc-accordion`, bestehende UIkit-Tabelle/Buttons; keine neuen CSS-/JS-Dateien und keine geänderten Asset-URLs. Lokal gerenderte Tests verwenden die tatsächlichen Views mit synthetischem Seitenrahmen. Browser-POST des lokalen Testformulars wurde von Chrome blockiert; Schreibverhalten separat über Controller- und native Datenbanktests geprüft.

## Uploadumfang und Rückweg

Die exakten **16 Laufzeitdateien** samt SHA-256 stehen in [frachtmatrix-ki-import-upload.json](frachtmatrix-ki-import-upload.json). Nur dieses abgegrenzte Paket übertragen, keinen pauschalen Upload aller Projektänderungen. Ressourcen und neue Klassen/View zuerst, anschließend bestehende Services/Controller und zuletzt `app/Views/offers/freight.php`. Die vorhandene `app/Services/OpenAiEndpoint.php` aus der Regionsumstellung ist Voraussetzung. Tests, Dokumentation und Prüfnachweise bleiben Teil der lokalen Übergabe und benötigen keinen Webupload.

Keine Migration, kein Cronjob und keine Mandanten-Routenumschaltung. Die bereits offene bisherige Importmaske bleibt nutzbar. Nach vollständigem Nutzerupload normal neu laden: Button neben **Matrix importieren**, neuer Reiter in den KI-Einstellungen und bestehende Navigation prüfen. Keine operative Matrix allein zur Abnahme ersetzen.

Bei Störung zunächst nur das Profil **Frachtmatrizenimport** deaktivieren; direkter Import bleibt nutzbar. Dateirückbau nur auf den gesicherten zusammengehörigen Ausgangsstand unter Erhalt neuerer paralleler Änderungen. Bereits bestätigte Imports sind normale gespeicherte Angebotsdaten und werden durch das Abschalten nicht zurückgesetzt. Kein Datenbank-Gesamtrestore. Eine fachlich falsche Matrix nur gezielt am betreffenden Angebot nach Prüfung korrigieren; Audit erhalten.

## Offene Abnahme

1. **Echter Modelltest offen:** Kein freigegebener API-Zugang in der isolierten Testumgebung. Die automatische Freigabeprüfung hat das Lesen des produktiven OpenAI-Schlüssels für diesen Test mangels ausdrücklicher Autorisierung abgelehnt. Keine Umgehung und kein echter Modellaufruf. Abschluss: freigegebener Zugang, ausschließlich synthetische Quellen, dokumentierte korrekte oder sicher abgewiesene Modellantworten einschließlich ausreichend großer Matrix.
2. **Grund- und Screenshot-Paket vollständig ausgeliefert:** Lesender Vergleich bestätigt alle Laufzeitdateien. Das nächste [Folgepaket](frachtmatrix-ki-flexibel.md) für flexible Zuordnung und Schlüsselquelle ist separat bereitgestellt; dessen Nutzerupload und Zielabnahme stehen aus. Keine Übertragung durch den Agenten.
3. **Produktive Oberflächen-/Funktionsabnahme offen:** Neue Seiten nach normalem Laden auf Desktop/Mobil und durch einen ausdrücklich vorgesehenen Testfall prüfen. Besonders reale Webserverzeitlimits, echte KI-Antworten und Rückkehr zur gespeicherten Matrix. Keine uneingeschränkte Fertig- oder Konformitätsmeldung.

## NIS2-Bezug und Zuständigkeiten

Berücksichtigt: risikogerechte sichere Entwicklung, Zugriffsschutz, unveränderte MFA-/Geräteregeln, Kontexttrennung, Secret-Schutz, beschränkte externe Verarbeitung, Ressourcenlimits, atomare Integrität, Audit, wiederholbare Tests und dokumentierter Rückweg. Keine neue Lieferkettenabhängigkeit. Wirksamkeitsnachweise siehe oben; echte Provider-/Zielsystemprüfung bleibt offen.

Offizielle Grundlage: [Richtlinie (EU) 2022/2555, Art. 20/21/23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [österreichisches NISG 2026, RIS-Fassung 14.10.2026](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). Anwendungsbereich nach §§ 24–28 sowie Inkrafttreten und Übergänge nach § 51 müssen betreiberbezogen eingeordnet werden; § 51 sieht für die wesentlichen Bestimmungen neun Monate nach Kundmachung und den folgenden Monatsersten vor. Eine konkrete rechtliche Betroffenheit von Wenzel oder einzelnen Mandanten wird durch dieses technische Paket nicht festgestellt. Keine NIS2-Konformitätsbehauptung.

Administration verantwortet Schlüssel, Providerregion, Modellfreigabe, Limits und Protokollzugriff. Fachverantwortliche prüfen Importvorschauen. Betriebs-/Sicherheitsverantwortliche bewerten bei Datenabfluss, auffälligen Anfragen oder Fehlimporten den Vorfall, sichern relevante Metadaten und wenden die festgelegten Melde-/Eskalationswege aus [Sicherheit und Notfälle](07-sicherheit-und-notfall.md) an. Persönliche Zuständigkeiten, Vertragsprüfung, Aufbewahrung und erforderliche Meldungen bleiben organisatorisch festzulegen; Code ersetzt diese Pflichten nicht.

Aktualisierte Modelltests, ausdrückliche Freigabe synthetischer KI-Aufrufe, Collihinweis-Ausnahme und verbleibende Prüfgrenzen: [Folgepaket 14.10.2026](frachtmatrix-ki-flexibel.md). Frühere Hinweise auf fehlende Testautorisierung beschreiben den damaligen Stand.


## 22.10.2026 – Bestimmungsland je Frachtmatrix

Die Rückfrage zur Destinations-Reihenfolge ist durch die Nutzerentscheidung „Die Angabe des Bestimmungslandes im Baustein Frachtmatrix ändern können“ abgeschlossen. Das Bestimmungsland ist nun je Matrix auswählbar; Direkt- und KI-Import übernehmen es unabhängig vom Absender. Gespeicherte Länderwahl bleibt beim erneuten Laden erhalten. Zonenmodelle mit abweichenden PLZ werden nicht allein wegen gleicher Zonenanzahl wiederverwendet.

Neun Laufzeitdateien lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Der frühere Zwischenpatch wurde durch den tatsächlichen Paketdiff ersetzt; die darin ehemals vorbereitete automatische Destinationsableitung ist nicht Teil des Pakets. Kein Online-Schreiben, keine Migration, keine Änderung an Tarif 120 / Modell 40. Historischer Importweg und produktive Abnahme bleiben offen. Bei bestehenden falschen PLZ ist nach Upload ein erneuter Import mit dem gewählten Bestimmungsland erforderlich.

[Bedienung, Nachweise und offene Abnahme](frachtmatrix-bestimmungsland.md), [Uploadmanifest](frachtmatrix-bestimmungsland-upload.json), [Prüfstand und Dateihashes](nachweise/frachtmatrix-destination-20261022.json), [Paketdiff](nachweise/frachtmatrix-destination-20261022.patch).
