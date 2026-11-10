# Intermodal-Baustein: erweiterte Relationen und Stornogebühren

Stand 05.11.2026 – **lokal geprüft, im Projektordner bereitgestellt, nicht hochgeladen, nicht produktiv
abgenommen.** Konzept und alle Nutzerentscheidungen: `_docs/intermodal-baustein-erweiterung-konzept.md`.
Upload-Umfang: `_manual/intermodal-relationen-upload.json`.

## Umfang (Pakete 1 und 2)

**Baustein „Intermodale Zustellung“ (`intermodal.delivery`)**

- Angebotsvariante je Baustein: **Direkt** (mit Vor-/Nachlauf, bisheriges Verhalten) oder **Neutral**
  (Terminal zu Terminal; Vor- und Nachlauf werden ausgeblendet und beim Speichern entfernt).
- Je Relation: Start-/Zielterminal, **vice versa** (PDF „A ⇄ B“), **Lademittel** aus dem Lademittelkatalog
  (nur aktive Einträge der Kategorie „Intermodal“; ersetzt den Trailer-Freitext), Anzahl, Beladung,
  Beschreibung, **Regellaufzeit** (Freitext).
- **Preise**: beliebig viele Preisvarianten „mit/ohne Fixplatz × load/empty/k. A.“ (Anzeige seit 05.11.2026 „load“/„empty“ statt „beladen“/„unbeladen“), jede Kombination
  einmal. Kein Gesamtpreis (Anzahl × Preis) mehr im PDF.
- **Fixplätze je Werktag** Mo–Fr, Export (Start → Ziel) und Import (Ziel → Start); nur sichtbar und im PDF,
  wenn mindestens ein Preis „mit Fixplatz“ erfasst ist.
- **ADR**: Text und Zuschlag in % vom Relationspreis oder € je Lademittel; Anzeige im PDF je Relation als
  Zuschlagsbetrag je Preis oder als Endpreis inkl. ADR.
- **Enthaltene Leistungen**: Anzahl + Text je Relation; Vorbelegung neuer Relationen aus dem Katalog,
  Ergänzung aus Katalog oder als eigene Leistung, Entfernen.
- **Ladungssicherung** und **Besonderheiten**: Editor.js mit Variablenauswahl je Relation; Variablen werden
  im PDF für Wenzel- und Mandantenangebote aufgelöst.
- **PDF**: Karte und Transportdiagramm entfallen generell, auch bei neu erzeugten PDFs bestehender Angebote.
  Versendete/archivierte PDFs bleiben unverändert. Farben aus dem Mandantendesign.

**Katalog „Enthaltene Leistungen“** – Einstellungen → Intermodal (`/system/settings/intermodal#included-services`),
Berechtigung wie die übrigen Intermodal-Einstellungen (`offers.templates`), gemeinsam für alle Mandanten.
Entfernen deaktiviert den Eintrag (bleibt erhalten). Änderungen wirken nur auf neue Relationen; Angebote
speichern eine eigene Kopie. Speichern wird protokolliert (`intermodal.included_services.saved`).

**Baustein „Stornogebühren Intermodal“** (`intermodal.cancellation_fees`, Migration 484) – Editortyp
„Tabelle“: Einleittext (Editor mit Variablen), Tabelle mit „|“ als Spaltentrenner, Ausleittext. Nur der
Leistungsgruppe Intermodal zugeordnet. Die Standardvorbelegung (Text, Spaltenüberschriften, Zeilen) wird
in den Bausteineinstellungen gepflegt; die Migration legt nur leere Platzhalter an („Spalte 1/2“).

Treibstoffkostenzuschlag: unverändert der bestehende Baustein `surcharge.fuel`, bereits in der
Leistungsgruppe Intermodal verwendbar.

## Entfernte Strecken- und Kartenverwaltung (Nutzerentscheidung 05.11.2026)

Da es keine Karte und kein Transportdiagramm mehr gibt, ist aus der Oberfläche entfernt:

- Einstellungen → Intermodal: Kartendienste, Streckenabschnitte (inkl. Streckensuche/Vorschau),
  Bahnverbindungen (inkl. „Alle Bahnverbindungen erstellen“), Links „PDF-Symbole verwalten“ und „Bahnnetz prüfen“.
  Die Seite enthält nur noch Firmensperre und „Enthaltene Leistungen“; sie setzt keine Bahn-Migration mehr voraus.
- Design → PDF-Ausgabe: Abschnitt „Intermodal-Icons“ (Uploads werden nicht mehr verarbeitet).
- Intermodal-Umschlagplätze: Terminalsuche, „Koordinaten aus Adresse“, Felder Latitude/Longitude und die
  Koordinatenspalte. Speichern lässt gespeicherte Koordinaten unverändert.
- Routen `/system/intermodal/place-search`, `/road-route`, `/geocode`, `/pdf-map-diagnostics`,
  `/system/settings/intermodal/proposal` und `/template`; Controller `IntermodalController`, Diagnoseansicht,
  Skripte `intermodal-settings.js`, `intermodal-rail-geometry.js`, `intermodal-terminal-settings.js`, Teilansicht
  `settings/intermodal-icons.php`.

Unverändert bleiben: Datenbanktabellen (Abschnitte, Verbindungen, Terminals inkl. Koordinaten, Icon-Assets),
gespeicherte Bahnverläufe in Bestandsangeboten (Textausgabe „Bahnverbindung:“ ohne Karte), die zugehörigen
Services ohne HTTP-Zugang sowie die Kartendienste anderer Bereiche (Adresskarte, Entfernungsberechnung).
Auf Nutzerauftrag ebenfalls gelöscht: die bereits vorher nicht mehr eingebundenen Altdateien
`intermodal-form.js`, `intermodal-map.js`, `app/Views/intermodal/map.php` und `IntermodalRenderer::leafletPreviewHtml()`.
Die Terminalseite führt „Zur Intermodal-Übersicht“ jetzt über `page_back_action()` im Seitenkopf (Ziel und Text
unverändert, Desktop/Mobil geprüft). Bestehender, nicht geänderter Befund: Die Terminaltabelle läuft mobil rechts aus.

## Bestand und Übergang

- Bestehende Relationen: Trailer-Text und einzelner Positionspreis werden angezeigt („Bisher gespeichert“,
  Preis als „ohne Fixplatz · k. A.“) und erst beim nächsten Speichern in die neue Struktur übernommen.
  Ohne gewähltes Lademittel bleibt eine solche Relation speicherbar.
- Vor dem Upload geöffnete Formulare (alter Aufbau) bleiben speicherbar; der Positionspreis wird übernommen.
- Ein deaktiviertes Lademittel bleibt für bereits zugeordnete Relationen speicherbar (gespeicherte Bezeichnung).
- Produktiv geprüft (lesend, 05.11.2026): 29 Instanzen `intermodal.delivery`, davon eine mit Relationsdaten
  (Angebot 486, Instanz 7340); keine mit Regellaufzeit. Deren PDF ändert sich bei Neuerzeugung (ohne Diagramm,
  ohne Gesamtpreis) – vom Nutzer so entschieden.

## Voraussetzung nach dem Upload (Daten, durch den Nutzer)

Im Lademittelkatalog ist produktiv nur „Sonderformat“ der Kategorie „Intermodal“ zugeordnet (lesend geprüft
05.11.2026). Für neue Relationen ist ein Lademittel Pflicht: Intermodal-Lademittel (z. B. Sattelauflieger
kranbar, Container, Wechselbrücke) unter Einstellungen → Lademittel anlegen bzw. der Kategorie „Intermodal“
zuordnen. Katalog „Enthaltene Leistungen“ und Vorbelegung „Stornogebühren Intermodal“ pflegen.

## Migrationen

- `483_intermodal_included_services.sql` – neue Tabelle `offer_intermodal_included_services` (additiv).
  Ohne Migration zeigt die Einstellungsseite einen Hinweis; der Baustein funktioniert ohne Katalog.
- `484_intermodal_cancellation_fees_block.sql` – neuer Bausteinkatalogeintrag (additiv, legt nur an, wenn
  der Code fehlt; bestehende Pflege wird nie überschrieben).

Beide auf isolierter MariaDB 10.11 mit der Produktivstruktur von `offer_blocks` zweifach ausgeführt
(`tests/intermodal_relation_migrations_mariadb_test.php`). Keine Datenänderung an Bestandszeilen →
keine Datensicherung erforderlich.

## Technik

- Daten/Prüfung: `App\Services\IntermodalRelationData`; Speichern über `IntermodalQuickEntryService`.
- Katalog: `App\Services\IntermodalIncludedServiceCatalog`.
- Formular: `app/Views/intermodal/form.php`, `relation.php`, `price-row.php`, `service-row.php`,
  `public/assets/admin/intermodal-relations.js|css` (Inhaltsversion per Hash).
- PDF: `App\Views\IntermodalRelationPdfRenderer`; Variablentexte über einen übergebenen Renderer
  (`OfferContentRenderer::htmlForPdf` bzw. `TenantOfferPdfText::render`).
- `editorjs-init.js`: neue Funktion `window.WenzelEditorJs.init(bereich)` für nachträglich eingefügte
  Textfelder; bestehendes Lade-/Speicherverhalten unverändert.

## Prüfungen (lokal, 05.11.2026)

- `php tests/intermodal_relation_extension_test.php` – Formular, Speichern, Prüfungen, Katalog, PDF, Text.
- `php tests/intermodal_relation_migrations_mariadb_test.php` – Migrationen 483/484 auf MariaDB.
- `php tests/tenant_offer_pdf_intermodal_test.php` – Mandanten-PDF inkl. mPDF, Variablen, keine Live-Abfragen.
- `php tests/intermodal_quick_entry_test.php` (angepasst: kein Gesamtpreis mehr).
- `node tests/intermodal_relation_extension_browser_test.js` und `node tests/intermodal_fixed_browser_test.js`
  (angepasst) mit Playwright 1.63 – Bedienung, Editor in neuen Relationen, Fluchten, Desktop 1440/Mobil 390.
- Regressionsvergleich 121 PHP-Tests (Intermodal, PDF, Editor, Einstellungen, Architekturwächter): gleiches
  Ergebnis wie der Ausgangsstand ohne diese Änderungen (88 grün, übrige bereits vorher rot); 9 Browsertests auf
  dem gemeinsamen Gerüst: gleich.
- Angepasst an die Entfernung: `intermodal_controller_structure_test.php` (Routen/Controller entfernt,
  Koordinaten bleiben), `intermodal_connection_generation_test.php`, `intermodal_diagram_icons_test.php`
  (Uploads ignoriert, Standardsymbole unverändert); entfernt: `intermodal_diagram_settings_browser_test.js`
  mit Gerüst `support/intermodal_diagram_settings_page.php` (prüfte nur die entfernte Icon-Pflege).

Nicht geprüft: Darstellung im tatsächlich ausgelieferten System (erst nach Upload), Wenzel-PDF-Weg über mPDF
(HTML identisch zum geprüften Mandantenweg, nur Farbquelle verschieden), echter Mehrbenutzerbetrieb.
Der zeitweise rote Abschnitt „Bahnstrecken-Suche“ in `intermodal_fixed_browser_test.js` ist mit der Funktion
entfallen; der Test prüft jetzt die verbliebene Einstellungsseite (danach 4/4 Läufe grün).

## Rücksicherung

Sicherung: `../WeConnect-Sicherungen/20261105-intermodal-relationen/` (28 Serverdateien, SHA-256, Anleitung).
Dateien zurückspielen (auch die neun gelöschten), die neuen Dateien entfernen. Tabelle aus 483 kann bleiben. Baustein aus 484 nicht
löschen, wenn er in Angeboten verwendet wird; stattdessen in den Bausteineinstellungen deaktivieren.
Beim Speichern werden die bisherigen Felder mitgeschrieben (erster Preis als Positionspreis, Lademittel als
Trailer-Text); der alte Stand zeigt solche Relationen daher weiter mit einem Preis an. Weitere Preisvarianten,
Fixplätze, ADR-Zuschlag, Leistungen und Texte zeigt der alte Stand nicht an (Daten bleiben gespeichert).

## Offen

- Paket 3: Intermodal-Laufzeiten je Zielland im Baustein „Laufzeiten“ (Kategorie „Intermodal“, alle Zielländer).
- Produktive Abnahme nach Upload (Formular Desktop/Mobil, PDF eines Testangebots).
