# Kundendokumente: genehmigte Layoutkorrektur

Stand 19.10.2026, 13:48 Uhr: **vom Nutzer hochgeladen, servergleich bestätigt und die genehmigten Layoutkorrekturen produktiv auf Desktop/Mobil abgenommen.** Dokumentbetrieb und Originalablage bleiben im bereits aktivierten Stand.

## Umfang und Muster

Ausdrückliche Nutzerfreigabe: ausschließlich Freigabe-, Versionen- und Kundendokumenttabelle mobil lesbar machen, Kunde/Ansprechpartner ausrichten und Symbolabstand im internen Ansprechpartnerfeld korrigieren. Gemeinsame Muster gemäß `_docs/grafik-und-designregeln.md` („Tabellen und Listen“, „Formulare“): `wc-table--responsive`, `wc-form-grid wc-form-grid--pickers`, `wc-field` und vorhandene Picker-Stile. Die neue opt-in-Klasse `wc-table--auto` erhält Desktop-Spaltenbreiten und den bisherigen Wortumbruch; sie wird nur bei diesen drei Tabellen ergänzt. Bestehende Rücksprünge über `page_back_action()` bleiben unverändert genau im Seitenkopf, keine zusätzliche Rücksprungaktion.

Die vorhandene `company-picker.css` wird nur im Dokumenteditor nach den allgemeinen Eingabestilen erneut mit Inhaltshash geladen; dadurch gilt ihr vorhandener Symbolabstand wieder. Keine neue Bibliothek, kein neuer externer Endpunkt, keine zusätzlichen lokalen Abstandswerte. Die zentrale Design-CSS erhält bereits durch `Layout::staticAssetVersion()` eine neue URL aus ihrem Inhaltshash.

## Uploadumfang und Rückweg

Nur diese vier Laufzeitdateien zusammenhängend hochladen, CSS zuerst:

1. `public/assets/design-system/wc-design-system.css`
2. `app/Views/documents/edit.php`
3. `app/Views/documents/show.php`
4. `app/Views/customers/show.php`

Exakte Prüfsummen: `kundendokumente-layoutkorrektur-upload.json`. Kein Komplettupload des Projektordners, keine SQL-Migration, Aktivierung, Rechteänderung oder erneuter Testversand nötig. Serverdateien am 19.10.2026 um 13:40:21 Europe/Vienna lesend mit der Ausgangskopie abgeglichen; alle vier hashgleich. Projektdateien unmittelbar vor Übernahme nochmals auf Paralleländerungen geprüft.

Vor Nutzerupload die vier aktuellen Serverdateien sichern. Rückweg: nur diese vier Darstellungsdateien auf den gesicherten, zwischenzeitlich abgeglichenen Stand zurücksetzen; keine Datenbank wiederherstellen, keine Mandantenpfade deaktivieren und keine Sicherheitsprüfungen umgehen. Zwischenzeitliche unabhängige Änderungen erhalten. Offene Formulare, Feldnamen, Werte, Aktionen und Signaturen ändern sich nicht.

## Nachweise und Grenzen

Nachweise: `../_docs/mandantenfaehigkeit/kundendokumente-layoutkorrektur-2026-10-19/`.

- Drei PHP-Views syntaxgeprüft. Technische Designprüfung: 20 unveränderte Bestandsbefunde in unberührten Teilen der Kundenansicht, kein neuer Befund; beide Dokumentviews und CSS ohne Befund. Keine pauschale Richtlinienkonformität der gesamten Kundenansicht behauptet.
- Tatsächliche Views bzw. exakter Kundentabellenblock mit synthetischen Daten im lokalen PHP-Harness gerendert, ohne Datenbank und ohne App-Bootstrap. Browserprüfung ausschließlich über CUA, Desktop 1440 × 950 und Mobil 390 × 844 CSS-Pixel; vollständige Formular-/Seitenbilder gesichert. Äußerer Kopf des Edit-/Kundenharness ist vereinfacht; das ersetzt keine Zielsystemprüfung.
- Vorher/Nachher: sämtliche Formularfelder/Werte, Linkziele und Tabelleninhalte identisch; Desktop-Spaltenbreiten aller drei Tabellen identisch. Mobil passen alle beschrifteten Zellen in ihre Breite. Kunde/Ansprechpartner: 0 px Kantenversatz; leeres internes Suchfeld 42 px vorhandener Symbolabstand. Leere/befüllte Auswahl, lange Namen, Fehlerhinweis, Entfernen und erneute interne Auswahl geprüft. Kundenentfernung lässt Kunden-/Kontakt-/Angebotswert leer. Keine fachliche Speicherung ausgelöst.
- Gemeinsame Kopf-Rücksprünge im Quellvergleich unverändert; Desktop/Mobil im lokalen Harness sichtbar. Produktive Navigation und vollständig geladene Assets sind nach Upload erneut zu prüfen.

**Produktive Zielprüfung erledigt (13:43–13:48 Uhr):** Alle vier Serverdateien entsprechen dem Paket. Nach normalem Neuladen kommt `wc-design-system.css?v=9e64a86b97ae`; der Dokumenteditor lädt den vorhandenen Picker-Stil zusätzlich mit `v=8948ec3da1d3e92a`. Kunden-Dokumenttab, Dokumentdetail und Bearbeitung bei gemessenen 1440 × 950 bzw. 390 × 844 CSS-Pixeln vollständig visuell geprüft. Alle Tabellenzellen passen; Kunden-/Kontaktfeldkanten unterscheiden sich nur um rund 0,02 px (Browser-Zoom-Rundung). Vorhandene Auswahl/Entfernen und abhängige Leerung geprüft, anschließend ungespeicherte Werte per Neuladen verworfen. Rücksprung im Kopf navigiert zur Dokumentübersicht. Keine Speicherung, Freigabe oder Mail ausgelöst. Testtab geschlossen und Viewport zurückgesetzt. Nachweise unter `production/`; lange synthetische Namen und erzwungene Fehlerzustände bleiben lokale Tests, keine produktive Fehlerspeicherung.

## Originaldownload und übrige Abnahme

Nutzer hat am 19.10.2026 für Original 1 ausdrücklich „PDF gespeichert und geöffnet“ bestätigt. Damit ist der manuelle Originaldownload erfolgreich abgenommen. Die automatisierte Chrome-Sperre bleibt als separate Prüfgrenze dokumentiert; keine Schutzfunktion geändert. Die frühere öffentliche PDF-Abrufprüfung belegte Serverausgabe, jedoch keinen erfolgreichen Empfang im automatisierten Browser. Öffentlicher Testlink bleibt widerrufen. Keine weiteren produktiven Daten-/Versandaktionen in diesem Paket; letzte dokumentierte Bestandsdatenprüfung bleibt 13:14 Uhr.

## Sicherheit und Betrieb

Risikoumfang im Sinne der projektweiten NIS2-Vorgabe: Darstellung und Cache-Versionierung; Zugriffsschutz, MFA, Mandantentrennung, CSRF, Signaturen, Audit, Transporte und PDF-Renderer bleiben unverändert. Formular-/Linkvergleich und enge opt-in-CSS begrenzen Regressionsrisiken. Reversibler Datei-Rückweg ohne Datenverlust; ausschließlich synthetische lokale Nachweise, keine Secrets im Paket. Organisatorische Pflichten/Meldewege bleiben im Betriebshandbuch 07; keine neue rechtliche Betroffenheit und keine NIS2-Konformitätsbehauptung.


## Ergänzung: Empfangsnachweise bestätigt – 19.10.2026

Der Nutzer bestätigt alle drei Testmails („Ja, alle drei angekommen“) und das öffentliche PDF von BR26-00006-K01412 vor Widerruf („Ja, öffentliches PDF gespeichert und geöffnet“). Zusammen mit dem bereits bestätigten Originaldownload sind die letzten Empfangsnachweise des Kundendokumentpakets erbracht. Manuelle Nutzerprüfung; die Grenzen der automatisierten Browserprüfung bleiben bestehen. Kein weiterer Upload oder Testversand erforderlich. Die WeMail-Postfachabweichung bleibt separat ungeklärt. Maßgeblich: [Abschlussprotokoll](kundendokumente-vollanschluss.md#abschluss-der-kundendokument-abnahme--19102026).
