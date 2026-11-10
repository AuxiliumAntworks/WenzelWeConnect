# Angebots-PDF-Dateiname mit großgeschriebenem Präfix (06.11.2026)

Nutzerauftrag 06.11.2026: Dateinamen der Angebots-PDFs `angebot-WEL26-00869.pdf` → `ANGEBOT-WEL26-00869.pdf`.
Nutzerentscheidung 06.11.2026 zu den ID-basierten Mandantennamen: nur Großschreibung des Präfixes, ID bleibt.

## Änderung (nur Dateiname, PDF-Inhalt unverändert)

| Ablauf | Vorher | Nachher | Datei |
| --- | --- | --- | --- |
| PDF-Download/-Anzeige (Wenzel-Pfad) | `angebot-<Nummer>.pdf` | `ANGEBOT-<Nummer>.pdf` | `app/Services/OfferPdfService.php` |
| Mailanhang und Mandanten-PDF-Ausgabe (gemeinsamer Helfer) | `angebot-<Nummer>.pdf` | `ANGEBOT-<Nummer>.pdf` | `app/Services/OfferPdfAttachmentService.php` |
| Kundenlink (Mandantenpfad), neu angelegte Links | `angebot-<Nummer>.pdf` | `ANGEBOT-<Nummer>.pdf` | `app/Tenancy/TenantOfferPublicLink.php` |
| Vorbereitetes / freigegebenes Freigabedokument | `angebot-<ID>.pdf` / `freigabe-angebot-<ID>.pdf` | `ANGEBOT-<ID>.pdf` / `FREIGABE-ANGEBOT-<ID>.pdf` | `app/Tenancy/TenantOfferPdfOutput.php` |
| Archivdownload (Mandantenpfad) | `angebot-<ID>-archiv-<Dok>.pdf` | `ANGEBOT-<ID>-archiv-<Dok>.pdf` | `app/Tenancy/TenantOfferArchive.php` |
| Ersatzname interne Weitergabe | `angebot-<ID>.pdf` | `ANGEBOT-<ID>.pdf` | `app/Tenancy/TenantOfferInternalDelivery.php` |

Zeichenbereinigung der Angebotsnummer unverändert. Bereits angelegte Kundenlinks behalten ihren gespeicherten Dateinamen (`tenant_offer_customer_links.file_name`); keine Datenmigration, historische Versand-/Downloadprotokolle unverändert.

## Prüfung (lokal)

- `php -l` aller sechs Dateien.
- `tests/tenant_offer_pdf_filename_test.php`, `tests/offer_pdf_attachment_service_test.php` (Erwartungen auf `ANGEBOT-` angepasst): bestanden.
- Neu `tests/offer_pdf_filename_uppercase_test.php` (Quelltextgrenze aller sechs Pfade): bestanden.
- `tests/tenant_offer_workflow_mariadb_test.php` (isolierte MariaDB, inkl. Versand-, Kundenlink- und Downloadfälle mit angepassten Erwartungen): bestanden (Exitcode 0).
- Nicht geprüft: Download im Zielsystem nach Upload (Dateiname im Browser/Mailanhang). Keine Oberflächen-, Layout- oder PDF-Inhaltsänderung.

## Upload

Sechs Dateien laut `angebot-dateiname-gross-upload.json`, Reihenfolge beliebig, keine Migration/Aktivierung.
Server-Ausgangsstand 06.11.2026 lesend per SHA-256 = HEAD. Sicherung: `../WeConnect-Sicherungen/20261106-angebot-dateiname-gross/` (mit `SHA256SUMS` und Rücksicherungsanleitung).
