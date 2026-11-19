# Grafiken am Ende des Bausteins „Unternehmen“

Nutzerauftrag 12.11.2026: Grafiken (.svg und .pdf) am Ende des Angebotsbausteins „Unternehmen“ (Firmenkontakt-Platzhalter `wenzel.contact_placeholder`, Bereich `contact_company`) einfügen können.

## Entscheidungen (Nutzer, 12.11.2026)

| Punkt | Festlegung |
| --- | --- |
| Pflegeort | Zentral je Mandant in den Firmendaten (`/system/settings/tenant-company-contact?tenant=<ID>`), nicht je Angebot |
| PDF-Datei | Nur Seite 1 als Vektorgrafik; mehrseitige PDFs werden beim Hochladen abgelehnt |
| Anzahl/Größe | Mehrere Grafiken, Breite je Grafik in % der Inhaltsbreite (Vorbelegung 100 %) |
| Ausrichtung | Linksbündig, jede Grafik in eigener Zeile untereinander |
| Dateigröße | Höchstens 5 MB je Datei |
| Vorlagen | Alle PDF-Vorlagen, Wenzel- und Mandanten-PDF-Weg; ohne Grafik bleibt das PDF unverändert |

Technisch festgelegt (nicht ausdrücklich entschieden, bei Bedarf änderbar): höchstens 10 Grafiken je Mandant, Breite 10–100 %, Abstand 4 mm über jeder Grafik (wie der Zeilenabstand im Baustein), Reihenfolge = Upload-Reihenfolge (neue Grafiken hinten).

## Bedienung

Mandantenpflege → Firmendaten → Abschnitt **Grafiken am Bausteinende** (nach „Weitere Niederlassungen“). Dateien über „Grafiken hinzufügen“ wählen (Mehrfachauswahl), Breite je Grafik anpassen, „Beim Speichern entfernen“ markieren; alles wird mit **Firmendaten speichern** übernommen (gleiche Revision/Konfliktprüfung wie die übrigen Firmendaten). Fehler (z. B. mehrseitige PDF, falscher Dateityp) brechen das Speichern ohne Änderung ab.

## Technik

- `App\Services\OfferPdfCompanyGraphics`: Upload-Prüfung, Prüfung erfasster Einträge (SHA-256), HTML am Bausteinende, mPDF-Anbindung.
  - SVG: Bereinigung über `SvgSanitizer`; externe Verweise (`href`/`src` außer `#…` und eingebetteten Rasterbildern) werden abgelehnt, damit die PDF-Erzeugung nichts nachlädt. Ausgabe als `<img>` (data-URI).
  - PDF: `%PDF-`-Kennung, MIME-Prüfung, genau eine Seite, Import per FPDI. Im PDF wird Seite 1 als Formobjekt unter einem Bildschlüssel registriert und von mPDF wie ein SVG-Bild im Textfluss gesetzt (Breite in %, Seitenumbruch). Nur tatsächlich verwendete Grafiken werden importiert.
  - Jede Datei wird vor dem Speichern testweise mit mPDF gerendert; nicht darstellbare Dateien werden nicht gespeichert.
- `App\Tenancy\TenantCompanyGraphics`: Speicherung in `tenant_company_contact_graphics` (Inhalt als MEDIUMBLOB mit SHA-256), Änderungen innerhalb der Speichertransaktion von `TenantCompanyContacts::save` mit Zeilensperre, Mandantenbindung und Obergrenze. Fachaudit in `tenant_company_contact_audit` (vorher/nachher: Dateiname, Typ, Größe, SHA-256, Breite, Reihenfolge – kein Dateiinhalt). Das generische SQL-Audit wird für diese Schreibvorgänge über `withoutAudit()` ausgesetzt, weil es sonst Dateibytes protokollieren würde.
- Wenzel-Weg: `OfferContactPresentationService::company()` lädt die Grafiken des Angebotsmandanten; `OfferPdfGenerationService` registriert PDF-Grafiken vor dem Schreiben.
- Mandanten-Weg: `TenantOfferPdfCompanyContact::capture()` übernimmt die Grafiken samt Inhalt und SHA-256 in den PDF-Stand; Rendern ohne Live-Lesezugriff. Ältere Stände ohne Grafikschlüssel bleiben darstellbar.
- Gemeinsame Ausgabe: `OfferContactRenderer::companyPdfHtml()` → `offers/contact/company-pdf.php` hängt die Grafiken nach der Kontakttabelle an (auch im Kontakt-Gesamtbaustein x.1).
- Ohne Migration 503 ist alles wirkungslos: kein Formularabschnitt, kein `multipart`, keine Grafiken im PDF; die Seite ist bis auf das CSRF-Token byte-gleich zum bisherigen Stand.
- Grenzen: Der SimplePdf-Notfallweg gibt keine Grafiken aus (nur Text). Gespeicherte Freigabe-Fingerprints (`content_hash`) beziehen sich wie bisher nur auf die Angebotsinhalte, nicht auf Firmendaten/Grafiken.

## Migration

`_database/migrations/503_tenant_company_contact_graphics.sql`: neue Tabelle, additiv, wiederholbar, mit altem Code verträglich. Lokal geprüft: zweifache Ausführung, `php tools/migrate.php status` / `migrate --dry-run` / `migrate` (25 ms) / `status --check` / erneutes `migrate` (0 ausgeführt) gegen eine Kopie des Produktionsschemas (Stand 09.11.2026) in der isolierten MariaDB.

Hinweis (lesend festgestellt 12.11.2026): Produktiv enthält `schema_migrations` nur 16 Einträge (letzter 10.10.2026). `php tools/migrate.php migrate --dry-run` listet dort daher voraussichtlich deutlich mehr als 503 als offen. Vor `migrate` die Dry-Run-Liste prüfen.

## Prüfungen (lokal)

Protokoll: `_manual/nachweise/firmenkontakt-grafiken-20261112/testlauf.txt`.

- Neue Tests: `tests/offer_pdf_company_graphics_test.php` (Upload/SVG-Bereinigung/externe Verweise/mehrseitige PDF/Integrität/HTML/echtes mPDF inkl. Seitenumbruch), `tests/tenant_offer_pdf_company_graphics_test.php` (Mandanten-Stand, Reihenfolge, Unveränderlichkeit, Briefpapier, keine Live-Lesezugriffe), `tests/offer_pdf_company_graphics_generation_test.php` (Wenzel-Weg `OfferPdfGenerationService`), `tests/tenant_company_graphics_mariadb_test.php` (Migration, Speichern/Breite/Entfernen, Mandantentrennung, Grenzen, Konflikt, Audit-Rollback, `AuditedPDO`, Rechteentzug), `tests/tenant_company_graphics_browser_test.js` + `tests/support/tenant_company_graphics_page.php` (Desktop 1440/Tablet 768/Mobil 390, Feldflucht, lange Dateinamen, leerer Zustand).
- E2E über den echten Controller auf einer lokalen synthetischen Instanz (Produktionsschema, Port 8097): Hochladen SVG+PDF, Breite ändern, Ablehnung mehrseitige PDF und PNG (HTTP 422, keine Änderung), Entfernen, erneut Hinzufügen; keine `change_logs`-Einträge mit Dateiinhalt.
- Bestehende Tests: 99 PHP-Tests im betroffenen Bereich mit identischen Exitcodes zum Ausgangsstand (70 grün, 29 in beiden Ständen rot wegen fehlender Testargumente/Umgebung); Firmenkontakt-Layout ohne Grafiken in allen 9 Fällen byte-gleiches HTML.
- Visuell: Screenshots und PDF-Renderings im Nachweisordner.
- Gefundener und behobener Fehler im E2E: `bindValue()` + `execute()` scheitert unter `AuditedPDOStatement` (HY093), Umstellung auf `execute([...])`.

## Offen / nicht geprüft

- Produktive Abnahme (Upload, Migration, Darstellung im Zielsystem) steht aus.
- Produktive Grenzen `upload_max_filesize`/`post_max_size` nicht geprüft; liegen sie unter der Summe der gewählten Dateien, lehnt das Formular den Vorgang als „Ungültiges Formular“ ab.
- Kein Vorschaubild der Grafiken in der Einstellungsseite (nicht beauftragt).

## Sicherung

`../WeConnect-Sicherungen/20261112-firmenkontakt-grafiken/` (10 überschriebene Dateien, `SHA256SUMS`, `LIESMICH.md` mit Herkunft und Rücksicherung). Keine Datenbanksicherung nötig (nur neue Tabelle).
