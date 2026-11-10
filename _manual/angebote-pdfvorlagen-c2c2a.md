# Eigene Jahres- und Tagespreisofferte je Mandant – Technik (Paket C-II-c2a)

Stand 06.11.2026: lokal isoliert geprüft, am 06.11.2026 hochgeladen, Migration 488 eingespielt und lesend nachgeprüft (5/5 Dateien und Migration hashgleich, nur noch nicht eindeutiger Index, 3 Vorlagen unverändert, Seite erreichbar). Entscheidung T2 und Umsetzung: `_docs/mandantenfaehigkeit/paket-c2c-vorlagenpflege-konzept-2026-11-06.md`.

## Wirkung

- Bereitet eigene Kopien der PDF-Vorlagen Jahresofferte und Tagespreisofferte je Mandant vor (T2). **Sofort keine sichtbare Änderung:** Kopien entstehen erst, wenn der Schalter für Vorlagenkopien eingeschaltet und „Startwerte übernehmen“ je Mandant ausgeführt wird (T3, eigener Schritt).
- Danach gilt: Im Mandantenweg wird die eigene Kopie bevorzugt (sonst die freigegebene Wenzel-Vorlage); Wenzel sieht keine Mandantenkopien – weder in der Vorlagenauswahl, beim Briefpapier noch im PDF-Bereich der Bausteine. Bestehende Mandantenangebote mit der Wenzel-Vorlage bleiben unverändert (Freigabe bleibt bestehen). Ein bereits hochgeladenes Briefpapier des Mandanten wird auf die Kopie übernommen.

## Upload und Migration

1. Uploadliste `angebote-pdfvorlagen-c2c2a-upload.json` (5 Dateien, 1 neu): zuerst `app/Tenancy/TenantPdfTemplates.php`.
2. Danach Migration **488** `_database/migrations/488_offer_pdf_template_key_per_tenant.sql` **einzeln** einspielen (z. B. phpMyAdmin), nicht über `tools/migrate.php`. Sie ändert nur Indizes (eindeutiger Index auf `offer_templates.pdf_layout_key` wird durch einen normalen ersetzt), keine Daten; wiederholbar.
3. Sicherung und Rückweg: `../WeConnect-Sicherungen/20261106-angebote-pdfvorlagen-c2c2a/LIESMICH.md`.
