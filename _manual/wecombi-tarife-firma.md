# WeCombi: Katalogtarife und anbietendes Unternehmen (09.11.2026)

Konzept und Entscheidungen: `_docs/mandantenfaehigkeit/wecombi-angebote-freischaltung-konzept-2026-11-09.md`.

## Änderungen
- **Katalogtarife (Nutzerentscheidung 09.11.2026):** Tarifsätze des Altmandanten (Wenzel), die nicht im Angebot importiert
  wurden (`matrix_key` nicht `offer_import_…`), sind für jeden weiteren Mandanten lesbar, auch für künftige Sätze.
  `TenantOfferResources::sharedTariffCondition()` wird in `permitted()`/`filter()` und in
  `LegacyOfferResourceFilter::scope()` verwendet. Ändern bleibt Eigentümern vorbehalten (`LegacyOfferTenantGate::tariff`).
  Produktiv betrifft das 7 Katalogsätze. Wirkung erst im Mandanten-Angebotsweg (`TENANT_OFFER_READS`, produktiv aus).
- **E1:** Im Wenzel-Angebotsweg werden anbietende Unternehmen, die einem anderen Mandanten gehören, nicht angeboten
  (Formularliste, Vorauswahl inkl. Intermodal-Abteilung, Speichern neuer/geänderter Auswahl, Firmenfilter der Liste).
  Bestehende Angebote behalten ihre Firma. Kundendokumente laufen produktiv im Mandantenmodus und filtern bereits nach
  Eigentum/Freigabe. Die Wenzel-Nummernkreiseinstellungen bleiben unverändert (nicht beauftragt).
- **Daten:** `_manual/wecombi-firma-zuordnung-2026-11-09.sql` ordnet `WeCombi GmbH` dem WeCombi-Mandanten zu
  (eine Zeile; `tenant_company_identity_assignments` ordnet sie bereits WeCombi zu).

## Reihenfolge
1. Dateien laut `wecombi-tarife-firma-upload.json` hochladen.
2. SQL ausführen, Kontrollabfrage prüfen.
3. Wenzel: „Neues Angebot“ – Auswahl ohne WeCombi GmbH, Vorauswahl Wenzel Logistics (auch für Abteilung Intermodal).

## Nachweis und Grenzen
Lokal geprüft (siehe Uploadliste). Keine Browser-/Sichtprüfung: Die gemeinsame lokale MariaDB-Testinstanz startet nicht
(Systemtabellen im Datenverzeichnis fehlen) und wurde nicht eigenmächtig neu aufgebaut. Die Sichtprüfung des Formulars
erfolgt daher erst produktiv nach der SQL. Sicherung: `../WeConnect-Sicherungen/20261109-wecombi-tarife-firma/`.
