# Angebots-PDF: Laufzeit der Textvariablen

Stand: 10.10.2026

## Ursache

PDF-Diagnoseprotokoll Angebot 658 (23 Bausteine, 108 Frachtzeilen): 6,4 s bis „PDF HTML ready“, mPDF-Segmente und Ausgabe zusammen rund 1 s. Jeder Textbaustein (Inhalt und Nachtext) baute die vollständige Variablenliste neu auf – inklusive Innendienst/Kundenbetreuer, Signaturen, Abteilungsmetadaten, Mandantensignatur (seit 07.10.), Zahlungsbedingungen und globaler Variablen. Dabei fielen jedes Mal auch Schemaabfragen an.

## Änderung

- `OfferTextVariableService::withRenderCache()`: Während einer PDF-Erzeugung wird die Variablenliste je identischem Angebotsdatensatz, Angebot, Benutzer und Zahlungsbedingungsbedarf nur einmal aufgebaut. Der Zwischenspeicher endet mit der Erzeugung, auch bei Fehlern. Außerhalb der PDF-Erzeugung (Speichern, Mails, Vorschau) ist das Verhalten unverändert.
- `OfferPdfGenerationService::render()` läuft innerhalb dieses Zwischenspeichers (Bestandsweg, Anhang/Download, Kooperations-PDF).
- Kontakt- und Abteilungsauflösung nutzen für Tabellenprüfungen `DatabaseSchema::cachedTableExists()` (speichert nur positive Ergebnisse).

Keine Änderung an Inhalt, Variablenwerten, Layout, Rechten oder Abläufen. Keine Migration, keine Einstellung, keine Aktivierung.

## Prüfung

- Neuer Test `tests/offer_text_variable_render_cache_test.php` (gleiche Ausgabe mit/ohne Cache, Einmalauflösung, Isolation abweichender Angebotsdaten, Cacheende nach Erfolg/Fehler).
- Vorher/Nachher-Vergleich von 164 PDF-, Kontakt-, Signatur- und Variablentests in isolierter Kopie: identische Ergebnisse. 21 bereits vorher fehlschlagende Tests (überwiegend MariaDB-Tests ohne lokale Datenbank) unverändert.
- Lokal keine Datenbank verfügbar: Laufzeitgewinn und PDF-Gleichheit noch nicht gemessen.

## Produktive Messung (10.10.2026, nach Nutzerupload)

Angebot 658: „PDF HTML ready“ 0,803 s statt 6,408 s; gesamter Aufruf rund 3 s statt rund 9 s. HTML-Größe (126 814 Bytes), Seitenzahl (10) und PDF-Größe (574 846 Bytes) unverändert. Warnung zu den Zahlungsbedingungen nur noch einmal je PDF. Offen: visueller Vergleich des PDF durch den Nutzer; verbleibende rund 2 s vor „PDF render start“ (Datenaufbereitung) sind noch nicht aufgeschlüsselt.

## Diagnose der Datenaufbereitung (bereitgestellt 10.10.2026)

Zusätzliche Zeilen `PDF prepare offer <ID>: <Schritt> <Sekunden>s` im bestehenden PDF-Diagnoseprotokoll, nur bei aktivem Schalter unter `/system/system`: `since-request-start` (Anfrage bis nach Zugriffsprüfung, inkl. Bootstrap), `access`, `offer`, `settings`, `contact-children`, `blocks`, `freight`, `rows-presentation`, `rows`, `recipient`, `presentation`. Reine Protokollierung, keine Ausgabeänderung. `OfferPdfGenerationService.php` enthält zusätzlich den bereits hochgeladenen Render-Cache; Uploadliste: `angebots-pdf-diagnose-upload.json`.

## Messung Datenaufbereitung (10.10.2026, nach Nutzerupload)

Angebot 658: Aufbereitung vor „PDF render start“ 1,156 s, davon `rows-presentation` (Kontaktausgabe: Unternehmen, Ansprechpartner je Kontaktbaustein, Auftragskontakt, Unterdrückungsstatus) 0,755 s, `blocks` 0,218 s, alle übrigen Schritte jeweils unter 0,05 s. HTML-Aufbau 0,946 s, mPDF inkl. Ausgabe rund 0,95 s. Gesamter Aufruf rund 3 s. Weitere Optimierung der Kontaktausgabe nur nach gesonderter Entscheidung (fachlich verzweigte Logik, erwarteter Gewinn höchstens rund 0,5–0,7 s).

## Abnahme nach Upload

1. PDF-Diagnoseprotokoll unter `/system/system` aktivieren, `/system/offers/pdf?id=658` öffnen, Zeit bei „PDF HTML ready“ mit 6,408 s vergleichen.
2. Erzeugtes PDF inhaltlich/visuell mit dem bisherigen Stand vergleichen (Signaturen, Ansprechpartner, Anrede, Zahlungsbedingungen, globale Variablen).
3. Diagnoseprotokoll wieder ausschalten.

## Rückweg

Die vier Laufzeitdateien in den vorherigen Stand zurückspielen; keine Daten betroffen.


## 14.10.2026 – Deckblatt und Einleitung je PDF-Vorlage

Unter Bausteinverwaltung → Deckblatt oder Einleitung → Vorlagenreiter wird die Darstellung gespeichert. Grunddaten enthalten weiterhin die bisherigen Bausteinvorgaben. „Einstellung des Einleitungsbausteins“ übernimmt den bisherigen angebotsbezogenen Modus; die beiden „Immer“-Werte sind bei der PDF-Erzeugung verbindlich. Jahresofferte startet nach Migration 417 mit getrennter Ausgabe. Die Vorlageneinstellung gilt auch bei erneuter PDF-Erzeugung aus bestehenden bearbeitbaren Angeboten dieser Vorlage; fertige Dateien und eingefrorene PDF-Stände werden nicht umgeschrieben. Ein Vorlagenwechsel erhält die gespeicherten Bausteinwerte.

[Administration, Upload und Rückweg](pdf-vorlagen-bausteinreiter.md). Migration 414 muss bereits vorhanden sein; 415/416 gehören zu anderen Arbeitspaketen.

## 14.10.2026 – Jahresofferte: Titel und Nummer auf allen PDF-Seiten

Beim Erzeugen einer Jahresofferte stehen „ANGEBOT“ und ihre Angebotsnummer auf jeder Seite an der in der Deckblatt-Vorlageneinstellung gespeicherten oberen und linken Position. Die Nummer übernimmt die dort eingestellte Groß-/Kleinschreibung und Schriftgröße; die Titelgröße folgt der bisherigen PDF-Überschrift. Die Wiederholung wird nur im Deckblatt-Vorlagenreiter der Jahresofferte gepflegt; Migration 423 initialisiert sie nur für Jahresvorlagen ohne Wert. Auch automatisch umgebrochene Seiten reservieren Platz vor dem Inhalt. Die Tagespreisofferte behält ihren bisherigen Aufbau. Bereits gespeicherte PDF-Dateien werden nicht neu geschrieben. Kein Schemawechsel; Bereitstellung der geänderten Rendererdateien und Migration als zusammengehöriges Paket. [Prüfstand und Uploadumfang](jahresofferte-kopfzeile-folgeseiten.md).

## 30.11.2026 – Mandantenweg

Seit der Mandantenumstellung laufen alle Angebots-PDFs über den Mandanten-PDF-Weg. Dessen Laufzeitkorrektur: [angebots-pdf-mandantenweg-laufzeit.md](angebots-pdf-mandantenweg-laufzeit.md).
