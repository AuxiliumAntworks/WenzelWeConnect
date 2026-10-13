# Angebots-PDF: ungültige ID vor Vorbereitung abweisen

Stand: 12.10.2026. Lokal geprüft, im Projektordner zum Nutzerupload bereitgestellt; noch nicht produktiv abgenommen.

## Befund und Umfang

Der Nutzer meldete `PDF prepare offer 0` nach erfolgreicher Ausgabe von Angebot 695 und bestätigte, dass das PDF normal angezeigt wurde. Ausschließlich lesender Serverabgleich: PDF-Service, Controller, Mandantenadapter, Router, Routen und PDF-Ausgabe entsprachen vor der Änderung sowie vor Bereitstellung dem lokalen Ausgangsstand.

Die auf dem Server gefilterten PDF-Logdaten zeigen einen erfolgreichen Aufruf und einen parallelen Aufruf mit HTTP 404. Beide ursprünglichen URLs enthalten `id=695`. Im Apache-Prozess des fehlgeschlagenen Aufrufs folgt auf die PDF-Ausgabe ein `mod_fcgid`-Fehler mit `Broken pipe` / `ap_pass_brigade`, anschließend die Vorbereitung für ID 0. Das spricht für eine Folgeanfrage der serverseitigen Fehlerbehandlung nach Verbindungsabbruch; die vollständige interne Apache-Weiterleitung ist mit diesen Daten nicht nachgewiesen. Ein fehlerhafter Link ohne ID ist hier nicht belegt. Keine operativen Angebote zur Prüfung geändert oder erneut erzeugt, keine vollständigen Produktivlogs exportiert.

Der belegte Codefehler: `OfferPdfService::streamFromRequest()` wandelte fehlende/ungültige IDs ungeprüft in eine Zahl um und startete damit PDF-Diagnose und Datenabfrage. Erst nach dem Datenbankzugriff wurde ein fehlendes Angebot abgewiesen.

Jetzt wird eine positive ganzzahlige ID vor der PDF-Diagnose und Angebotsdatenabfrage verlangt. Fehlende, leere, nullwertige, negative, nichtnumerische, gemischte, Array- und überlaufende Werte erhalten unmittelbar den bestehenden HTTP-404-Text `Angebot nicht gefunden`. Anmeldung, `offers.view` und Betriebsfreigabe bleiben davor wirksam. Es wird keine ID aus Referer, Sitzung oder ursprünglicher URI rekonstruiert. Eine fremde oder veraltete Angebotsreferenz darf nicht als Ersatz verwendet werden.

Gültige PDF-Aufrufe, Berechtigungsdienste einschließlich Sysadmin-Prüfung, Mandantenadapter, Renderer, PDF-Inhalte, Layout und Diagnose-Schalter bleiben unverändert. Ein tatsächlicher Verbindungsabbruch kann weiterhin als `Broken pipe` im Apache-Protokoll erscheinen; dieser Patch behandelt keine Netzwerkstörung.

## Prüfungen

Isolierte Arbeitskopie außerhalb des Uploadordners, ausschließlich synthetische Testdaten:

- `tests/offer_pdf_request_id_test.php`: 23 Fälle bestanden; vor dem Patch reproduzierbarer Fehler „Invalid ID must not enter PDF diagnostics“. Ungültige IDs stoppen nach Zugriffs-/Betriebsprüfungen, ohne Angebotsdatenzugriff oder PDF-Diagnose. Auch eine ursprüngliche `REQUEST_URI` mit ID führt bei leerem `$_GET` nicht zum Ersatzaufruf.
- Vier gültige Testaufrufe vor/nach der Änderung: identische Antwortbytes, Header, Status, Angebots-/Akteurübergabe, Zugriffsschritte und Diagnose-IDs. Der Request-Test verwendet gezielte Auth-/Daten-/Renderer-Doubles; er ist keine produktive Rechte- oder visuelle PDF-Abnahme.
- Sechs vorhandene Regressionen bestanden: `offer_pdf_new_structure_test.php`, `offer_pdf_generation_service_test.php`, `offer_pdf_data_service_test.php`, `offer_pdf_attachment_service_test.php`, `offer_pdf_download_new_structure_test.php`, `tenant_offer_pdf_structure_test.php`.
- Syntaxprüfung der Laufzeitdatei und beiden neuen Testdateien bestanden.
- Zusätzlich ausgeführter `offer_pdf_settings_service_test.php` scheitert im unveränderten Ausgangsstand und nach der Änderung identisch an „List icon lost the local branding path“. Dieser unabhängige Branding-Test bleibt offen; keine Änderung am Branding vorgenommen.
- Keine Oberflächen-/Layoutänderung; kein visueller Desktop-/Mobilvergleich oder produktiver PDF-Test in diesem Paket.

## Bereitstellung, Abnahme und Rückweg

Gezielt **`app/Services/OfferPdfService.php`** hochladen. Keine Migration, Einstellung, Aktivierung oder Asset-Versionierung erforderlich. Tests, dieses Dokument und `_manual/CHANGELOG.md` gehören zur lokalen Übergabe; Uploadmanifest: `angebots-pdf-ungueltige-id-upload.json`. Parallel vorhandene Änderungen dieser Service-Datei sind in der bereits produktiv identischen Ausgangsbasis enthalten und bleiben erhalten.

Offen: Nutzerupload und anschließende lesende Kontrolle bei regulärer Nutzung, dass gültige PDFs normal erscheinen und keine PDF-Vorbereitung für ID 0 mehr protokolliert wird. Keine künstlichen Verbindungsabbrüche, Freigaben, Versand- oder Schreibtests mit produktiven Angeboten auslösen. Für die Abnahme die Diagnose nur bei Bedarf einschalten, danach wieder ausschalten. Ein erneutes `offer 0` nach nachgewiesenem Dateistand erfordert die Prüfung des tatsächlich geladenen PHP-Standes und weiterer Aufrufwege.

Rückweg: vorherigen Stand dieser einen Datei unter Erhalt zwischenzeitlicher Änderungen wieder bereitstellen; keine Datenbankrücksicherung. Der lokale Ausgangsstand wurde isoliert gesichert und sein Hash im Manifest festgehalten.

## Sicherheits- und NIS2-Bezug

Im betroffenen Umfang: Eingabeprüfung, sichere Wartung, Vermeidung unnötiger PDF-/Datenbankarbeit und unveränderte Zugriffsschranken; keine neue Abhängigkeit, URL, Berechtigung, Secret-Verarbeitung oder Speicherung. Logauswertung serverseitig begrenzt und ohne Ausgabe von IPs, Tokens oder fremden Anfragewerten. Regressionsnachweis und Dateirückweg dokumentiert. Keine Änderung an MFA, Mandantentrennung, Kryptografie, Audit, Backup oder Meldewegen.

Offizielle Grundlagen am 12.10.2026 geprüft: [NIS2, insbesondere Art. 21](https://eur-lex.europa.eu/legal-content/EN-FR/TXT/?uri=CELEX%3A32022L2555), [NISG 2026, §§ 24–28 und 51](https://ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065) und [Bundesamt für Cybersicherheit zu Inkrafttreten/Übergang](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html). Laut Bundesamt vollständig seit 01.10.2026 in Kraft; geforderte Maßnahmen sind ab diesem Zeitpunkt umzusetzen. Die betreiberbezogene Einordnung und organisatorischen Pflichten bleiben gemäß `_manual/07-sicherheit-und-notfall.md` gesondert zu klären. Dieser begrenzte Wartungspatch trifft keine rechtliche Einstufung und behauptet keine NIS2-Konformität.
