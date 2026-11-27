# Grundmandant GM-1 – gemeinsame Kataloge in allen Mandanten

Stand: 25.11.2026 · **Im Projektordner bereitgestellt, nicht hochgeladen, im Zielsystem nicht geprüft.**
Konzept und Entscheidungen: `_docs/mandantenfaehigkeit/grundmandant-konzept-2026-11-25.md` (G1–G7, GM1-E1..E4).
Mandantenumfang: alle Mandanten, gemeinsamer Code (GM1-E3).

## Änderungen

- `App\Tenancy\TenantBaseCatalog` (neu): gemeinsame Katalogseiten → Fachbereich. `TenantAreaBoundary::area()` verwendet sie; die Katalogrouten sind `tenantReady` (58 Deklarationen plus Ausschreibungsstatus). Zugriffsrechte der Routen unverändert.
- Weitere Mandanten: Katalog öffnet sich nur bei freigegebenem Fachbereich (Angebote, Ausschreibungen, Kundendaten, Leads). Übersicht und beide Einstellungsmenüs folgen automatisch (gemeinsamer `SettingsNavigationCatalog`).
- Bausteinseite: weitere Mandanten mit `offers.blocks` sehen die volle Bibliothek (reduzierte Ansicht aus C-II-c2b entfernt, GM1-E4); Leistungszuordnung je Baustein ohne Bestandsmandanten-Sperre.
- Hinweis „Gemeinsamer Katalog – Änderungen gelten für alle Mandanten.“ zentral in `Layout::pageStart` auf allen Katalogseiten (genehmigte Designänderung GM1-E2; `data-w-toast-ignore`, damit er nicht zum Toast wird).
- Gesperrte Ziele mit Schloss statt Fehlerseite (D12): `Ui::tenantLink` für „Preiswartung“ und „Ansprechpartner“; „Einstellungen“-Links zeigen direkt auf `/system/settings/offers` (bisheriges Weiterleitungsziel); Rücksprung Umschlagplätze bei gesperrter Intermodal-Übersicht zur Einstellungsübersicht.
- Behoben (auch live vorhanden): „Zurück zu den Einstellungen“ stand auf der Bausteinseite doppelt.
- **Mit wiederhergestellt (Nutzerentscheidung 25.11.2026):** News-Grundfunktion `/system/news`, `/show`, `/image` in `TenantAreaBoundary::NEUTRAL`. Sie war mit dem Paket „System-News auf der Mandanten-Startseite“ hochgeladen und durch den Leads-Upload (Server-mtime 25.11.2026 18:42) überschrieben worden. Das Manifest `news-mandanten-startseite-upload.json` nennt daher einen veralteten Hash für `TenantAreaBoundary.php`.
- Nicht geöffnet: Abteilungen, Kontaktrollen (teilen `ContactSettingsController::index` mit allen Kontaktschreibwegen); späteres eigenes Paket.

## Prüfungen

- Lokal, isolierte Arbeitskopie und eigene MariaDB/Webinstanz mit synthetischen Daten.
- `tests/tenant_base_catalog_test.php` (neu): Routen, Fachbereichsregel, Wenzel mit/ohne Angebotsmodus, Notschalter, Schlosslinks, News.
- `tests/tenant_base_catalog_browser_test.cjs` (neu): Desktop 1440 und Mobil 390, Wenzel und WeCombi, Hinweis, kein Überlauf, ein Rücksprung, Schlösser, Übersicht; Menüs = Übersicht geprüft.
- Regressionsvergleich 297 PHP-Tests: Arbeitsstand 40 rot, Ausgangsstand 42 rot, keine neuen Fehler (Nachweise `_manual/nachweise/grundmandant-gm1-20261125/`).
- Angepasst und ausgeführt: `tenant_offer_c2d1_links_test`, `customer_types_test`, `intermodal_controller_structure_test`, `offer_settings_new_structure_test`.
- Angepasst, **nicht ausgeführt** (nur gemeinsame Instanz 8088): `tenant_pdf_template_settings_browser_test.js`, `tenant_offer_template_maintenance_browser_test.js`.
- Vorbestehend, nicht Teil des Pakets: Link „Zonenmodelle“ (`/system/settings/zone-models`) auf Länder/Lademittel/Gewichte liefert 404.

## Upload und Rückweg

- Manifest `_manual/grundmandant-gm1-upload.json` (13 Laufzeitdateien, gemeinsam hochladen). Keine Migration.
- Sicherung `../WeConnect-Sicherungen/20261125-grundmandant-gm1/` (Serverstand = Projektstand per Hash, SHA256SUMS, LIESMICH.md).
- Nach Upload prüfen: WeCombi-Einstellungsübersicht mit Katalogeinträgen und Hinweis; `/system/news` als WeCombi-Benutzer; Wenzel-Bausteinseite mit einem Rücksprung.

## NIS2 / Sicherheit

- Zugriff weiterhin über bestehende Routenrechte plus Fachbereichsfreigabe; keine neuen Rechte, keine Mandanten-Datenöffnung (Kataloge sind global). Kontaktschreibwege bewusst nicht geöffnet. Katalogänderungen werden wie bisher über `AuditedPDO`/Audit protokolliert.
