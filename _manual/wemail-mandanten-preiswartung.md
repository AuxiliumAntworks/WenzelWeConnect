# WeMail in allen Mandanten und Entfernung der globalen Preiswartung

Stand: 26.11.2026 · **Im Projektordner bereitgestellt, nicht hochgeladen, im Zielsystem nicht geprüft.**
Nutzerentscheidungen 26.11.2026 (Konzept `_docs/mandantenfaehigkeit/paket-c2d-uebriges-konzept-2026-11-12.md`, Abschnitt „Nutzerentscheidungen 26.11.2026“). Mandantenumfang: alle Mandanten, gemeinsamer Code; Wenzel unverändert (außer Wegfall der Preiswartung).

## WeMail

- WeMail ist in jedem Mandanten eine **Grundfunktion** (`App\Tenancy\TenantWeMail::BASIC`, eingebunden in `TenantAreaBoundary`): Posteingang, Lesen, Anhang laden, Antworten/Weiterleiten, Ordner, Verschieben, Löschen in den eigenen Microsoft-Postfächern des Benutzers. Routenrechte unverändert (`customers.edit`). Menüpunkt „WeMail“ erscheint damit auch bei Global Mind/WeCombi.
- Antworten/Weiterleiten senden wie bisher aus dem gelesenen Postfach mit dem eigenen Microsoft-Zugang; die Senderechte prüft Microsoft. Eine zusätzliche Postfachfreigabe je Mandant gibt es für WeMail nicht (Entscheidung „wie eigene Mailkonten“).
- **Folgeaktionen je Fachbereich** (`TenantWeMail::actionOpen`): aktiv nur bei freigegebenem Fachbereich **und** aktivem Mandantenweg, sonst mit Schloss und Tooltip (D12):
  - Lead (neu / zu bestehendem Lead): Fachbereich Leads + `TENANT_LEAD_WORKFLOWS` (Postfach muss dem Mandanten zugeordnet sein, `LeadMailTenantContext`).
  - Anhänge zu Unternehmen: Kundendaten + Mandanten-Dokumentweg (aktiv mit Angebotsmodus); Unternehmenssuche ohne im Mandanten gesperrte/archivierte Kunden.
  - Angebot aus Mail: Angebote (Paket C-II-d d4).
  - Als Original-/Ergebnisdokument: Ausschreibungen + `TENANT_TENDER_WORKFLOWS` (`TenantTenderResultMail`).
  - Zuordnungsseite und -suche prüfen das Ziel serverseitig erneut.

## Globale Preiswartung entfernt

- Entfernt: Routen `/system/settings/price-adjustments` und `/system/offers/price-adjustments`, `OfferPriceAdjustmentSettingsService`, Ansicht `settings/price-adjustments.php`, Menüeintrag „Preiswartung“, Buttons auf Bausteine/Leistungen; Hinweis im SVS-Baustein verweist nur noch auf „SVS-Staffel“. Preise werden direkt im Angebot erhöht („Preise erhöhen“).
- Unverändert: Tabellen (z. B. `price_adjustment_runs`, live leer), Recht `offers.price_adjustments` (ohne Verwendung), Zuschläge je Angebot (`offer_freight_price_adjustments`).
- Damit hat jeder `/system/offers*`-Pfad einen Mandantenweg.

## Prüfungen

- Lokal, isolierte Arbeitskopie, eigene MariaDB/Webinstanz mit synthetischen Daten.
- Neu: `tests/tenant_wemail_test.php` (Grundfunktion, Folgeaktionen je Bereich/Modus, Wenzel/ohne Kontext unverändert, Preiswartung entfernt), `tests/tenant_wemail_browser_test.cjs` (Desktop/Mobil, WeCombi und Wenzel: Menüpunkt, WeMail-Seite, Preiswartung 404/kein Eintrag).
- Angepasst: `router_declarative_permissions_test`, `tenant_backend_design_test`, `tenant_base_catalog_test` und `_browser_test`, `tenant_offer_c2d1_links_test`, `tenant_offer_c2d_rest_test`; entfernt: `offer_price_adjustments_settings_new_structure_test`.
- Regressionsvergleich 474 Tests: keine neuen Fehler (rote Tests = Ausgangsstand). Nachweise `_manual/nachweise/wemail-preiswartung-20261126/`.
- **Nicht geprüft:** WeMail mit echter Microsoft-Verbindung (lokal gesperrt); `tenant_wemail_design_mariadb_test` und `tenant_wemail_domains_mariadb_test` (nicht auf der eigenen Testinstanz einrichtbar, im Ausgangsstand gleich).

## Upload und Rückweg

- Manifest `_manual/wemail-mandanten-preiswartung-upload.json`: 13 Laufzeitdateien hochladen, **2 Dateien auf dem Server löschen** (`app/Services/OfferPriceAdjustmentSettingsService.php`, `app/Views/settings/price-adjustments.php`). Bleiben sie liegen, sind sie unerreichbar (keine Route). Keine Migration.
- Sicherung `../WeConnect-Sicherungen/20261126-wemail-preiswartung/` (inkl. der gelöschten Dateien).
- Nach Upload prüfen: als Global-Mind-/WeCombi-Benutzer Menüpunkt WeMail, Posteingang laden, Folgeaktionen ohne Freigabe mit Schloss; Wenzel-WeMail unverändert; Einstellungen ohne „Preiswartung“.

## NIS2 / Sicherheit

- WeMail nutzt ausschließlich die eigenen Microsoft-Zugänge des Benutzers; Folgeaktionen schreiben nur über bestehende Mandantenwege mit aktuellen Rechte- und Mandantenprüfungen; ohne aktiven Mandantenweg gesperrt, damit nichts ohne Mandantenbezug geschrieben wird.
