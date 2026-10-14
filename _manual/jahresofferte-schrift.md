# Jahresofferte: Großbuchstaben und Angebotsnummer mit 12 pt

Stand 14.10.2026: lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Kein Upload, keine produktive Migration oder Zielsystemabnahme durch den Agenten.

## Beauftragter Umfang und Bedienung

Nur Jahresofferte: Auf Deckblatt und getrennter Einleitungsseite erscheinen „ANGEBOT“ und die Angebotsnummer in Großbuchstaben; die Nummer wächst von 10 auf 12 pt. Die Überschrift behält ihre bisherige Größe. Die bereits genehmigte Deckblattposition (20 mm links, 15 mm oben), beide freien 50-mm-Abstände und die Einleitungsanordnung bleiben erhalten. Gespeicherte Angebotsnummern, Fußzeilen und historische PDF-Dateien werden nicht umgeschrieben. Tagespreisofferte behält ihre bisherigen Werte.

Die bestätigte Vorlagenbegrenzung und Layoutausnahme aus dem Nutzerauftrag gelten fort; die Designrichtlinie wurde nicht umgeschrieben. Vorlagenwerte steuern die Änderung, ohne Jahres-Sonderwerte im Renderer. Neue Felder unter **Einstellungen → Bausteine → Deckblatt bearbeiten → Reiter Jahresofferte**: „Schreibweise Überschrift / Nummer“ und „Schriftgröße Angebotsnummer (pt)“. Sie gelten gemeinsam für das Deckblatt mit untereinanderstehenden Angaben und die Einleitungsseite mit Angebotsdaten. Das bestehende `wc-form-grid` mit zwei Spalten auf Desktop und einer Spalte auf Mobil, Vorlagenreiter und gemeinsamer Kopfrücksprung werden verwendet.

## Upload und Aktivierung

Exakt sieben PHP-Dateien sowie `_database/migrations/421_offer_heading_typography.sql` gemäß [Uploadliste](jahresofferte-schrift-upload.json). Voraussetzungen: bestehende PDF-Vorlagen-, Deckblatt- und Einleitungspakete mit Migrationen 414, 419 und 420; deren aktuellen Serverdateistand vor und unmittelbar vor Bereitstellung lesend abgeglichen. Andere lokale Arbeitspakete nicht pauschal mit hochladen.

1. Bestehende Dateien und die betroffenen Vorlagenwerte sichern; keine Datenbank-Gesamtrücksicherung als Rückweg vorsehen.
2. Alle sieben PHP-Dateien hochladen, beginnend mit `OfferPdfCoverLayout.php`. Erst danach Migration 421 über den vorhandenen Migrationsweg ausführen. Alte strenge Leser akzeptieren die neuen JSON-Schlüssel nicht.
3. Migration 421 ergänzt ausschließlich fehlende Schriftwerte vorhandener Jahresvorlagen. Geometrie, Tagesvorlagen und ausdrücklich gespeicherte Schriftwerte bleiben erhalten; Wiederholung ist geprüft. Sie benötigt keine neue Tabelle oder Spalte und begrenzt die InnoDB-Sperrwartezeit auf fünf Sekunden.
4. Normal neu laden und Einstellungen sowie neu erzeugtes Jahres-PDF im Zielsystem prüfen. Es gibt keine geänderten CSS-/JavaScript-Dateien und keine Mandantenpfad-Aktivierung.

Rückweg: kompatiblen PHP-Leser beibehalten und im Vorlagenreiter „Wie gespeichert“ sowie 10 pt einstellen. Frühere strenge PHP-Leser nicht über neue Vorlagenwerte oder bereits eingefrorene Stände mit Schrift-Schlüsseln zurückspielen. Ein Rollback darf zwischenzeitliche fachliche Daten nicht verlieren.

## Prüfnachweise

- Isolierte reale PDF-Erzeugung im Bestands- und Mandantenrenderer: Jahres-/Tagesvorlage, leere/lange Einleitung, fehlendes Datum und abweichende Position; keine zusätzlichen Live-Lesezugriffe aus eingefrorenem Mandantenstand. Bestehende Einleitungsregression mit alten Werten bestanden.
- Tatsächlicher nativer PDF-Fallback geprüft. PDF-Schriftextraktion bestätigt auf Seiten 1 und 2 jeweils `ANGEBOT` mit 20 pt und `W-2026-ABC` mit 12 pt in allen drei Renderern. Beide Seiten visuell geprüft.
- Isolierte MariaDB: Migration zweimal, Geometrieerhalt, explizite Werte bleiben erhalten, Tagesvorlage unverändert, alte Formulare erhalten neue Schriftwerte, ungültige Werte abgewiesen, aktuelle Rollen-/Kontoprüfung, Mandantengrenzen, Konflikte und atomarer Audit/Rollback.
- Reale lokale HTTP-Speicherung und erneutes Laden von Schreibweise/Schriftgröße; paralleles veraltetes Formular mit Eingabeerhalt abgewiesen. Desktop 1440 px und Mobil 390/320 px visuell geprüft; fluchtendes Schriftfeldpaar auf Desktop, mobile Reihenfolge, mindestens 44 px Feldhöhe, kein Seitenüberlauf und genau ein Kopfrücksprung.
- PHP-Syntax, Klassenimporte, Design-System-Audit bestanden. Grafikprüfung meldet bestehende Warnungen außerhalb dieses Änderungspakets. Bestehende `SimplePdf`-Deprecation unter PHP 8.5 unverändert. Das vorhandene lange Auswahlwort der Deckblattanordnung wird bei 320 px im nativen Select weiterhin gekürzt; keine Änderung daran beauftragt.

Reproduzierbare Tests: `tests/offer_heading_typography_*` und `tests/setup_heading_typography_http.php`. PDF-Ausgabe über `WECONNECT_INTRO_OUTPUT` bzw. `WECONNECT_PDF_LAYOUT_OUTPUT`; Schriftprüfung mit `python3 tests/offer_heading_typography_font_test.py <PDF-Verzeichnis>`. Browsertest gegen isolierten Router mit `WECONNECT_COVER_HTTP` und optional `WECONNECT_COVER_EVIDENCE`. Synthetische Datenbank verlangt den bestehenden lokalen Sicherheitsmarker; keine Tests gegen Anwendungsdaten ausführen.

## Sicherheit und offene Abnahme

Keine neue Route, Berechtigung, Bibliothek, externe URL oder Secrets. Vorhandene CSRF-/Formularsignatur-, Live-Sysadmin-/Kontoprüfung, Mandantenbindung, Revision und atomare Protokollierung bleiben aktiv und wurden im betroffenen Schreibpfad geprüft. HTML-Inhalte bleiben escaped; Schriftwerte werden streng validiert. NIS2-Risiken dieses Pakets betreffen insbesondere sichere Wartung, Zugriffsschutz, Verfügbarkeit und datenerhaltenden Rückweg. Rechtlicher Quellenstand und organisatorische Abgrenzung gemäß [Einleitungspaket](jahresofferte-einleitung-layout.md#nis2-im-betroffenen-umfang) und [Betriebshandbuch](07-sicherheit-und-notfall.md); keine NIS2-Konformitätsbehauptung.

Offen nach Nutzerupload: tatsächlich ausgelieferte Vorlagenfelder nach normalem Neuladen, persistierte Schriftwerte, Jahres-PDF im freigegebenen synthetischen Testfall und unveränderte Tagesvorlage prüfen. Kein operatives Angebot, keine Freigabe, kein Versand und kein Kundenlink wurden für Tests geändert. Lokale Prüfung und Bereitstellung ersetzen diese produktive Abnahme nicht.

## Ergänzung 14.10.2026 – Kundenfirmenname fett

Aktueller abgegrenzter Uploadumfang und Migration 422: [eigene Übergabe](jahresofferte-firmenname-fett.md). Das frühere Schriftpaket ist wegen paralleler Änderungen an Einleitungsdateien nicht mehr als gesamtes Uploadpaket zu verwenden.

Auf dem Deckblatt der Jahresofferte erscheint ausschließlich der eigentliche Firmenname des Kunden in 10 pt fett (`pdf.text.bold`). Namenszusatz, Ansprechpartner, Straße, Ort und Land bleiben normal. Der Vorlagenwert `customer_name_weight` ist unter **Einstellungen → Bausteine → Deckblatt → Jahresofferte** als „Firmenname des Kunden: Normal/Fett“ wartbar. Fehlt der Wert in alten oder fremden Vorlagenständen, bleibt die bisherige normale Schrift; Migration 422 initialisiert nur fehlende Werte der Jahresvorlage auf „Fett“. Migration und Formular erhalten ausdrücklich gespeicherte Werte, die Tagespreisofferte sowie die bisherigen Abstände. Der Schriftwert gilt für das Deckblatt mit untereinanderstehenden Angaben.

Der native PDF-Fallback bindet bei Bedarf eine echte fette Kernschrift ein; ohne Fettung bleibt seine PDF-Ausgabe bytegleich zum bisherigen Stand. Das HTML-PDF nutzt die vorhandene fette Schrift. PDF-Textextraktion bestätigt „Müller & Söhne“ als einzige fette Kundenadresszeile in Bestands-, Mandanten- und Native-Renderer, während die Tagesvorlage normal bleibt. Das Deckblatt wurde visuell geprüft. Isolierte MariaDB prüfte Migration 422 zweimal, explizit „Normal“, alte Formulare, ungültige Eingaben, Mandanten-/Rollenrechte, Konkurrenz und Audit-Rollback. Die neue Auswahl wurde auf 1440, 390 und 320 px samt Speicherung, Neuladen und Konflikt geprüft. Kein neuer CSS-/JavaScript-Asset. Der strenge Design-Audit meldet Inline-Stile in der PDF-View, die im bestehenden mPDF-Muster verwendet werden; der normale Audit und Klassenimportcheck bestehen. Die produktive Zielansicht und ein neu erzeugtes Jahres-PDF bleiben nach Nutzerupload abzunehmen.
