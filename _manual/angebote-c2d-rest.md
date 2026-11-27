# Angebote C-II-d d2/d4/d5 – Statusauswertung, Angebot aus Mail, Frachtmatrix-PDF-Prüfung im Mandantenweg

Stand: 26.11.2026 · **Im Projektordner bereitgestellt, nicht hochgeladen, im Zielsystem nicht geprüft.**
Konzept: `_docs/mandantenfaehigkeit/paket-c2d-uebriges-konzept-2026-11-12.md` (D6, D7, D10). d3 (Kataloge) ist mit Grundmandant GM-1 erledigt (hochgeladen, Server-Hash gleich, 26.11.2026).
Mandantenumfang: alle Mandanten mit freigegebenem Angebotsbereich, gemeinsamer Code (D1).

## Änderungen

- **d2 – Statusauswertung (D7):** `/system/offers/analysis` ist `tenantReady`. Im Angebotsmodus nur Angebote des Arbeitsmandanten (`TenantOfferReportScope`, wie „Angebote nach Typ“, Recht `analytics.view`); Kundenbetreuer-Filter aus `customer_tenant_relations` (Bestandsmandant weiterhin `customers`). Mandanten-Angebotsliste zeigt „Auswertung“ und „Angebote nach Typ“ wie die Wenzel-Liste. Bisheriger Weg unverändert.
- **d4 – Angebot aus Mail (D6):** `/system/offers/from-mail/create` ist `tenantReady`; Bestandsmandanten-Sperre entfernt. Im Angebotsmodus: Anlegerecht des Mandanten, neues Angebot gehört dem Arbeitsmandanten (`TenantOfferWriter`: Kunde, Firma des Mandanten, interne Kontakte, Ersteller, Protokoll, Nummernkreis des Mandanten), Bausteine der gewählten Vorlage in derselben Transaktion, Wiederholschutz über einen Anfrageschlüssel je Mailauswertung. Gültigkeit/Währung aus den Mandanten-Grundwerten; ein im Mandanten gesperrter Kunde wird nicht vorbelegt. Originalmail über den Mandanten-Originalmailweg (eigenes lesbares Postfach, Aktion `source_mail.attach`); scheitert das, bleibt der Entwurf mit dem bestehenden Hinweis. Keine Kundenaktivitäts-Benachrichtigung im Mandantenweg (wie beim Mandanten-Angebotsformular). KI-Auswertung und Bedienung unverändert. Button „Angebot aus Mail“ im WeMail-Leser auch im Angebotsmodus.
  - **Grenze:** WeMail (`/mail`) ist für weitere Mandanten (Global Mind, WeCombi) nicht freigegeben; dort ist „Angebot aus Mail“ damit noch nicht erreichbar. Wirksam für Wenzel nach dessen Umschaltung bzw. sobald WeMail für weitere Mandanten geöffnet wird (eigene Entscheidung).
- **d5 – Frachtmatrix-PDF-Prüfung (D10):** `/system/offers/freight-pdf-check` ist `tenantReady`. Anzeige mit Leserecht am Angebot des Arbeitsmandanten; „Wiederaktivieren“ verlangt `offers.edit`, das Bearbeitungsrecht des Angebots im Mandanten und keine Bearbeitungssperre – **auch für Wenzel strenger als bisher** (bisher `offers.view`; ausdrücklich bestätigt).
- Danach ist unter `/system/offers*` nur noch die Preiswartung (`/system/offers/price-adjustments`) ohne Mandantenweg – bewusst nach D3 (gesondertes Projekt „globale Wartungen“). Das ist vor der Wenzel-Umschaltung zu klären.

## Prüfungen

- Lokal, isolierte Arbeitskopie, eigene MariaDB/Webinstanz mit synthetischen Daten.
- Neu: `tests/commercial_status_analysis_tenant_test.php`, `tests/tenant_offer_c2d_rest_test.php`, `tests/tenant_mail_offer_draft_mariadb_test.php` (MariaDB: Mandantenzuordnung, Nummernkreis, Bausteine, Ersteller/Protokoll, Wiederholschutz, fremde Firma/fremder Benutzer, Rücknahme), `tests/tenant_offer_c2d_rest_browser_test.cjs` (Desktop/Mobil WeCombi: Listenbuttons, Auswertung, Statistik).
- Bestehend grün: `mail_offer_draft_mariadb_test` (bisheriger Weg), `commercial_status_analysis_test`; angepasst: `tenant_offer_c2d1_links_test` (Auswertung jetzt offen).
- Regressionsvergleich 151 Tests: Arbeitsstand 21 rot = Ausgangsstand (ohne die neuen Tests), keine neuen Fehler. Nachweise `_manual/nachweise/c2d-rest-20261126/`.
- Nicht geprüft: „Angebot aus Mail“ mit echter WeMail-/Microsoft-Verbindung und KI (extern, lokal gesperrt); Originalmail-Ablage im Mandantenweg nur über die bestehende, separat getestete Klasse.
- Vorbestehend, nicht geändert: Auswertungsseite hat „Zurück zur Übersicht“ im Inhalt statt im Seitenkopf (auch bei Wenzel).

## Upload und Rückweg

- Manifest `_manual/angebote-c2d-rest-upload.json` (9 Laufzeitdateien, gemeinsam hochladen). Keine Migration.
- Sicherung `../WeConnect-Sicherungen/20261126-c2d-rest/` (Serverstand = Projektstand per Hash).
- Nach Upload prüfen: WeCombi-Angebotsliste → „Suche & Filter“ → „Auswertung“ öffnet die Auswertung nur mit WeCombi-Angeboten; Wenzel-Auswertung unverändert.

## NIS2 / Sicherheit

- Alle neuen Mandantenwege prüfen aktuelle Mandanten-, Aktions- und Objektrechte (bei Schreibwegen in der Transaktion); keine Öffnung fremder Mandantendaten; Wiederaktivieren strenger als bisher. Protokollierung unverändert bzw. über `tenant_offer_workflow_audit`.
