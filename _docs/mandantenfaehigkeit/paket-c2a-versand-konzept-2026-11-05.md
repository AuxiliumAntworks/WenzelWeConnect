# Paket C-II-a „Angebotsversand im Mandantenweg“ – Bestandsaufnahme und Konzept (05.11.2026)

Grundlage: Aufteilung C-II (Nutzerentscheidung 05.11.2026, `wenzel-umstellung-bestandsaufnahme-2026-11-04.md`). Lesend erhoben am Code-Stand nach der Startwerte-Korrektur (lokal = Server). Kernstellen selbst nachgeprüft (✔).

## Bestand

- ✔ Der Versand im Mandantenweg ist weitgehend gebaut, aber hinter zwei Schaltern geschlossen:
  - `TENANT_OFFER_DELIVERY` (`TenantOfferRouteBoundary::DELIVERY`): PDF-Mail, Link-Mail, interne Mail, Kooperationsmail jeweils mit Abgleich (`reconcile`). Alle Routen sind bereits `tenantReady`; ohne Schalter 403 und deaktivierte Schaltflächen.
  - `TENANT_PUBLIC_OFFER_LINKS` (`TenantPublicOfferAccess::enabled`): Kundenlinks.
- Live: `TENANT_OFFER_READS`, `TENANT_OFFER_DELIVERY`, `TENANT_PUBLIC_OFFER_LINKS` nicht gesetzt – der Mandantenweg für Angebote ist produktiv insgesamt aus.
- PDF-Mail (`TenantOfferDelivery`): Absender persönliches M365-Postfach (`TenantOfferPersonalSender`) oder Mandanten-Versand (`TenantMailDelivery`, `tenant_mail_settings`, kein globaler Rückfall); Texte aus den Mailvorlagen des Mandanten; PDF aus dem freigegebenen Mandantenstand (`content_hash`); Freigabepflicht wie bisher (`OfferApprovalService::customerSendAllowed`); Protokolle `tenant_offer_deliveries`, Archiv, Status `sent`.
- Interne Mail (`TenantOfferInternalDelivery`): Mandanten-Versand, frisches Mandanten-PDF, Empfänger mit PDF-Recht; ohne Freigabepflicht (wie bisher).
- Kooperationsmail: Mailvorlagen des Mandanten, Absender nach `TenantSenderPreference`; KV-Einleitung beim Anlegen der Kooperation aus `tenant_cooperation_intro_settings` (seit Startwerten für Wenzel, Global Mind, WeCombi gespeichert); Kooperations-PDF für Wenzel mit bisherigem Renderer, sonst Mandanten-Renderer.
- ✔ **Kundenlink, zwei Systeme:**
  - Bisheriges Kundenportal (48-stelliger Token, `TenantOfferPublicPortal`): vollständiges Portal mit Kundenrückmeldung (Annehmen, Änderung, Ablehnen), Kontaktfotos, Downloads – **nur für Wenzel** (Host und Mandantencode `wenzel`).
  - Neuer Mandanten-Kundenlink (`TenantOfferPublicLink`): sicherer Link mit Ablaufdatum auf die Mandantendomain; Seite „Angebotsunterlagen“ **nur mit PDF-Download** (keine Rückmeldung, keine Kontaktfotos), Zugriffe protokolliert.
- ✔ **Gestaltung der öffentlichen Seite:** Farben, Logohöhe und Fußzeile werden ohne Mandantenbezug aus den globalen Einstellungen gelesen (`OfferPortalPresentationService`); Vorgaben „Wenzel Logistics“ und `www.wenzel-logistics.com`. Ein Kunde von Global Mind sähe auf dem Kundenlink die Wenzel-Fußzeile. Die Werte sind im Mandantendesign je Mandant vorhanden (`TenantDesignParameterCatalog::PORTAL`/`ACTIONS`), werden auf der öffentlichen Seite aber nicht verwendet.
- Feste Wenzel-Bezüge auf dem Versandweg: Antwortadress-Regel des bisherigen Wegs nur für Wenzel (gewollt); Vertriebs-Hinweismail und Signaturen über die globale Kontakttabelle `wenzel_contacts` (gemeinsam für alle Mandanten, Querschnittsthema „Kontakte“).
- Tests: Viele Bausteintests vorhanden; keiner prüft die Schalter `TENANT_OFFER_DELIVERY`/`deliveryClosed`, keiner den Mandanten-Kundenlink oder die interne Mail als Ablauf.

## Entscheidungen (Nutzer, 05.11.2026)

- **V1 – Kundenlink:** Das bestehende Kundenportal wird generisch für jeden Mandanten nutzbar (eigene Domain, Kundenrückmeldung Annehmen/Änderung/Ablehnen, Kontaktfotos, Downloads), gleiche Abläufe wie bei Wenzel.
- **V2 – Gestaltung:** Die öffentliche Angebotsseite verwendet Farben, Logo und Fußzeile aus dem Mandantendesign des Mandanten, zu dem der Link gehört (Grundwert/Vererbung wie in den Einstellungen). Wenzels Seite bleibt unverändert, solange Wenzel auf dem bisherigen Weg ist.
- **V3 – Aktivierung:** C-II-a wird lokal vollständig gebaut, geprüft und bereitgestellt; die Schalter bleiben produktiv aus bis zur gesonderten Angebotsfreischaltung für Global Mind (eigener Schritt mit Sicherung, Postfachprüfung und Freigabe).
- **V4 – Portalbasis (Nutzerentscheidung 05.11.2026):** Das Portal für weitere Mandanten baut auf dem vorhandenen sicheren Kundenlink auf (`tenant_offer_customer_links`: nur Hash gespeichert, Ablauf 1–90 Tage beim Senden wählbar, Widerruf, Zugriffsprotokoll). Die Seite erhält Angebotsübersicht, Kontaktfotos, Kundenrückmeldung (Annehmen/Änderung/Ablehnen) und Downloads wie das Wenzel-Portal. Kein Klartext-Token, keine neue Tabelle für die Bindung. Unterschied zu Wenzel: Links laufen nach der gewählten Frist ab. Wenzels bestehende Portal-Links (`offers.public_access_token`) bleiben bis zur Wenzel-Umschaltung auf dem bisherigen Weg; die dafür vorbereitete Bindung `tenant_offer_public_links` existiert nur lokal (Befund) und wird erst bei der Wenzel-Umschaltung behandelt.

## Arbeitspunkte

1. Portalseite auf dem sicheren Kundenlink (Übersicht, Kontaktfotos, Rückmeldung, Downloads) mit derselben Darstellung wie das bestehende Portal.
2. Gestaltung der öffentlichen Seite aus dem Mandantendesign des Link-Mandanten (V2).
3. Prüfung des gesamten Versandablaufs lokal mit eingeschalteten Schaltern (PDF-Mail, Link-Mail, interne Mail, Kooperationsmail, Abgleich) ohne echten Versand; fehlende Ablauftests ergänzen (Schalter, Kundenlink, interne Mail).
4. Wenzel bleibt unverändert (Vorher/Nachher-Vergleich bisheriger Weg).
- **V5 – Rückfall der Gestaltung (Nutzerentscheidung 05.11.2026):** Hat ein weiterer Mandant keinen eigenen Wert für Portal-Bezeichnung, -Fußtext, Webseite, Impressum oder Logo, zeigt das Portal den Mandantennamen, keine Links und kein Logo – nie die Wenzel-Werte aus Grundwert oder Katalog.
- **Portal-Darstellungsfehler (Nutzerauftrag 05.11.2026, „beheben“):** Im bestehenden Kundenportal (auch Wenzel) fehlte die Primärfarbe; die Schaltfläche „Angebot herunterladen“ im Kopf war unsichtbar, „PDF herunterladen“ weiß. Jetzt zentrale Primärfarbe aus `Layout::settings()` (Designregel „zentral verwaltet“). Status `approved` heißt „Freigegeben“ statt „Approved“.

## Umsetzung (05.11.2026, Arbeitskopie `wc-c2a`)

- Neu: `TenantOfferLinkGrant` (Sitzungsfreigabe nach Tokenprüfung: Link-ID + Token-Hash, 30 Minuten), `TenantOfferPortalDesign` (Mandantendesign, Logo als Data-URI, Rückfall V5).
- `TenantPublicOfferAccess` prüft neben Wenzels Token auch die Link-Freigabe bei jedem Zugriff (Hash, Widerruf, Ablauf, freigegebenes Dokument, Mandantenzugang, Arbeitsbereich, Mandantendomain, Schalter). Portalbausteine (Seite, Rückmeldung, Annahme-Archiv, Benachrichtigung, Kontaktfoto, PDF-Erfassung) akzeptieren beide Nachweise.
- `/angebot?link=…`: ohne Freigabe Prüfseite (Fragment-Token → `/angebot/access`), danach dasselbe Portal wie Wenzel; Rückmeldung per POST auf denselben Link. Download des beim Senden gebundenen PDFs.
- Leistungsauflösung (C11) jetzt auch auf dem öffentlichen Weg: `TenantWarehouseCatalogReader::within()` bindet nur das Lesen des Lagerkatalogs an den Mandanten des geprüften Links (kein Sitzungs- oder Rechtekontext). Inhalt identisch zur internen PDF-Erzeugung; vorher scheiterte das Annahme-Archiv.
- Wenzels Portal: HTML byte-gleich bis auf die ergänzte Primärfarbe (Vorher/Nachher-Rendering, vier Zustände).

## Voraussetzungen der Freischaltung für Global Mind (gesonderter Schritt, V3)

1. `TenantDomain::enforceSetupLock` sperrt `weconnect.global-mind.at` fest im Code (503 „wird eingerichtet“) – Kundenlinks laufen über diese Domain.
2. Schalter `TENANT_OFFER_READS` (bzw. Angebotsfreigabe Global Mind), `TENANT_OFFER_DELIVERY`, `TENANT_PUBLIC_OFFER_LINKS`.
3. Mail-Konfiguration je Mandant (Migration 380, Bindung `tenant_mail_configuration_binding` aktiv) und Versandweg von Global Mind (`tenant_mail_settings`) – live noch nicht geprüft; ohne aktive Bindung lehnt die Kundenbenachrichtigung weitere Mandanten ab.
4. Design von Global Mind: Portal-Bezeichnung, Logo, Webseite/Impressum pflegen (sonst Rückfall V5).
5. Prüfliste „Texte mit Wenzel“ (Mailvorlagen) bearbeiten.
6. Offen aus Arbeitspunkt 3: lokaler Ablauftest des Mail-Versands mit eingeschalteten Schaltern (PDF-Mail, Link-Mail, interne Mail, Kooperationsmail, Abgleich) ohne echten Versand. In C-II-a geprüft wurden nur Kundenlink-Portal und Schalter; benötigt eine lokale Testdatenbank mit Migration 380.

## Produktivstand

05.11.2026 hochgeladen; lesend nachgeprüft (prod-probe31: 20/20 Hashes, PHP-Syntax, Schalter nicht gesetzt, Fehlerlog ohne Befund); Wenzel-Kundenportal vom Nutzer abgenommen (Kopf-Schaltfläche, grüne PDF-Schaltfläche, „Freigegeben“).

## Prüfstand

- `tests/tenant_offer_link_portal_mariadb_test.php` (vorher rot, nachher grün): Link-Freigabe, alle Sperrgründe, Schalter, Wenzels Token unverändert, Sitzungsfreigabe ohne Token, Kundenentscheidung nur am gebundenen Angebot, fremde Domain abgelehnt.
- `tests/tenant_offer_link_portal_browser_test.js` (synthetische Webinstanz, Testdomain `kunden.globalmind.test` nur lokal; mehrfach grün): fremde Domain abgelehnt, Portal mit Mandantenbezeichnung, keine Wenzel-Links/-Logo, Download = gebundenes PDF, Desktop/Mobil ohne seitliches Scrollen, Annahme mit Archivbeleg, keine JavaScript-Fehler.
- `tests/tenant_offer_delivery_switch_test.php`: Versand- und Kundenlink-Schalter.
- Regressionsvergleich: 24 + 11 betroffene Bestandstests gleich wie vorher. Der Betriebs-Browsertest `tenant_offer_operation_browser_test.js` ist bereits im Ausgangsstand rot (erwartet eine ältere lokale Mandanteneinrichtung).
- Lokale Grenzen: Kundenbenachrichtigung nicht inhaltlich geprüft (synthetische DB ohne Migration 380); Testinstanz-Router lokal um Testdomain/Origin erweitert (nur `/private/tmp`).
