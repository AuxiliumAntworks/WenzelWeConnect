# Tagespreisofferte: Angebotstitel am Inhaltsbeginn

Stand 14.10.2026: isoliert umgesetzt, lokal geprüft und im Projektordner für Nutzerupload bereitgestellt. Kein Agenten-Upload, keine produktive Migration und keine Zielsystemabnahme des neuen Stands.

## Umfang und Bedienung

Nutzerentscheidung: ausschließlich Tagespreisofferte, Jahresofferte unverändert. Der Angebotstitel übernimmt die Schriftgröße der tatsächlichen Hauptüberschriften (`h3`, z. B. „1 Stückgut“) und beginnt am selben oberen Inhaltsrand wie die Folgeseiten. Im aufgenommenen produktiven Referenz-PDF: bisher 16 pt; Hauptüberschrift 14 pt. Neue Ausgabe bei dessen 35-mm-Inhaltsrand: Textoberkante 100,353 pt, exakt wie die Hauptüberschrift der Folgeseite. Farbe und Fettschrift des bisherigen Titels bleiben erhalten. Keine Änderung von „Angebot“, Angebotsnummer oder Unternehmenszeilen.

Unter Einstellungen → Bausteine → Deckblatt → Tagespreisofferte ist „Angebotstitel“ mit „Bisherige Darstellung“ / „Wie Hauptüberschriften am Inhaltsbeginn“ wartbar. Gespeicherter Schlüssel `title_presentation`, wirksam in der bestehenden Anordnung „Angebot und Nummer oben“. Die Größe folgt dynamisch den gemeinsamen Hauptüberschriften; keine feste Wenzel-Schriftgröße im Renderer. Beim kombinierten Deckblatt schließen Linie, Metadaten und Einleitung mit den bestehenden Abständen an den nach oben versetzten Titel an. Bei getrennter Einleitung bleiben Logo und unterer Metadatenblock an ihren bisherigen Positionen; nur der Titel wechselt an den Inhaltsbeginn. Keine Änderung von Bausteinauswahl, Preisen, Freigaben, Versand oder historischen PDFs.

Gemeinsame Muster: vorhandene PDF-Hauptüberschrift und Deckblatt-View; `wc-form-grid` / `wc-field` im Vorlagenreiter, unveränderter Rücksprung über `page_back_action()` im gemeinsamen Kopf. Keine CSS-/JS-Dateien oder neuen Abhängigkeiten.

## Upload und Aktivierung

Exakte Liste: [tagespreisofferte-angebotstitel-upload.json](tagespreisofferte-angebotstitel-upload.json). Fünf PHP-Dateien und `_database/migrations/430_daily_cover_title_content_heading.sql`. Die Nummer 430 vermeidet Kollisionen mit parallel bereitgestellten Migrationen 428/429. Vorherige Vorlagen-/Deckblattstruktur und die bereits bereitgestellten Kontakt-/Unternehmenspakete erhalten; deren parallele Änderungen sind in den beiden gemeinsam bearbeiteten Services enthalten und wurden nicht zurückgesetzt. Keine anderen Dateien durch ein Gesamtordner-Upload miterfassen.

Zuerst alle fünf PHP-Dateien vollständig hochladen, danach ausschließlich Migration 430 über den vorhandenen Migrationsweg ausführen. Die Migration ergänzt nur fehlende Entscheidungen bei Wenzel-eigenen Tagesvorlagen, keine DDL. Explizite Werte, andere Mandanten, Jahresvorlagen und historische PDFs bleiben erhalten. Wiederholung überschreibt die bewusste Wahl der bisherigen Darstellung nicht. Vor Upload Dateien und Vorlagenwerte sichern sowie zwischenzeitliche Änderungen vergleichen; unmittelbar vor der Bereitstellung stimmten die berührten Serverdateien mit der lokalen Ausgangsbasis überein. Keine allgemeine Schreibsperre.

Rückweg: im Tagesreiter „Bisherige Darstellung“ speichern. Bei Code-Rückbau zuerst gezielt den neuen JSON-Schlüssel aus den betroffenen Vorlagen entfernen und übrige, inzwischen geänderte Werte erhalten; alte Parser akzeptieren den neuen Schlüssel nicht. Kein Datenbank-Gesamtrestore.

## Prüfungen

- Aktuell geöffnetes produktives Tages-PDF ausschließlich lesend aufgenommen und lokal zur Vermessung gespeichert; keine Änderung operativer Angebote.
- Synthetische mPDF-, Mandantenstand- und Native-PDFs: exakt gleiche Titel-/Hauptüberschrift-Schriftgröße und Textoberkante, unveränderte Seitenzahl und Folgeseiten. Standard-, lange/leere Titel, Sonderzeichen, Kundenlogo und kombinierte/getrennte Einleitung. 23 bestehende PDF-Varianten ohne neue Einstellung behalten Text und exakte Geometrie. Relevante Deckblätter als PNG visuell geprüft. Die getrennte Bestandsvariante hat bei vielen Kontaktzeilen weiterhin einen engen unteren Bereich neben den Unternehmensdaten; diese vorhandene Positionierung wurde nicht umgestaltet.
- Isolierte MariaDB: Migration/Wiederholung, expliziter Rückweg, andere Vorlagen/Mandanten, Speichern/Neuladen, alte Formulare, Revisionskonflikte, globaler Sysadmin ohne Mitgliedschaft, normaler Benutzer, gesperrtes Konto, Rechteentzug und atomarer Audit-Rollback bestanden. Jahresvorlage kann die Tages-Titeloption nicht einschalten.
- Lokale HTTP-Regression für CSRF, Formsignatur, Speicherung, Konflikt und Rollenansicht bestanden. Firefox-Sichtprüfung der bestehenden Formularfläche und neuen Auswahl auf Desktop/1440 px und Mobil/390 px, Auswahl und Speicherung/Neuladen. Feldpaare im Desktop-Raster fluchten; Mobilansicht einspaltig. Kein neues Textarea-Feld. Keine automatisierte Pixelvermessung der Browser-Feldpaare; PDF-Koordinaten dagegen maschinell exakt verglichen.
- PHP-Syntax, Klassenimporte und strikte Design-System-Prüfung der Einstellungsview bestanden. Vorbestehende PHP-8.5-Deprecation in `SimplePdf::text()` unverändert.

NIS2 im betroffenen Umfang: aktuelle Berechtigungen, Mandantentrennung, validierte Einstellung, maskierte PDF-Texte, Konfliktschutz, atomarer Audit, isolierte Prüfungen und datenerhaltender Rückweg. Keine neuen Secrets, externen Abrufe oder Abhängigkeiten. Betriebszuständigkeiten und rechtliche Einordnung bleiben in `07-sicherheit-und-notfall.md`; keine Konformitätsbehauptung. Erneuter offizieller Quellenabruf am 14.10.2026: EUR-Lex durch Schutzseite begrenzt, RIS mit HTTP 503 nicht verfügbar. Bestehende Einordnung nicht als erneut rechtlich bestätigt darstellen.

**Offen / Abschlusskriterium:** Nutzerupload, Migration 430 und tatsächlich ausgeliefertes Tages-PDF mit produktivem Briefpapier nach normalem Neuladen prüfen. Titel und Hauptüberschrift müssen gleiche Schriftgröße und Höhe besitzen, Jahresofferte/Folgeseiten unverändert. Produktive Form-/PDF-Abnahme ist nicht durch lokale Tests ersetzt.
