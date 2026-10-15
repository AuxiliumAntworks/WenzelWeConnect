# PDF-Linienarten – Angebotsvorlagen

**Präzisierung 15.10.2026:** Für Jahresofferte und Tagespreisofferte bleiben Hauptüberschriften ohne Linie; nur Unterüberschriften erhalten die Bausteinlinie. Dies ersetzt die nachfolgend dokumentierte frühere Reichweite. [Korrektur, Uploadumfang und Prüfnachweise](pdf-unterueberschriften-linien.md).

**Erweiterung 15.10.2026:** Linienart 02 gilt gemäß anschließendem Nutzerauftrag jetzt für alle Bausteinüberschriften aller PDF-Offerten, einschließlich Jahresofferte. Die frühere Einschränkung weiter unten dokumentiert den Ausgangsauftrag. Aktueller Umfang und Migration 447: [Bausteinlinien aller Offerten](pdf-bausteinlinien-alle.md). Die gemeinsame Uploadliste wurde aktualisiert.

Stand: 15.10.2026. **Lokal geprüft und an den vorgesehenen relativen Pfaden im Projektordner bereitgestellt.** Der Nutzer hat die Übernahme ausdrücklich ohne abschließenden Serverabgleich freigegeben, nachdem SFTP wiederholt „Connection refused“ lieferte. Kein Upload, keine produktive Migration oder Abnahme erfolgt.

## Bestätigter Umfang

Nur Tagespreisofferte. Die Jahresofferte übernimmt keine Linienzuordnung. Nutzerbestätigungen: Linienart 02 verwenden; gemeint ist die bestehende Linie zwischen Bausteinüberschrift und Inhalt.

- **Trennlinie 01 – GRÜN:** obere und untere Linie am Kundendatenbereich der kombinierten Deckblatt-/Einleitungsausgabe.
- **Trennlinie 02 – Baustein:** vorhandene Linie unter der Überschrift jedes eingebundenen Logistik-Unterbausteins. Im gemeinsamen Renderer betrifft dies Destinationen, Frachtkosten (einschließlich Frachtmatrix, SPOT und Komplettladungs-Preisliste), Laufzeiten, Zusatzleistungen, Lagerlogistik, Intermodale Zustellung, Schiene, Seefracht, Luftfracht sowie Zahlungsbedingungen, wenn dieser Baustein als Logistik-Unterbaustein eingebunden ist. Tatsächliche Überschrift und vorhandene Einbindung bleiben maßgeblich. Keine neue Linie an bisher linienlosen Hauptüberschriften, Tabellenzeilen oder zwischen zwei Bausteinen.
- Beide starten durchgezogen mit **#82BC21 / 0,35 mm**. Farbe und Stärke sind anschließend unabhängig wartbar unter den bestehenden Einstellungen „Design & PDF“ → PDF → Linienarten. Mandantenprofile und Grundwertvererbung werden wiederverwendet.
- Die Tagespreis-PDF-Vorlage erhält zwei gespeicherte Zuordnungen (Kundendaten / Bausteinüberschrift). „Bisherige Linien“ bleibt als Rückweg wählbar. Alte offene Formulare erhalten bestehende Zuordnungen.

## Implementierung und Bestandsschutz

Neuer PdfLineStyleService, bestehender Designparameterkatalog, Controller, Vorlagenwerte und PDF-Views. Kein neuer HTTP-Pfad oder Menüpunkt, keine Frontcontroller-Fachlogik. Gemeinsame wc-form-grid-/wc-field-Komponenten; bestehender gemeinsamer Kopf-Rücksprung über die SettingsNavigation-/Layout-Komponente bleibt erhalten. Keine CSS-/JavaScript-Assetänderung und damit keine neue Cacheversion nötig. Historische gespeicherte PDFs werden nicht umgeschrieben; eingefrorene Mandanten-PDF-Stände verwenden ihre erfassten Werte ohne Live-Abfrage.

Die vorhandene graue Bausteinlinie wurde aus dem Inline-Stil in die gleichwertige gemeinsame CSS-Klasse verschoben, damit mPDF die ausdrücklich gewählte Linienart übernehmen kann. Der synthetische Jahresofferten-Vergleich gegen die vor Änderung gesicherten Originalviews ist pixelgleich.

## Lokale Nachweise

Arbeitskopie: `/private/tmp/weconnect-pdf-lines-20261015/work`; Belege: `/private/tmp/weconnect-pdf-lines-20261015/evidence`.

- `tests/pdf_line_styles_pdf_test.php`: echte mPDF-Ausgabe, beide Linienarten unabhängig in Farbe/Stärke, unveränderte Inhalte, Jahresofferten-Isolation, ungültige Eingaben, eingefrorene Ausgabe ohne Live-Abfrage. Optionaler Originalvergleich mit `WECONNECT_LINE_BASELINE`.
- `tests/pdf_line_styles_geometry_test.py`: 0,35-mm-Linien im Raster, drei grüne Linien in der Tagespreisprobe, getrennte Farben/Stärken in der Sonderprobe, unveränderte Jahresofferten-Pixel und Textinhalte. Zusätzlich Original-/Nachher-Rastervergleich mit Poppler bestanden.
- `tests/pdf_line_styles_native_test.php`: tatsächlicher SimplePdf-Deckblattpfad. Der bestehende native Ersatzrenderer besitzt keine entsprechende formatierte Logistik-Abschnittsausgabe; dafür wird keine neue Bausteinlinien-Parität behauptet.
- `tests/tenant_design_parameters_mariadb_test.php` mit isoliertem, markiertem MariaDB-Testserver: Profilwerte, Speichern/Neuladen, Dezimalkomma, Mandantentrennung, Sysadmin, gesperrte/entzogene Berechtigung, Audit-Rollback und bestehender HTTP-/CSRF-Vertrag bestanden.
- `tests/offer_pdf_template_settings_mariadb_test.php`: zweimalige Migration, tägliche Zuordnung, Jahresoffertenausschluss, ältere Formulare, bewusste Altlinienauswahl, Legacy-Speichern und atomarer Audit-Rollback bestanden.
- Syntax aller 15 PHP-Laufzeitdateien sowie Designsystem-Audit bestanden. Grafikprüfung meldet weiterhin Bestandsbefunde; keine pauschale Richtlinienkonformität behauptet. Unveränderte PHP-8.5-Deprecation in SimplePdf::text bleibt außerhalb dieses Auftrags.
- Abschließende Sichtprüfung am 15.10.2026: finale Design-Einstellungsfläche einschließlich Hilfetext/Vererbung und beide Vorlagenzuordnungen auf Desktop (1200 px) sowie Mobil (375 × 667 px) geprüft. Zweispaltige Eingabekanten und Vererbungsanzeigen fluchten; Mobil einspaltig, Beschriftungen umbrechen und Werte bleiben lesbar. Synthetische Fixture mit dem vorhandenen Kopf-Rücksprung verwendet, keine operativen Formulare verändert.

## Bereitstellungsstatus und offene Abschlusskriterien

- Erledigt: finale lokale Desktop-/Mobil-Sichtprüfung, lokale PDF-/Speicher-/Migrationsprüfungen und erneuter Paketabgleich.
- Nutzerfreigabe am 15.10.2026: „Ja, ohne Serverabgleich bereitstellen“. Dies ist die ausdrückliche Ausnahme zur AGENTS.md-Vorgabe des abschließenden Serververgleichs. Mögliche nur auf dem Server entstandene Änderungen bleiben ungeprüft. Vier früher gelesene Referenzdateien stimmten mit der Ausgangskopie überein.
- Erledigt: genau 16 Laufzeit-/Migrationsdateien in den Projektordner übernommen, bestehende lokale Paralleländerungen erhalten. Migration auf 445 geändert, weil 444 inzwischen durch `444_offer_company_footer_spacing.sql` belegt ist. Finale MariaDB-Prüfung mit 445 bestanden. Ausgangsdateien isoliert unter `/private/tmp/weconnect-pdf-lines-20261015/pre-handoff` gesichert; enger Änderungspatch unter `_docs/pruefnachweise/pdf-linienarten/implementation.patch`.
- Offen: Nutzerupload, Aktivierung und lesende Zielsystemabnahme. Nach normalem Neuladen Linienarten/Zuordnungen kontrollieren und neu erzeugtes Tagespreis-PDF prüfen; Jahresofferte vergleichen. Operative Angebote nicht als Schreib-/Versandtests verwenden.

## Uploadumfang und Aktivierung (im Projektordner bereitgestellt)

16 Dateien gemäß `pdf-linienarten-upload.json`: 15 PHP-Dateien und Migration `445_daily_offer_line_styles.sql`. Nummer 445 war bei Übernahme frei. Bestehende parallele Inhalte der betroffenen Dateien sind Teil der Ausgangskopie; Paket nicht aus Git-HEAD rekonstruieren.

Voraussetzung: bestehende Vorlagen-/Mandantenressourcentabellen und Spalte pdf_cover_layout_json aus dem vorhandenen Migrationsstand. Zuerst vollständige Laufzeitdateien, danach ausschließlich die zu diesem Paket gehörende Migration 445 über den bestehenden Migrationsweg ausführen. Nicht pauschal andere ausstehende Migrationen aktivieren. Die wiederholbare Migration belegt nur fehlende Zuordnungen der Wenzel-Tagespreisvorlagen; eigene explizite Werte bleiben erhalten. Keine Datenbank-Schemaänderung und keine historischen Angebots-/PDF-Änderungen.

Rückweg: Zuordnungen der betroffenen Tagespreisvorlage auf „Bisherige Linien“ setzen. Keine ganze Datenbank zurückspielen. Vor technischem Dateirückweg aktuellen Serverstand sichern und nach zwischenzeitlichen Änderungen abgleichen; alte Einzeldateien nicht blind zurückkopieren.

## Sicherheits- und NIS2-Einordnung

Betroffener Umfang sind validierte Layoutparameter und deren Speicherung. Strikte Hexfarben, begrenzte numerische Breiten, feste Linienauswahl, HTML-Escaping, bestehende CSRF-/signierte Profilformulare und Mandantenzuordnung bleiben wirksam. Legacy-Linienänderungen prüfen die aktuelle aktive Berechtigung innerhalb einer Transaktion und schreiben Einstellung/Audit atomar; globaler Sysadmin verwendet SysadminAccess. Keine neuen externen URLs, Abhängigkeiten, Secrets oder Versandwege. Rechteentzug, Mandantentrennung und Rollback synthetisch geprüft. Historische PDF-Stände bleiben eingefroren.

Offizielle Grundlagen: [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [österreichisches NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). RIS am 15.10.2026 aufgerufen; EUR-Lex lieferte eine technische Zugriffshürde. Keine abschließende rechtliche Betroffenheits- oder Konformitätsprüfung und keine Konformitätsbehauptung. Organisatorische Zuständigkeiten, Vorfall-/Meldeprozesse und Wiederherstellung bleiben gemäß `_manual/07-sicherheit-und-notfall.md` Aufgabe des Betriebs; dieses Layoutpaket verändert sie nicht.

## Nachprüfung: Linie unter dem Kontaktblock

Nutzermeldung 15.10.2026: untere Kontaktblocklinie auf Seite 1 noch grau. Befund: Im normalen Projektordner fehlen PdfLineStyleService und die vorbereitete CSS-Zuordnung weiterhin; das Paket wurde wegen des gescheiterten Serverabgleichs nicht übernommen. Der alte Stil `.cover-combined-intro` ist dort noch 0,15 mm grau. Die vorbereitete Tagespreiszuordnung setzt obere und untere Linie gemeinsam auf Linienart 01; der bestehende Rastertest belegt beide grünen 0,35-mm-Linien. Kein neuer Layoutumfang erforderlich. Erneuter lesender SFTP-Versuch ebenfalls mit „Connection refused“ gescheitert. Alle 16 Paketpfade lokal erneut ohne zwischenzeitliche Änderung gegenüber der Ausgangskopie.

Die ursprüngliche Meldung zur grauen Kontaktblocklinie ist durch Bereitstellung der bereits geprüften Zuordnung adressiert. Die produktive Wirkung folgt erst nach Nutzerupload und Migration 445.
