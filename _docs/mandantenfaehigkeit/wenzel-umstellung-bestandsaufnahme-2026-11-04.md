# Wenzel vollständig auf den Mandantenweg – Bestandsaufnahme (04.11.2026)

Lesend erhoben am Code-Stand nach Paket C-I (lokal = Server, hashgleich). Kernaussagen stichprobenartig im Code nachgeprüft (markiert mit ✔). Live-Fakten aus der lesenden Serverprüfung vom 04.11.2026. Keine Änderung, keine Entscheidung; Reihenfolge und Umfang sind vom Nutzer festzulegen.

## Warum Wenzel heute auf dem bisherigen Weg bleibt

- ✔ `TenantAreaReleases::LEGACY_OWNER_PENDING = ['customers','offers']`: Kunden und Angebote sind für Wenzel nicht freischaltbar. Ausschreibungen sind für Wenzel freigeschaltet (live).
- ✔ Ohne Freischaltung sind `OfferReadMode`/`CustomerReadMode` für Wenzel aus; die meisten Mandantenrouten fallen auf die bisherigen Controller zurück.
- ✔ Würde der Angebotsmodus für Wenzel eingeschaltet, sperrt `TenantOfferRouteBoundary` jede nicht als `tenantReady` erklärte Route unter `/system/offers*` (403) und den Versand ohne `TENANT_OFFER_DELIVERY`. `TenantTenderRouteBoundary` sperrt entsprechend `/system/tenders*`, `/tender/*`, `/ausschreibung/*`.
- Live: alle 879 Angebote haben `tenant_id=1`. Eine Übernahmeprüfung für Angebote (Ersteller/Zuordnungen für den Lesefilter, vgl. `TenantOfferActorBootstrap`, `tools/assign-wenzel-offer-actors.php`) fehlt in den Freigabevoraussetzungen.

## Je Modul

| Modul | Mandantenweg | Noch nicht mandantenfähig / Lücken (Auszug) |
| --- | --- | --- |
| Kunden | vorhanden | Wenzel liest/schreibt Spalten in `customers` (Spiegel B-II-a). Nicht `tenantReady`: Anlageprotokoll, Transportpreise, Angebotsauswertung, Standard-Angebotskontakte, Dokumentbestellzugang, Portalzugang, Preislisten, Adressbuch-Sync, Kontakt-Vorstellung. Mandanten-Teilansichten deutlich reduziert (Angebote, Dokumente, Umsätze, Leads, Ausschreibungen). |
| Angebote | vorhanden (C-I, 94 `tenantReady`-Deklarationen) | rund 45 Routen nicht `tenantReady`: Katalogpflege (Bausteine, Leistungen, SVS, Zuschläge, Vorlagen), Angebot aus Mail, Auswertung, Dokumente, Logistik übernehmen, Kontakt anlegen, Preisanfragen (16 Routen), KI-Adresse/-Ladung, öffentliches `/angebot`. Versand gesperrt bis `TENANT_OFFER_DELIVERY`. ✔ KV-Einleitung für Wenzel nicht übernommen (`TenantCooperationIntroSettings` wirft Ausnahme). ✔ Portal-Token im Mandantenmodus abgeschaltet. Freigabefilter „Meine Freigaben“ im Mandantenmodus nicht verfügbar. |
| Ausschreibungen | vorhanden, für Wenzel freigeschaltet | Freigabe-/Ergebnisversand, Bieteranfragen, öffentliche `/tender/*`-Seiten laufen über den bisherigen `TenderController` (nicht `tenantReady`); `TenderRepository` nutzt `wenzel_contacts`. Installer mit Standard `'wenzel'`. |
| Leads | nur Wenzel (`TENANT_LEAD_WORKFLOWS`) | keine `tenantReady`-Route, für weitere Mandanten gesperrt; Bestandsleads fest Wenzel zugeordnet. |
| Kundendokumente | eigener Umschaltweg (`TenantCustomerDocumentMode`) | `CustomerDocumentService` mit `wenzel_contacts`. |
| Umsätze | nur Kunden-Teilansicht | Umsatzmodul ohne Mandantenbezug. |
| Mail/WeMail | teilweise | Mailzuordnung liest Kunden-Altspalten ohne Mandantenbezug; Erinnerungsabsender mit Standard `angebote@wenzel-logistics.com`. |
| Newsletter | Bindung je Mandant | ✔ ohne aktive Bindung nur Wenzel auf dem bisherigen, nicht isolierten Weg; Zielgruppe nach `customers.status/customer_type`. |
| Kundenportal | Mandantenvariante vorhanden | ✔ `TenantPublicOfferAccess` lässt nur Hosts des Mandanten `wenzel` zu. |
| Transportaufträge | nein | lesen `customers` ohne Mandantenbezug; im Mandantenmodus abgeschaltet. |
| Dashboard | nein | ✔ zählt `offers` ohne Mandantenfilter, liest `customers.responsible_user_id`. |
| Einstellungen | 2 Routen `tenantReady` | `offer_settings` global (rund 35 Leser; nach C14.1 bleibt das so). ✔ Mandanten-PDF liest für Wenzel weiterhin `offer_settings` statt Mandantendesign. |
| Importe/Cron | nein | MwSt.-Prüfung, Routentool, M365-Adressbuch, Abgleichsimport ohne Mandantenbezug; Cron-Routen ohne Mandantenkontext. |
| Kontakte | global | interne Kontakte durchgehend in globalen Tabellen `wenzel_contacts*` (sehr viele Fundstellen). |

Fest kodierte Mandantenbezüge: rund 90 Stellen mit `'wenzel'` (z. B. ✔ `OfferTenantOwnershipService` ordnet Angebote ohne Mandant Wenzel zu, `LeadTenantOwnership`, `FreightConverterAccess`), rund 140 Texte mit „Wenzel Logistics“/`wenzel-logistics.com`. Keine Literale für Mandanten-ID 1.

## Die wesentlichen Hindernisse

1. Freigabesperre für Kunden/Angebote bei Wenzel; fehlende Übernahmeprüfung für Angebote.
2. Rund 45 Angebotsrouten ohne Mandantenweg (Preisanfragen, Angebot aus Mail, KI-Import, Logistik übernehmen, Katalogpflege).
3. Versand (Mail, Kundenlink, Kooperation) für den Mandantenweg noch nicht freigegeben.
4. KV-Einleitung für Wenzel nicht übernommen.
5. Ausschreibungen: Versand, Bieteranfragen und öffentliche Seiten nur auf dem bisherigen Weg.
6. Kundenportal, Transportaufträge, SMS im Mandantenmodus abgeschaltet ohne Ersatz.
7. Umsätze, Dashboard, MwSt.-Prüfung, Adressbuch, Routentool, Abgleich ohne Mandantenbezug.
8. Mandanten-Teilansichten der Kundenseite funktional reduziert.
9. Wenzel-Sonderwege im Mandanten-PDF und in der Nummerierung.
10. Fest kodierte `'wenzel'`-Bezüge und globale `wenzel_contacts*`-Tabellen.

## Nicht belegt / offen

- Welche Kundenspalten Lead-Statistik und Lead-Verknüpfungssuche genau lesen.
- Die im B-II-Konzept genannten „12 Schreibwege“: belegt sind 7 Dienste und 2 Controller.

## Entscheidung Reihenfolge (Nutzer, 04.11.2026)

1. Startwerte-Paket (C13/C14).
2. C-II: fehlende Angebotsfunktionen und Versand im Mandantenweg.
3. Wenzel-Angebote umschalten (Übernahmeprüfung, PDF/Nummerierung ohne Wenzel-Sonderweg).
4. Kunden B-II-b mit vollständigen Teilansichten.
5. Ausschreibungs-Rest.
6. Querschnittsmodule (Dashboard, Umsätze, Portal, Transport, Leads, Newsletter, Importe, Kontakte).

## Entscheidung Aufteilung C-II (Nutzer, 05.11.2026)

C-II in vier Teilpakete: (a) Versand (PDF-Mail, interne Mail, Link-Mail, Kooperationsmail mit KV-Einleitung, Kundenlink, öffentliche Angebotsseite für Mandanten-Domains); (b) Spezialfunktionen aus C7 (Preis-/Spotanfragen, KI-Adresse, KI-Ladung, Logistik übernehmen, Kontakt anlegen); (c) Mandantenpflege Mustertexte/Angebotsvorlagen und Nachholen der Vorlagenkopien (S10); (d) Übriges (Angebot aus Mail, Auswertung, Dokumente, Frachtmatrix-PDF-Prüfung, Standard-Kundenbetreuer, „Meine Freigaben“, gemeinsame Katalogseiten im Angebotsmodus). Beginn mit (a) Versand.
