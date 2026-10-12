# Zusatzleistungen nachträglich aus dem Katalog übernehmen

Stand 08.10.2026: isoliert umgesetzt und lokal geprüft; im normalen Projektordner für den Nutzerupload bereitgestellt. Noch nicht hochgeladen, Zielsystemabnahme offen.

## Verhalten und Umfang

In bereits als Angebotskopie bearbeiteten Zusatzleistungsblöcken erscheint unter den Positionen „Zusatzleistung aus dem Katalog“ mit „Aus Katalog übernehmen“. Beim Laden des Formulars werden die aktuellen aktiven Katalogeinträge mit denselben Regeln wie bei der ersten Übernahme ermittelt: Empfängerland, Frachtart einschließlich bestehendem Matrix-Rückfall sowie Typkategorie Zusatzleistung. Auch nach Erstellung des Angebots angelegte Leistungen sind damit auswählbar. Der Katalog bleibt vollständig innerhalb dieser Filter; bereits verwendete Leistungen werden nicht anhand ihres Titels gesperrt.

Jede bewusste Übernahme hängt eine unabhängige editierbare Kopie an. Bestehende Positionen, individuelle Preise und ungespeicherte Eingaben bleiben stehen. Mehrere Leistungen können nacheinander übernommen, sortiert oder entfernt werden. Persistenz erst mit den bestehenden Baustein-Speicheraktionen; Auswahl alleine und Übernahmebutton senden keine Anfrage. Spätere Katalogänderungen ersetzen die Angebotskopien nicht. Ein leeres Ergebnis deaktiviert Auswahl und Übernahme. „Leistung hinzufügen“ für freie Positionen bleibt erhalten.

Übernommen werden die bestehenden Zeilenfelder einschließlich Preisart, Mindestwert, Beschreibung, Laufzeit, Staffel, Länder und Kategorien. Vorhandene Preisreferenzen und Preishinweise werden zusätzlich als versteckte Formularwerte erhalten, auch nach erneutem Laden und Speichern. Die bestehenden Textarea-Editoren, Länderfelder und sichtbaren Zeilenfelder wurden in diesem Auftrag nicht überarbeitet.

Keine neue Route, Berechtigungsentscheidung, Migration, Aktivierung oder Hintergrundarbeit. Bestehender Angebotszugriff und Speicherweg bleiben zuständig. Keine operativen Angebote geändert, kein Versand, keine Freigabe oder Statusänderung ausgelöst.

## Gestaltung

Geprüfte Referenz: `_docs/grafik-und-designregeln.md`, Abschnitte „Seitenstruktur“, „Akkordeons“, „Button- und Aktionssemantik“, „Formulare“, „Barrierearmut und Bedienbarkeit“ und „Prüfcheckliste“. Die Ergänzung nutzt `wc-form-grid`/`wc-field`, die bestehende `uk-select`-/Button-Darstellung und für importierte Zeilen unverändert `wc-accordion`. Desktop-Auswahl kompakt auf halber Formularbreite, mobil volle Breite; keine neuen CSS-Regeln. Der gemeinsame Rücksprung über `page_back_action()` bleibt genau einmal im Seitenkopf. Tooltip der Auswahl enthält den vollständigen ausgewählten Katalogtext.

## Upload und Rückweg

Die vier Laufzeitdateien aus `zusatzleistungen-kataloguebernahme-upload.json` in dieser Reihenfolge übertragen:

1. `public/assets/admin/offer-service-options.js`
2. `app/Views/offers/service-options/row.php`
3. `app/Views/offers/service-options/edit-form.php`
4. `app/Services/OfferServiceOptionsService.php`

Vor Upload diese vier Serverdateien sichern und zwischenzeitliche Änderungen abgleichen. Sie wurden vor der Umsetzung und unmittelbar vor Bereitstellung lesend per SFTP mit dem lokalen Ausgangsstand verglichen. JavaScript wird wie bisher mit SHA-256-Inhaltsversion eingebunden; normales Neuladen lädt den neuen Stand. Bereits geöffnete alte Formulare behalten ihren bisherigen Speicherweg, ohne neue Pflichtfelder.

Keine Migration oder gesonderte Aktivierung. Den Upload führt der Nutzer aus. Tests, synthetische Vorschauseiten, temporäre Arbeitskopie und lokale Testdaten nicht hochladen. Rückweg: gesicherte vier Dateien gemeinsam wiederherstellen, Service zuerst; gespeicherte Zusatzleistungen sind normale kompatible Angebotskopien und bleiben bestehen. Kein Datenbankrestore.

## Nachweise

- Produktiver Block Angebot 666 / Baustein 9123 vor Änderung nur lesend aufgenommen, Desktop und Mobil einschließlich Kopf-Rücksprung. Vier betroffene Serverdateien hashgleich zum lokalen Ausgangsstand.
- `offer_service_catalog_takeover_test.php`: erst nach Angebotskopie angelegte Leistungen, Länder-/Frachtart-/Typ-/Aktivfilter, allgemeine Länderfreigabe, leeres Ergebnis, unabhängige bestehende Preise, sichere JSON-Ausgabe, vollständiger Feld-Roundtrip einschließlich Referenzen/Hinweisen, SQLite-Speichern/Wiederladen und PDF-Inhalte bestanden.
- `offer_service_options_renderer_test.php`, `offer_service_options_reorder_test.php`, `offer_block_header_back_test.php`, `offer_additional_transit_test.php`, `offer_additional_transit_pdf_test.php` und `tenant_offer_pdf_service_scales_test.php` bestanden; PHP- und JavaScript-Syntax bestanden.
- Isolierte Browserprüfung mit synthetischen Daten: Desktop 1440 px und Mobil 390 px, gesamte geöffnete Leistungsfläche, langer Titel, Prozentpreis/Mindestwert, Anfragepreis, Auswahlwechsel, mehrere Übernahmen, eigene Preisänderung, zweimaliges Speichern/Wiederladen, Entfernen, leere freie Zeile und Tastatursortierung. Bestehende Position und weitere Laufzeiten bleiben erhalten; Hinweise, Kategorien und Preise auch nach wiederholtem Speichern korrekt in der Ausgabe. Kein horizontaler Überlauf. Titel/Laufzeit und Parameter/Preis/Mindestwert fluchten auf Desktop bei 44 px Eingabehöhe; mobil einspaltig. Leerer Katalog sperrt nur die Übernahme. Kopf-Rücksprung unverändert.
- Normales Neuladen: aktuelles Hash-Asset geladen, Auswahl initialisiert, keine Browserwarnungen/-fehler. Lokaler Save-Handler verwendet die bestehende Normalisierung und isoliertes SQLite mit Session-Wiederladen. Kein vollständiger produktiver Controller-/Rechtetest und keine echte Angebots-PDF-Erzeugung für Angebot 666.
- Grafikrichtliniencheck: 468 bestehende repositoryweite Risikosignale, keine Fundstelle in den geänderten Laufzeitdateien. Keine pauschale Konformitätsbehauptung für den Gesamtbestand.

## Offene Arbeitsliste

- **Zielsystemabnahme offen:** Nach Nutzerupload die tatsächlich ausgelieferte Seite bei normalem Neuladen prüfen: korrekte Vorauswahl, neue Katalogeinträge, Auswahl/Übernahme und Hash-Asset auf Desktop/Mobil. Produktives Speichern nur anhand eines konkret beauftragten Falls. Abschlusskriterium: ausgelieferte Ergänzung visuell und funktional nachgewiesen. Lokale Prüfung ist keine produktive Abnahme.
- **Unabhängiger Bestandsbefund:** `offer_service_options_service_test.php` scheitert bereits im unveränderten Projektstand ebenso wie im Paket mit „Offer snapshot unnecessarily loaded the live service catalog“ (Zeile 24). Test prüft die komplette Ausgabe einschließlich nachträglich ergänzter Laufzeiten gegen eine alte Null-Katalogzugriff-Erwartung. Kein Fehler der neuen Katalogauswahl; bestehende Kopien bleiben laut gezielter Regression erhalten. Abschlusskriterium für getrennte Bereinigung: Erwartung mit dem aktuellen Laufzeitenauftrag abgleichen. Test hier nicht abgeschwächt.
