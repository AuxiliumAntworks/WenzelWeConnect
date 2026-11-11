# Angebotsbaustein „Zwischenblatt“

Stand 10.11.2026: in isolierter Arbeitskopie umgesetzt und lokal mit synthetischen Daten geprüft; Paket im Projektordner bereitgestellt. Nicht durch den Agenten hochgeladen, keine produktive Abnahme.

## Funktion (Nutzerentscheidungen 10.11.2026)

- Neuer Bausteintyp **Zwischenblatt** (technisch Editortyp `interleaf`). Anlage in der Bausteinverwaltung über „Typ: Zwischenblatt“; bestehende Bausteine können über den vorhandenen Datentyp-Wechsel umgestellt werden.
- Im PDF steht das Zwischenblatt immer auf **einer eigenen Seite**: große Überschrift ohne Nummer, darunter der Freitext, beides horizontal und vertikal mittig. Kopf-/Fußzeile und Seitennummer wie auf jeder Folgeseite. Gilt für alle PDF-Vorlagen (Jahres- und Tagespreisofferte) im Wenzel- und im Mandantenweg.
- **Keine Nummer, nicht mitgezählt:** Die übrigen Bausteine behalten ihre Nummern (1, 2, 3 …).
- Im Angebot werden **Überschrift** und **Text** je Baustein gepflegt (Editor mit Variablenauswahl wie beim Freitext). Ohne Überschrift gilt der Bausteinname. Der **Text ist nicht Pflicht**; das Zwischenblatt gilt in der Angebotsprüfung immer als vollständig. Mehrere Zwischenblätter je Angebot sind möglich.
- **Schriftgröße der Überschrift je PDF-Vorlage:** Bausteinverwaltung → Zwischenblatt → Reiter der Vorlage → „Schriftgröße der Überschrift (pt)“, 12–72 pt, Startwert 28 pt. Speichern über den bestehenden Vorlagenweg (signiertes Formular, Revisionsprüfung, Mandanten-/Sysadmin-Rechte, Audit `settings.pdf_template.changed`). Weitere Mandanten pflegen den Wert für ihre eigenen Vorlagen unter derselben Seite.
- Langer Text, der nicht sicher auf eine Seite passt, wird nicht zentriert, sondern fließt regulär weiter (Designregel: keine unteilbaren Container).
- Die Einstellungen „Seitenumbruch“ und „Textausrichtung“ des Angebotsbausteins sind beim Zwischenblatt fest (eigene Seite, zentriert) und werden als Hinweis angezeigt.

## Platzierung

- **Ohne Leistungsgruppen:** über die bestehende **Strukturzuordnung** des Katalogbausteins (Angebotsstruktur `/system/settings/offer-structure`, z. B. einen eigenen Hauptbereich „Zwischenblatt Logistik“ anlegen). Für Zwischenblätter sind nur aktive Hauptbereiche ohne Überbaustein wählbar; ungültige Zuordnungen fallen auf „Allgemein“ zurück. Das Zwischenblatt ist nie Teil eines Überbausteins.
- **Mit Leistungsgruppen (Ladewege):** Der Bestand setzt Leistungsgruppen direkt hinter Deckblatt/Einleitung. Die Feinposition des Zwischenblatts – vor, zwischen oder nach Ladewegen – erfolgt über die **bestehenden Pfeile** der Angebotsübersicht (Aktion `move_arrow`, Nutzerentscheidung: keine eigene Leistungsgruppen-Art). Ziehen mit der Maus bleibt wie bisher auf Leistungsgruppen untereinander beschränkt.
- Ein Zwischenblatt ohne folgenden nummerierten Hauptpunkt steht am Dokumentende, ohne leere Schlussseite.

## Technik

- Ordnung: `OfferBlockOrderingService::interleafAnchors()` gibt dem unnummerierten Zwischenblatt in der gemeinsamen Sortierung den Platz unmittelbar vor dem nächsten nummerierten Hauptpunkt der Struktur (inkl. manueller Pfeil-Reihenfolge). Nur bei vorhandenem Zwischenblatt wird zusätzlich die Struktur berechnet.
- Nummerierung: `OfferBlockNumberingService::isUnnumbered()` (Deckblatt/Einleitung oder Zwischenblatt) an allen Zählstellen; `isExempt()` (Sortierung nach vorne) bleibt unverändert.
- Bereich: `OfferStructureLayout::area()` → `interleafArea()`.
- PDF: gemeinsamer Renderer `App\Views\OfferInterleafPdfRenderer` in `OfferPdfDocumentRenderer` (Wenzel/mPDF) und `TenantOfferPdfDocument` (Mandant); reduzierte Ausgabe im Native-Notfallweg `OfferPdfService`.
- Vorlagenwert: `App\Services\OfferPdfInterleafLayout` (Spalte `offer_templates.pdf_interleaf_title_size_pt`). Im Mandanten-PDF-Stand wird ein NULL-Wert nicht erfasst, damit bestehende PDF-Fingerprints gleich bleiben. Die Vorlage wird nur abgefragt, wenn das Angebot ein Zwischenblatt enthält.

## Migration

`_database/migrations/498_offer_pdf_interleaf_title_size.sql`: additive Spalte `DECIMAL(4,1) NULL` (`ALGORITHM=INPLACE, LOCK=NONE`), keine Datenänderung, wiederholbar. Ohne Migration zeigt der Vorlagen-Reiter einen Hinweis, PDFs verwenden 28 pt.

Lokal geprüft gegen die isolierte MariaDB 10.11.18: direkte doppelte Ausführung; `MigrationRunner` mit einem Verzeichnis nur dieser Migration (Probelauf ohne Änderung, Lauf, Wiederholung ohne Ausführung, Status 1/0, Bestandsdaten unverändert). `php tools/migrate.php` selbst wurde nicht ausgeführt, weil die lokale Instanz nur per Socket erreichbar ist und der Runner per TCP verbindet.

Produktiv (nur lesend, 10.11.2026): Spalte nicht vorhanden, Datei nicht vorhanden. `schema_migrations` enthält produktiv keine Einträge im Bereich 460–499, obwohl solche Migrationen nachweislich wirksam sind (bekannter, ungeklärter Synchronisierungseffekt). `php tools/migrate.php status` vor dem Lauf prüfen.

## Prüfnachweise (lokal, synthetische Daten)

- `tests/offer_interleaf_block_test.php`: Editortyp, Bereich, Nummern, Reihenfolge (Mitte/Ende/mehrere), Pfeilaktion `OfferManualOrder::move` mit und ohne Leistungsgruppen auf SQLite, Renderer, Vorlagenwert, echtes Wenzel-mPDF (Seitenzahl, Inhalt allein auf der Seite, Überschrift vertikal und horizontal mittig per `pdftotext -bbox`).
- `tests/tenant_offer_pdf_interleaf_test.php`: Mandantenstruktur inkl. Leistungsgruppen mit gespeicherter Pfeil-Reihenfolge, Dokument, echter `TenantOfferPdfRenderer`, keine Live-Datenbank.
- `tests/offer_interleaf_template_settings_mariadb_test.php`: Migration, Speichern je Vorlage, Revision, Bausteinbezug, gesperrte/fehlende Rechte, fremde Vorlage, Sysadmin ohne Mitgliedschaft, Atomarität bei Auditfehler.
- `tests/offer_interleaf_browser_test.js` (+ `tests/support/interleaf_page.php`): Bearbeitungsmaske und Vorlagen-Reiter bei 1440/1024/768/390/320 px, kein Überlauf, Rücksprung im Kopf, Feldprüfung (rot, Meldung am Feld, Fokus, Entfernen nach Korrektur), Speichern über den bestehenden Fetch-Weg.
- `tests/offer_block_editor_registry_test.php`: Erwartete Editoranzahl auf 15 aktualisiert (war vorher bereits rot, Ist 14).
- Regressionslauf: 124 betroffene Bestandstests in Basis und Arbeitskopie mit identischem Ergebnis (87 grün; 37 bereits in der Basis rot, u. a. fehlende Datenbank für Routertests, bekannter Monolith-Guard-Befund `styles.php`); einzige Abweichung: Registry-Test jetzt grün.
- Screenshots und PDFs: `_manual/nachweise/zwischenblatt-20261110/`.

## Offene Punkte / Grenzen

- Vor/Zurück-Pfeile der Bausteinbearbeitung (`OfferController`, reduzierte Abfrage) führen das Zwischenblatt am Ende; bewusst nicht erweitert, weil sich sonst die Navigation bestehender Angebote ändert.
- PDF-Inhaltsverzeichnis (standardmäßig aus): Das Zwischenblatt erscheint dort wie ein Baustein ohne Nummer.
- Native-Notfallausgabe ohne eigenen Test.
- Nicht im Zielsystem geprüft: tatsächlich ausgelieferte Seiten, echte Angebote, Mandanten-Vorlagen mit eigenem Briefpapier.

## Uploadumfang

Siehe `_manual/zwischenblatt-upload.json`. Reihenfolge: neue Klassen/Views, dann geänderte Dateien, dann Migration und `php tools/migrate.php migrate`. Tests und Testgerüst nicht hochladen. Sicherung: `../WeConnect-Sicherungen/20261110-zwischenblatt/`.
