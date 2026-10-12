# Weitere Laufzeiten unter Zusatzleistungen

Stand 08.10.2026: Korrektur isoliert umgesetzt und lokal geprüft. Sechs Laufzeitdateien für Nutzerupload vorbereitet; Upload und Prüfung des neuen Stands im Zielsystem stehen aus.

## Verbindliches Verhalten

Die Nutzerpräzisierung vom 08.10.2026 ersetzt die frühere Beschränkung auf gespeicherte Laufzeitkopien: Die durch Empfängerland und Frachtart ermittelten aktiven Laufzeiten erscheinen unmittelbar im neu erzeugten PDF. Ein vorheriges Öffnen oder Speichern der Bearbeitungsseite ist nicht erforderlich. Eine vorhandene Angebotskopie bleibt maßgeblich für bearbeitete Texte und Preise sowie entfernte Leistungen. Eine ausdrücklich leere Liste wird nicht automatisch wieder aufgefüllt.

Die enthaltene Standardlaufzeit bleibt in ihrem separaten Laufzeitenbaustein und wird aus den weiteren Laufzeiten ausgeschlossen. Ohne aktiven Standardbaustein wird keine erste Leistung als enthalten erfunden. Auf der Bearbeitungsseite bleiben weitere Laufzeiten in eigenen globalen `wc-accordion`-Bereichen mit Editor.js und Variablenauswahl. „Entfernen“ im Akkordeoninhalt entfernt die Laufzeit aus diesem Angebot; die Änderung wird über die vorhandenen Speicheraktionen übernommen. Auch die letzte weitere Laufzeit kann entfernt werden.

Im PDF folgen auf die Zusatzleistungen eine eigene Überschrift „Weitere Laufzeiten“ und eine zweite Tabelle. Verwendet werden die bisherige kompakte 50:50-Tabelle und die vorhandene Überschriftengestaltung der Logistikabschnitte. Beide Tabellen können über Seiten umbrechen. Der native Textfallback enthält dieselbe Abschnittstrennung. Keine Änderung am separat enthaltenen Standard, an Freigabe, Versand oder Status.

## Speicherung und Kompatibilität

Angebotskopien liegen weiterhin in `offer_block_instances.data_json.additional_transit_options`. Fehlt dieser Wert oder ist er `null`, verwenden Formular und PDF dieselbe gefilterte Katalogauswahl. Eine vorhandene Liste einschließlich `[]` wird respektiert. Katalogänderungen überschreiben keine gespeicherten Preise. Ausgeblendete Werte nach Land-/Frachtartwechsel werden erhalten. Das bloße Erzeugen eines PDFs schreibt keine neue Laufzeitkopie.

Entfernte Quell-IDs werden ausdrücklich mitgesendet und auf Zugehörigkeit zur aktuellen sichtbaren Auswahl geprüft. Fehlende Felder in alten offenen Formularen gelten nicht als Entfernung. Der vorhandene Speicherweg, Zugriffsprüfungen, CSRF und Bearbeitungsstatus bleiben bestehen. Keine Schemaänderung, Migration, neue Route oder zusätzliche Berechtigung.

Neu erzeugte PDFs ohne Laufzeitkopie enthalten nun auf ausdrücklichen Nutzerauftrag aktuelle passende Kataloglaufzeiten. Bereits erzeugte/versendete PDF-Dateien werden durch diese Änderung nicht umgeschrieben. Die frühere Empfehlung, Angebot #659 erst zu speichern, ist damit überholt.

## Bereitstellung und Rückweg

Das aktuelle Paket ist `laufzeiten-direkt-pdf-upload.json` mit sechs Laufzeitdateien. Es setzt die bereits ausgelieferte erste Laufzeitbearbeitung voraus und ersetzt die entsprechenden Dateien der älteren Manifeste. Alle betroffenen Serverdateien wurden ausschließlich lesend mit dem lokalen Ausgangsstand verglichen. Vorhandene/parallele Änderungen werden erhalten. Tests und synthetische Vorschauen nicht hochladen.

Der Nutzer lädt das vollständige Paket hoch. Keine Migration oder Aktivierung erforderlich. Das geänderte JavaScript wird durch den vorhandenen Inhalts-Hash automatisch neu versioniert; normal neu laden genügt. Vor Upload die sechs Serverdateien sichern. Bei Rücknahme nur die zugehörigen Dateien zurücksetzen, keine Datenbank zurückspielen. Gespeicherte Angebotskopien und bereits entfernte Laufzeiten bleiben dadurch erhalten; eine Rücknahme stellt allerdings auch die alte PDF-Beschränkung auf gespeicherte Listen wieder her.

## Nachweise

- Ausgangsstand von Angebot #659/9047 und dessen Laufzeitauswahl lesend aufgenommen; keine operative Speicherung, Freigabe oder Nachricht für Tests ausgelöst.
- Isolierte SQLite-Regressionen: ungeöffnete/ungespeicherte Auswahl, null/leere Kopie, passende Länder/Frachtarten, inaktive/fremde Quellen, Standardwechsel und Standardausschluss, stabile bearbeitete Preise, Altformulare, explizite Entfernung einzelner/aller Laufzeiten und erneutes Laden. Vollständige PDF-Datenaufbereitung und Logistikgruppenkomposition mit und ohne Kopie sowie Variablenauflösung geprüft.
- Bestehende Zusatzleistungsrenderer-, Reihenfolge- und Rücksprungtests bestanden. PHP-/JavaScript-Syntax und Design-System-Audit bestanden.
- Lokaler Browser mit tatsächlicher Baustein-View und synthetischem Speicheradapter: Desktop 1440 px und Mobil 390 px, langer Titel, leere/befüllte Felder, geschlossene/offene Akkordeons, Entfernen/Speichern/Wiederladen einer und aller Laufzeiten sowie PDF-Inhalte vor jedem Speichern geprüft. Desktop-Felder fluchten; mobile Darstellung ohne horizontalen Überlauf; Entfernen-Klickfläche 44 px. `wc-form-grid`, `wc-accordion` und bestehender Kopf-Rücksprung erhalten. Keine Browserwarnungen/-fehler; neues JavaScript mit Inhalts-Hash geladen.
- Zwei- und vierseitige synthetische mPDF-Dokumente vollständig gerendert und visuell geprüft, einschließlich 7 Zusatzleistungen und 12 Laufzeiten mit langen Texten, wiederholten Tabellenköpfen und Seitenumbrüchen. Nativer Textfallback automatisiert geprüft.
- Maßgebliche Designvorgaben: `_docs/grafik-und-designregeln.md`, „Akkordeons“, „Formulare“, „Tabellen und Seitenumbrüche“, „Fracht, Destinationen und Laufzeiten“. Keine pauschale Konformitätsaussage für unbeteiligte Seiten.

## Offene Abnahme

- Nutzerupload und anschließende lesende Prüfung des tatsächlich ausgelieferten Stands einschließlich PDF #659 offen. Lokale Tests sind keine produktive Abnahme. Produktive Speichertests brauchen einen benannten Testfall; operative Angebote wurden nicht als Wegwerftests verwendet.
- Die frühere gewünschte Markierung/Reihung einer „in den Leistungen gewählten Leistung“ bleibt bis zur eindeutigen Benennung dieser Auswahl offen; in #659 war kein aktiver separater Standardlaufzeitenbaustein vorhanden. Keine willkürliche Markierung der ersten Laufzeit.
- Die separat vorbereitete, noch nicht aktivierte `TenantOfferPdfServices`-Strecke ist nicht Bestandteil dieses Bestandsauftrags. Vor ihrer Aktivierung müssen Angebotskopien, Filter, Standardausschluss und entfernte Leistungen in ihren expliziten PDF-Datenstand übernommen werden.
