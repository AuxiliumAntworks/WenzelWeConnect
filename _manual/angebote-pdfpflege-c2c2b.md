# PDF-Layout-Pflege je Mandant (Paket C-II-c2b)

Stand 06.11.2026: lokal isoliert geprüft, am 06.11.2026 hochgeladen, lesend nachgeprüft (6/6 hashgleich, Seite erreichbar) und vom Nutzer an Wenzels Bausteinen abgenommen. Entscheidungen T6/T7 und Umsetzung: `_docs/mandantenfaehigkeit/paket-c2c-vorlagenpflege-konzept-2026-11-06.md`.

## Wirkung

- **Weitere Mandanten** (Angebotsbereich freigegeben, Angebots-Administration oder Sysadmin): Einstellungen → „Bausteine“ zeigt nur die Bausteine mit PDF-Vorlageneinstellungen (Deckblatt, Einleitung, Kontakt) und je Baustein die eigenen PDF-Vorlagen des Mandanten (Jahres-/Tagespreisofferte) zum Einstellen. Die gemeinsame Bausteinbibliothek ist dort weder sichtbar noch änderbar. Bis eigene Vorlagen per „Startwerte übernehmen“ entstehen (T3), erscheint „Noch keine eigenen PDF-Vorlagen“.
- **Wenzel:** unverändert (vollständige Bibliothek, PDF-Reiter nur mit Wenzel-Vorlagen).

## Upload

Uploadliste `angebote-pdfpflege-c2c2b-upload.json` (6 Dateien, 1 neu): zuerst `app/Views/settings/blocks-tenant-pdf.php` und `app/Tenancy/TenantOfferTemplateMaintenance.php`, `app/Http/routes.php` zuletzt. Keine Migration. Sicherung: `../WeConnect-Sicherungen/20261106-angebote-pdfpflege-c2c2b/`.

## Befund (nicht geändert)

Lokal antwortet Wenzels Bausteinbibliothek bereits im Ausgangsstand mit HTTP 500 („Data truncated for column 'block_type'“ aus einer Intermodal-Schemahilfe bei strikter lokaler MariaDB). Produktiv nicht beobachtet; gehört zum Intermodal-Paket.
