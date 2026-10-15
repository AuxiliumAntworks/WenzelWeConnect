# Jahresofferte: Einleitung ohne Titel/Kundenbetreuer, mit Trennlinie

Stand 14.10.2026: lokal geprüft und im Projektordner bereitgestellt. Dieser Nachtrag ist noch nicht hochgeladen, Migration 442 wurde vom Agenten nicht produktiv ausgeführt. Zielsystemabnahme dieses Nachtrags offen.

## Nutzerentscheidungen und Darstellung

Die bestehende Beschränkung auf die Jahresofferte gilt weiter. Auf ausdrücklichen Folgeauftrag entfallen **der Angebotstitel** und **der gesamte Kundenbetreuer-Bereich** aus der getrennten Einleitungsseite. Angebot und Nummer bleiben bestehen. Gültigkeit und die zuständige Kontaktperson aus dem Innendienst bleiben erhalten; danach folgt eine horizontale Linie und der bisherige Einleitungstext. Kontaktzuordnungen, Deckblatt, andere Kontaktbausteine, Tagespreisofferte, Inhalte und historische PDFs bleiben unverändert.

Die Linie verwendet das gemeinsame Muster `pdf.divider` über die bestehende `.cover-divider`-Darstellung. Sie liegt mittig im bestehenden, weiterhin wartbaren Freiraum vor dem Einleitungstext (aktuell 50 mm, somit 25 mm oberhalb und unterhalb der Linie). Die bisherigen Abstände werden nicht überschrieben. Im SimplePdf-Fallback ist die Linie wie bei bestehenden Fallback-Trennlinien schwarz; die Reihenfolge und Inhalte stimmen überein.

In **Einleitung → Jahresofferte** bleiben Angebotstitel, Kundenbetreuer-Anzeige und Trennlinie einzeln wartbar. Die Darstellung verwendet `wc-form-grid`/`wc-field`, auf Desktop zwei Spalten, mobil eine. Der gemeinsame Kopf-Rücksprung über `page_back_action()` bleibt bestehen; keine Assets geändert und kein neuer Cache-Schlüssel erforderlich.

## Bereitstellung und Aktivierung

Das [Uploadmanifest](jahresofferte-einleitung-nachtrag-upload.json) enthält genau **fünf PHP-Dateien und Migration 442**, einschließlich Prüfsummen und Ausgangsprüfsummen. Die Dateien liegen an ihren vorgesehenen relativen Pfaden im Projektordner. Der vorhandene Kontaktgruppenstand mit Migration 441 ist Voraussetzung. Dessen neun Dateien wurden bereits lesend auf dem Server bestätigt; der Nutzer hatte die neue Kontaktgruppierung im geöffneten PDF WEL26-00682 sichtbar geladen. Diese vorherige Sichtprüfung ist keine Abnahme dieses späteren Nachtrags.

1. Betroffene Serverdateien und `pdf_intro_layout_json` der Jahresvorlage sichern. Die fünf Serverdateien wurden vor Bereitstellung erneut lesend mit der Ausgangsbasis abgeglichen; parallele Änderungen bleiben erhalten.
2. Fünf PHP-Dateien in Manifestreihenfolge vollständig hochladen, danach Migration `_database/migrations/442_annual_intro_title_divider.sql` ausführen. Zwischen Dateiübertragung und Migration keine neuen Einleitungseinstellungen speichern, da die Migration vorhandene ausdrückliche Werte absichtlich erhält.
3. Migration 442 ergänzt fehlende Werte `title_display=hide`, `sales_contact_display=hide`, `text_divider=line` ausschließlich bei Wenzel-Jahresvorlagen im vorhandenen Metadatenmodus. Keine Schemaänderung, keine Angebots-/Archivänderung. Wiederholung und teilweise bereits vorhandene Einstellungen sind geschützt; vorhandene Abstände bleiben erhalten. Lock-Wartezeit fünf Sekunden, anschließend Wiederherstellung des Sitzungswerts.
4. Nach normalem Neuladen die drei Werte im Jahresreiter auf Desktop und Mobil prüfen. Danach einen autorisierten synthetischen Jahres-PDF-Fall lesend prüfen: keine Titeldopplung auf der Einleitungsseite, kein Kundenbetreuer, Innendienst vollständig, genau eine Linie vor dem vollständigen Text. Tagesvorlage als Kontrolle. Keine operativen Angebotsänderungen oder Versandtests durchführen.

Rückweg mit aktuellem PHP-Stand: Jahresreiter auf Titel/Kundenbetreuer „Anzeigen“ und „Ohne Trennlinie“ stellen. Vor einem Rückbau auf ältere PHP-Dateien müssen nach Sicherung und Abgleich zwischenzeitlicher Änderungen die drei neuen JSON-Schlüssel aus den konkret betroffenen Vorlagen entfernt werden; ältere strikte Parser kennen sie nicht. Kein pauschales Datenbank-Restore und keine Wiederherstellung historischer Angebote.

## Prüfnachweise

- `annual_intro_revision_pdf_test.php`: echte mPDF-Ausgabe im Bestands- und erfassten Mandantenpfad; Titel nur auf Deckblatt, kein Kundenbetreuer in Einleitung, Innendienst unverändert, Linie vorhanden, leere/ausgeblendete Kontakte, lange Namen/Funktionen, mehrseitiger vollständiger Text und Escaping. Keine Live-Abfrage aus dem erfassten Mandantenstand.
- `annual_intro_revision_native_test.php`: tatsächlicher Native-Fallback mit denselben Optionen und unveränderter Seitenanzahl. PDF visuell kontrolliert.
- `annual_intro_revision_geometry_test.py`: 44 Kontrollseiten pixelgleich, darunter Tagespreis- und bisherige Einleitungsmodi; zusätzlich Deckblatt und nachfolgende Seite beider Jahresrenderer unverändert. Drei neue Seiten beider Renderer pixelgleich. Eine grüne Linie zwischen Innendienst und Text, bündige Datums-/Kontaktzeilen, Titel/Kundenbetreuer abwesend, lange Inhalte vollständig und innerhalb der Seiten.
- `annual_intro_revision_settings_mariadb_test.php`: ausschließlich lokale socketgebundene synthetische MariaDB; Migration/Wenzel-/Vorlagengrenzen, Wiederholung, Teilwerte, spätere ausdrückliche Änderungen, alte/stale Formulare, Speichern/Neuladen, aktive globale Sysadmins ohne Mitgliedschaft, gesperrte Konten/Rollenentzug und atomarer Audit-Rollback.
- `annual_intro_revision_browser_test.cjs`: 1440/390 px, beide Vorlagenreiter, nur jährliche Zusatzfelder, fluchtende neue Feldpaare, kein horizontaler Überlauf, gemeinsamer Kopf-Rücksprung, bestehender Editor/Variablenauswahl, getrennte AJAX-Speicherwege. Vollseiten und Detailausschnitte visuell geprüft.
- Syntax, Klassenimporte und Grafikprüfung bestanden. Die Grafikprüfung meldet unverändert 468 vorhandene Hinweise; vorhandene PHP-8.5-Deprecation von `SimplePdf::text()` unverändert. MCP-Codegraph war beim Wiederaufruf nicht erreichbar (`Transport closed`), daher gezielte Dateiprüfung.

Belege unter `_docs/pruefnachweise/jahresofferte-einleitung-nachtrag/`; synthetische PDF-Vorschau unter `output/pdf/jahresofferte-einleitung-muster.pdf`. Tests, Handbuch und Belege gehören nicht zum Runtime-Upload.

## Sicherheit und offene Abnahme

Keine neuen Zugriffswege, Abhängigkeiten, Runtime-URLs, Secrets, Freigaben oder Versandaktionen. Die Darstellung nutzt ausschließlich bereits autorisierte Kontakte bzw. erfasste Mandantendaten. Strikte Enum-Prüfung, alte Formularwerte, Revisionsschutz, Live-Sysadminprüfung und atomare Protokollierung sind geprüft. Der datenerhaltende Rückweg ist beschrieben. Die im ursprünglichen [Arbeitspaket](jahresofferte-einleitung-kontakte.md#sicherheit-und-betrieb) dokumentierte NIS2-Einordnung und ihre rechtlichen/organisatorischen Nachweisgrenzen gelten unverändert; keine Konformitätsbehauptung.

Offen: Nutzerupload dieses Nachtrags, Migration 442, danach Prüfung der tatsächlich ausgelieferten neuen Einstellungen auf Desktop/Mobil und des autorisierten PDF-Falls. Keine produktive Änderung durch den Agenten.
