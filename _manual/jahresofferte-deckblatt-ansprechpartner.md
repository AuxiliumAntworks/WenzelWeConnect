# Jahresofferte-Deckblatt: Ansprechpartner rechts (12.11.2026)

Status: lokal geprüft, im Projektordner bereitgestellt (09:49 UTC). Nicht hochgeladen, nicht aktiviert, nicht produktiv abgenommen.
Upload-Manifest: `_manual/jahresofferte-deckblatt-ansprechpartner-upload.json`. Nachweise: `_manual/nachweise/jahresofferte-deckblatt-ansprechpartner-20261112/`.

## Auftrag und Nutzerentscheidungen (12.11.2026)

- Die Ansprechpartner stehen rechts auf dem Deckblatt, an derselben Position wie die WeCombi-Spalte „und“: links 120 mm, auf gleicher Höhe wie die Beschriftung „Kunde“.
- Über der Linie steht „Ansprechpartner“. Eine durchgehende Linie läuft unter beiden Beschriftungen.
- Gemeint sind die Ansprechpartner des Kunden, also die im Angebot gewählten Kundenkontakte. Sie standen bisher links unter dem Kundennamen. Links bleiben Firma, Namenszusatz und Anschrift.
- Je Ansprechpartner wird nur der Name gedruckt, fett.
- Gilt für die Jahresofferte von Wenzel (Vorlage 2) und GlobalMind (Vorlage 9). WeCombi (Vorlage 6) bleibt unverändert, dort ist die rechte Spalte schon mit „und“ belegt.

## Umsetzung

- In der Deckblatt-Einstellung „Kundenbereich“ gibt es die neue Wahl „Kunde und Ansprechpartner“. Sie gilt nur bei „Titel und Empfänger untereinander“ mit „Beschriftungen und Linien“ und nur für die Jahresofferte; das wird serverseitig erzwungen.
- Dazu kommen zwei neue optionale Schlüssel in `offer_templates.pdf_cover_layout_json`: `parties_contacts_customer_label` (Standard „Kunde“) und `parties_contacts_label` (Standard „Ansprechpartner“). Die Spaltenposition nutzt den vorhandenen Wert `parties_company_left_mm`. Sein Feld heißt jetzt „Rechte Spalte (Unternehmen/Ansprechpartner): Abstand links (mm)“.
- Gespeichert werden nur die Beschriftungen der gewählten Anordnung. „Nur Kunde (bisher)“ entfernt alle Anordnungsschlüssel. Die WeCombi-Anordnung „Kunde und Unternehmen“ ist unverändert.
- Ausgabe in allen drei Wegen: Altweg (mPDF), Mandantenweg (erfasster Stand, ohne Live-Lesezugriff) und Textfallback. Die Kontaktliste ist dieselbe wie bisher (`coverCustomerLines`, Mandantenweg `TenantOfferPdfCustomerContacts`), sie wird nur nach den Firmenzeilen aufgeteilt. Es gibt keine zusätzliche Datenbankabfrage.
- Wenn keine Ansprechpartner gewählt sind, bleibt die Spalte leer, die Beschriftung bleibt stehen (wie bei „und“).
- Die Oberflächenvorschau des Kundenbereichs auf der Angebotsseite ist nicht betroffen. Folgeseiten bleiben unverändert.
- Keine Migration und keine Datenänderung.

## Upload und Aktivierung

1. Die 7 App-Dateien laut Manifest hochladen, `app/Services/OfferPdfCoverArrangement.php` zuerst. Die Testdateien sind optional.
2. Wenzel-Vorlage „Jahresofferte“, Reiter Deckblatt: „Kundenbereich“ = „Kunde und Ansprechpartner“. 120 mm, „Kunde“ und „Ansprechpartner“ sind vorbelegt. Speichern.
3. Dasselbe bei GlobalMind, Vorlage „Jahresofferte“.
4. Abnahme über die PDF-Vorschau eines bestehenden Wenzel-Jahresangebots mit gewählten Kundenkontakten, ohne Versand und ohne Statusänderung.

## Prüfungen (lokal, isolierte Arbeitskopie)

- `tests/offer_cover_contacts_column_test.php`: echte PDFs im Alt-, Mandanten- und Textfallbackweg mit Positionsprüfung über `pdftotext -bbox`. Geprüft: „Kunde“ bei 20 mm und „Ansprechpartner“ bei 120 mm auf gleicher Höhe; Kontakte untereinander rechts, kein Kontakt mehr links; erster Kontakt auf Höhe des Firmennamens; Namen fett; Escaping. Folgeseiten sind wort- und positionsgleich mit der Vorlage ohne Wahl, der Bereich über dem Kundenbereich ist unverändert. Eine Vorlage ohne Wahl bleibt unverändert, ebenso alte erfasste Stände. Der Mandantenweg liest keine Live-Daten.
- `tests/offer_cover_contacts_settings_mariadb_test.php`: Speichern und Neuladen, nur gewählte Schlüssel, altes Formular, Rücknahme, nur Jahresofferte, Validierung, Mandantengrenze, gesperrtes Konto, Sysadmin ohne Mitgliedschaft, Mandantenbearbeiter.
- `tests/offer_cover_contacts_browser_test.cjs`: Einstellungsmaske bei 1440/390/320 px. Feldpaare fluchten, die nachfolgenden Felder bleiben paarweise (das neue Feldpaar verschiebt das Raster nicht). 44 px, kein Querscrollen, ein Rücksprung im Seitenkopf.
- Regression: 142 PDF-/Deckblatt-Tests in Basis und Paket mit identischem Ergebnis; 44 waren bereits in der Basis rot. `monolith_growth_guard` meldet in beiden Ständen denselben bestehenden Punkt (`matrix-pdf.php`). `composer check` ist grün.

## Rückweg

Sicherung: `../WeConnect-Sicherungen/20261112-jahresofferte-deckblatt-ansprechpartner/`, mit LIESMICH und SHA256SUMS. Alle 7 Dateien waren vor der Übernahme hashgleich mit dem Server.
Ist die neue Wahl schon gespeichert, vorher auf „Nur Kunde (bisher)“ zurückstellen; der alte Code lehnt die unbekannten Schlüssel sonst ab.

## Offen

- Upload, Aktivierung in den Vorlagen 2 und 9 und die produktive Abnahme.
- Der Textfallback (nur ohne mPDF) stellt grundsätzlich keine Fettschrift dar, auch der Kundenname ist dort bisher nicht fett. Position und Inhalt stimmen.
