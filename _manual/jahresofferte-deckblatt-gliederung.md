# Jahresofferte: Deckblattgliederung

Stand 14.10.2026: isoliert umgesetzt, lokal geprüft und zum Nutzerupload bereitgestellt. Noch nicht hochgeladen oder im Zielsystem abgenommen.

## Umfang und Wartung

Nutzerentscheidung: **nur Jahresofferte**. Im bestehenden Deckblatt mit untereinanderstehenden Angaben erscheinen vor dem Angebotstitel die kleine Beschriftung „Angebotstitel“ und eine horizontale Linie, darunter der Titel und bei vorhandenem Projekttitel „Projekttitel: …“ in kleinerer Schrift. Vor den Kundendaten stehen „Kunde“ und eine Linie; das vorhandene Kundenlogo folgt unter der vollständigen Anschrift.

Gemeinsame Muster: `pdf.text.small` (8 pt), bestehende `cover-divider`/`pdf.divider`, vorhandene Titelschrift sowie Logo-Proportionen. Die bestätigten Seiteneckenpositionen und freien 50-mm-Abstände des bisherigen Jahresdeckblatts bleiben gespeichert und wirksam; die neuen Beschriftungen beginnen an den jeweiligen Bereichsanfängen. Projekttitel 10 pt, Angebotstitel weiterhin vorhandene Überschriftengröße. Weitere Deckblattinhalte, Briefpapier, Fußzeile, Kundenkontakte, Mandantengrenzen, Berechtigungen und Versandbedingungen bleiben erhalten. Keine PDF-Archive oder gespeicherten Angebotsdaten werden umgeschrieben.

Bausteinverwaltung → Deckblatt → Jahresofferte → **Deckblattgliederung**: „Beschriftungen und Linien“ oder „Bisherige Darstellung“. Gespeichert in `pdf_cover_layout_json.section_style`; ohne Schlüssel bleibt die bisherige Ausgabe exakt erhalten. Die Einstellung gilt für die Anordnung „Titel und Empfänger untereinander“. Auf der Tagespreisvorlage wird sie nicht angeboten; der Speicherweg lehnt dort die Jahresoption ab. Renderer entscheiden anhand gespeicherter Werte; keine fest hinterlegte Vorlagen-ID. Die bestehende Rechteprüfung, signierte Formularrevision und atomare Auditierung werden wiederverwendet. Alte offene Formulare erhalten den neuen Schlüssel, statt ihn zu löschen; konkurrierende Änderungen werden als Konflikt behandelt.

## Upload und Aktivierung

Exakte Dateien und SHA-256-Werte: [Uploadmanifest](jahresofferte-deckblatt-gliederung-upload.json). Nur die fünf aufgeführten PHP-Dateien plus Migration übertragen; keine Gesamtordnersynchronisierung. Die aktuellen Dateien enthalten bereits bestehende parallele Änderungen; keine älteren Paketstände darüberkopieren.

1. Betroffene Serverdateien und aktuelle Vorlagenwerte privat sichern; vor einem späteren Upload erneut mit zwischenzeitlichen Änderungen vergleichen. Die fünf Serverdateien wurden vor Bereitstellung lesend mit der gesicherten lokalen Ausgangsbasis abgeglichen.
2. Alle fünf PHP-Dateien in Manifestreihenfolge hochladen. Voraussetzungen sind die bereits verwendete Deckblattgeometrie aus Migration 419 und der aktuelle Projektstand der Vorlagenverwaltung.
3. Danach `_database/migrations/439_annual_offer_cover_sections.sql` über den normalen Migrationsweg ausführen. Sie ergänzt ausschließlich bei Wenzel-Jahresvorlagen mit gespeicherter Anordnung `stacked` den bislang fehlenden Schlüssel. Tagesvorlagen, andere Mandanten, ausdrücklich gesetzte Werte und andere Deckblattanordnungen bleiben unverändert. Wiederholbar; keine Schemaänderung, kurze Zeilenaktualisierung, fünf Sekunden InnoDB-Lockwartezeit. Bei Lockfehler später wiederholen, keine allgemeine Schreibsperre.
4. Nach normalem Neuladen die Einstellung sowie einen konkret autorisierten PDF-Prüffall mit und ohne Projekttitel/Logo prüfen. Keine operativen Angebote, Freigaben, Versände oder Kundenlinks allein zum Test verändern. Keine CSS-/JS-Änderung und keine neue Asset-Version erforderlich.

Rückweg: mit aktueller Berechtigung die Deckblattgliederung auf „Bisherige Darstellung“ speichern. Bei notwendigem Coderückbau den gesicherten zusammengehörigen Dateistand unter Erhalt zwischenzeitlicher Änderungen wiederherstellen; vorher neuen JSON-Schlüssel über den kontrollierten Konfigurationsweg entfernen, da ältere Validatoren ihn nicht kennen. Keine Datenbankrücksicherung über neu entstandene Geschäftsdaten. Zuständig: Anwendungs-/Datenbankbetrieb.

## Prüfnachweise

- Reale mPDF-Dateien: Beschriftungen 8 pt, Projekttitel 10 pt kleiner als Angebotstitel; zwei Linien, Reihenfolge von Titel/Projekt/Kunde/Anschrift/Logo, kein doppeltes Logo. Ohne Projekt/Logo keine Ersatzzeilen. Lange Titel und Kundennamen, mehrere Kontakte, Escaping und drei erhaltene Dokumentseiten geprüft.
- Mandanten-PDF aus erfasstem Stand: gleiche Reihenfolge, keine Live-Datenbankabfragen. Historischer Stand ohne neuen Schlüssel sowie nicht konfigurierte Tagesvorlage unverändert.
- Tatsächliche native Notausgabe: Beschriftungen, Linien, optionaler Projektpräfix und Seitenanzahl geprüft. Der vorhandene textbasierte Fallback unterstützt weiterhin kein Kundenlogo und verwendet schwarze Linien; die reguläre mPDF-Ausgabe zeigt das Logo und die gemeinsame grüne Linie. Vorbestehender PHP-Nullable-Deprecation-Hinweis in `SimplePdf::text()` nicht durch diesen Auftrag geändert.
- Isolierte MariaDB: Migration zweimal, eigene Werte/Geometrie und fremde Vorlagen erhalten; Speichern/Neuladen, alte Formulare, ungültige Werte, Konflikt, Sysadmin ohne Mitgliedschaft, normaler Benutzer, gesperrtes Konto, Rollen-/Rechte-/Mitgliedschaftsentzug und Audit-Rollback bestanden.
- Lokaler HTTP-/Chrome-Weg: gesamte Vorlagenfläche bei 1440/390/320 px visuell geprüft; gemeinsames `wc-form-grid`/`wc-field`, fluchtende Feldpaare, ein Rücksprung im gemeinsamen Kopf, kein Seitenüberlauf. Speichern/Neuladen, Fehlzustand und konkurrierende Bearbeitung geprüft. Optionsbezeichnung für Mobilansicht gekürzt; Details bleiben im Hilfetext sichtbar.
- Fünf Laufzeitdateien syntaxgeprüft, bestehende Deckblatt-/Einleitungs-Regressionen erfolgreich. Kein Frontcontroller-Umbau, keine neuen externen URLs oder Abhängigkeiten.

Die synthetische PDF-Vorschau und ausgewählte Bilder liegen unter `_docs/pruefnachweise/jahresofferte-deckblatt-gliederung/`. Regressionstests sind im Uploadmanifest aufgeführt und gehören nicht auf den Webserver.

## NIS2 und offene Abnahme

Im betroffenen Umfang: strikt erlaubte Einstellwerte, HTML-Escaping, unveränderte Mandanten-/Sysadmin-Prüfung, revisionsgeschütztes transaktionales Speichern mit Audit, erhaltene historische Dokumente und datenerhaltender Rückweg. Keine neuen Secrets, Integrationen oder Datenabflüsse. Betriebliche Verantwortlichkeiten und Meldewege bleiben gemäß [Sicherheit und Notfall](07-sicherheit-und-notfall.md).

Offizielle Grundlagen am 14.10.2026 abgeglichen: [NISG 2026, konsolidierte Fassung](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&FassungVom=2026-10-11&Gesetzesnummer=20013065) und [§ 51, Übergangsbestimmungen](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html). Die [NIS2-Richtlinie](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) bleibt Projektgrundlage; erneuter Direktabruf durch technische Vorschaltseite begrenzt. Betreiberbezogene rechtliche Einordnung und organisatorische Pflichten werden durch diese Layoutänderung nicht neu entschieden oder als erfüllt erklärt; keine Konformitätsbehauptung.

**Offen:** Nutzerupload, Migration 439 und Zielsystemabnahme. Abschlusskriterium: im Zielsystem gespeicherte Jahresoption und regulär neu erzeugtes PDF mit beiden Beschriftungen/Linien, optionalem Projektpräfix und Logo unter der Anschrift; Tagespreisofferte unverändert. Produktive Lastmessung und tatsächlicher Zielsystem-PDF-Vergleich stehen aus.


## Folgekorrektur 14.10.2026: gleiche Linienabstände

Nur die bereits bestätigte Jahresofferte: Angebotstitel und Kundenname erhalten unter ihrer Linie denselben Layoutabstand von 2 mm wie die kleine Beschriftung oberhalb. Der bisherige untere Außenabstand wurde in mPDF nicht sichtbar umgesetzt; `padding-bottom:2mm` stellt ihn an der bestehenden gemeinsamen Trennlinie zuverlässig her. Keine neue Vorlagenoption oder Migration. Die native Notausgabe hatte diesen Abstand bereits; sie bleibt unverändert.

Upload ausschließlich `app/Views/offers/pdf/cover-stacked.php` gemäß [Korrekturmanifest](jahresofferte-deckblatt-linienabstand-upload.json), sofern das vorherige Gliederungspaket bereits installiert ist. Vor Upload Serverdatei sichern und zwischenzeitliche Änderungen vergleichen. Rückweg ist nur diese gesicherte Datei; keine Datenänderung. Fremde/parallele Änderungen, insbesondere am Vorlagenspeicherdienst, wurden erhalten.

Lokal: echte PDFs mit Logo/Projekt, ohne optionale Angaben und mit langen Texten visuell geprüft; bestehende PDF-/Mandanten-/Einleitungsregressionen und Syntax bestanden. Pixelprüfung der sichtbaren Freiräume bei 150 dpi: Titel 14 px oberhalb / 17 px unterhalb, Kundenbereich 17 / 15 px; Restunterschiede bis 0,51 mm durch unterschiedliche Schriftmetriken und Rasterung. Vorher scheitert dieselbe Prüfung am zusammengefallenen unteren Abstand (5 px). Keine neue Webformularänderung; erneute Desktop-/Mobilformularprüfung daher nicht erforderlich. NIS2-Bewertung und Schutzprüfungen des ursprünglichen Pakets bleiben maßgeblich; keine Änderung an Zugriffen, Daten, Abhängigkeiten oder Betriebspflichten.

Status: im Projektordner bereitgestellt, nicht durch den Agenten hochgeladen. Offen bleibt die Prüfung des tatsächlich ausgelieferten PDFs nach Nutzerupload. Die aktualisierte synthetische Vorschau liegt im Nachweis-Unterordner `linienabstand/`.
