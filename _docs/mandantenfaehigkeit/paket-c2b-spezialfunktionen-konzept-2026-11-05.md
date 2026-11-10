# Paket C-II-b „Spezialfunktionen im Mandantenweg“ – Bestandsaufnahme und Konzept (05.11.2026)

Grundlage: Aufteilung C-II (Nutzerentscheidung 05.11.2026), Entscheidung C7 (`paket-c-angebote-konzept-2026-11-03.md`) und Nutzerentscheidung 02.11.2026 Nr. 4 (`../projektauftrag-mandantenfaehigkeit.md`): Preisanfragen und die übrigen Angebotsfunktionen erhalten vollständige Mandantenwege, bevor Angebote für weitere Mandanten freigeschaltet werden. C7 (deaktiviert in C-I) war der Zwischenstand; C-II-b löst ihn ab. Lesend erhoben am Projektordner (lokal = Server nach C-II-a). Kernstellen selbst nachgeprüft (✔).

## Sperrmechanik (Bestand)

- Mandantenmodus `OfferReadMode` / `LegacyOfferTenantGate::active()`; produktiv aus.
- ✔ Routen mit `tenantReady=false` antworten im Mandantenmodus mit 403 (`TenantOfferRouteBoundary`, `TenantAreaBoundary`); `tests/tenant_route_policy_test.php` hält die Sperre fest.
- `LegacyOfferTenantGate::denyInTenantMode()` sperrt einzelne Aktionen in mandantenfähigen Routen; Oberfläche zeigt deaktivierte Schaltflächen mit Schloss.

## Bestand je Funktion

### 1. Tagespreis-/SPOT-Preisanfragen an Disponenten
- Routen `/system/offers/price-requests*` (16 Routen) nicht mandantenfähig; im Baustein-Editor `denyInTenantMode` für Anfrage starten/senden und Übernahme; Disponentenauswahl im Mandantenmodus leer.
- ✔ Empfänger: `SpotPriceRequestService::dispatcherUsers()` – alle Benutzer mit globaler Rolle Disponent, ohne Mandantenbezug.
- Tabellen `spot_price_requests`, `spot_price_request_dispatchers`, `…_messages` ohne `tenant_id` (laut `tabellen.md` Mandantendaten). Liste, Formular (Kunden/Kontakte bis 2500) ohne Mandantenfilter.
- ✔ Versand über `MailSenderService::context()` mit Rückfall `angebote@wenzel-logistics.com`/„Wenzel Logistics“, globalem Transport und globaler Archiv-BCC; nur Texte mandantenbezogen (`TenantMailTemplateStore`). Folgebenachrichtigungen ebenso global.
- Wiederverwendbar: `TenantMailDelivery`, `TenantSenderPreference`, Empfängermuster über Mandantenmitgliedschaft (`TenantOfferInternalDelivery`, `TenantOfferApprovalNotification`), Mandantenrolle `disponent`, `TenantOfferAccess`.

### 2. KI-Adresserkennung
- Route `address-ai/extract` gesperrt, Kontext zusätzlich `LegacyOfferAccess::requireLegacy()`. Schreibt nichts, liefert Vorschlag.
- KI-Einstellungen, Schlüssel und Budget installationsweit (`AiSettingsService`, `OpenAiCreditService`); Protokoll `ai_request_logs` speichert bereits `tenant_id`.

### 3a. KI-Lademittelerkennung (SPOT-Baustein)
- Route `loading-import/extract` gesperrt; ✔ `OfferLoadingImportContextService` hat keine eigene Mandanten-/Objektprüfung (nur Routensperre).
- Sendet bei Option `use_customer_addresses` Kundenadressen (gemeinsamer Kundenstamm) an den KI-Dienst; globaler Lademittelkatalog.

### 3b. „Mit KI erkennen“ auf der Frachtseite (Frachtmatrix-KI-Import)
- Route mandantenfähig, Aktion per `denyInTenantMode` und `requireLegacy` gesperrt.
- Übernahme legt neue `freight_tariff_sets` und ggf. `freight_zone_models` an.
- ✔ **Befund:** Der einfache Excel-Import derselben Seite (`import_offer_excel_matrix`) ist im Mandantenmodus nicht gesperrt und legt Tarifsätze ohne Eintrag in `tenant_offer_resources` an (C5 schützt nur das Übernehmen in den allgemeinen Katalog und vorhandene Sätze). Produktiv ohne Wirkung, solange der Mandantenmodus aus ist.

### 4. Logistik aus anderem Angebot übernehmen
- Routen `reuse-logistics*` gesperrt (nur Routensperre). Bisheriger Weg liest Quellangebot und Zielliste global, kopiert Bausteine samt Bezügen (`tariff_set_id`, Disponent, Preisanfrage) und Frachttabellen.
- Wiederverwendbar: Mandantenaktion `logistics.reuse` (Rollenstandards vorhanden), `TenantOfferClone`/`TenantOfferCloneChildren` (gleicher Mandant, Tarif-Ressourcenprüfung, Kontaktprüfung, Audit).

### 5. Kontakt aus dem Angebot anlegen
- Routen `customer-contact/create` und `signature-extract` gesperrt (nur Routensperre).
- ✔ `OfferCustomerContactCreateService` prüft den Kunden nur global und schreibt in `customer_contacts` (gemeinsamer Kundenstamm); Audit stempelt bereits Mandant.
- Wiederverwendbar: mandantenfähige Kundenseite `/system/customer-contact/create` mit `CustomerTenantGuard` (`action.customers.contacts.edit`); Signatur-KI läuft dort bereits mit dem globalen KI-Schlüssel. Nutzerentscheidung 02.11.2026 Nr. 2: gemeinsamer Kundenstamm, Änderung mit Mandantenrecht, protokolliert.

## Ohne Rückfrage festgelegt (aus bestehenden Regeln abgeleitet)

- Versand von Preisanfragen und Folgebenachrichtigungen über `TenantMailDelivery`/`TenantSenderPreference` des Angebotsmandanten (globale Postfachregel 09.10.2026), kein Wenzel-Rückfall für weitere Mandanten. Wenzel unverändert.
- Preisanfragen erhalten einen Mandantenbezug; Liste, Formular und Zugriff nur im eigenen Mandanten (Mandantentrennung). Bestehende Wenzel-Anfragen bleiben unverändert und werden Wenzel zugeordnet.
- Logistik übernehmen nur zwischen Angeboten desselben Mandanten, mit Recht `logistics.reuse` und Bezugsprüfung wie beim Kopieren (`TenantOfferCloneChildren`).
- Doppelte Absicherung: Dienste der Funktionen 3a, 4 und 5 erhalten neben der Routensperre eine eigene Mandantenprüfung.

## Entscheidungen (Nutzer, 05.11.2026)

- **W1 – Disponenten:** Preisanfragen eines weiteren Mandanten gehen an Mitglieder dieses Mandanten mit der Mandantenrolle „Disponent“; nur diese sind auswählbar. Wenzel unverändert (globale Rolle).
- **W2 – KI-Zugang:** Zentraler KI-Schlüssel, zentrale Einstellungen und zentrales Budget für alle Mandanten; jeder Aufruf wird mit Mandant protokolliert (`ai_request_logs.tenant_id`). Gilt für Adresserkennung, Lademittelerkennung, Frachtmatrix-KI und Signaturerkennung.
- **W3 – Kontakt anlegen:** Mandantenrecht „Ansprechpartner bearbeiten“ (`action.customers.contacts.edit`, wie auf der Kundenseite) und der Kunde muss im Mandanten-Angebot auswählbar sein. Der Kontakt ist gemeinsamer Kundenstamm, Anlage mit Mandant protokolliert.
- **W4 – Frachtimport:** Zonenmodelle bleiben allgemein. Der beim Excel-/KI-Import im Angebot angelegte Tarifsatz (`offer_import_…`) eines weiteren Mandanten wird dessen Eigentum (`tenant_offer_resources`), nur dort sichtbar, nicht in Wenzels Auswahllisten. Wenzels bisheriger Import bleibt unverändert.

- **W5 – Rechte Preisanfragen (Nutzerentscheidung 05.11.2026):** Neue Angebotsaktionen im Mandanten-Rechtekatalog: „Preisanfragen ansehen“, „Preisanfrage stellen“, „Preisanfrage beantworten/ablehnen“. Rollenstandard: Administrator alles; Innendienst und Kundenbetreuer ansehen und stellen; Disponent ansehen und beantworten; Lesender Zugriff ansehen. Aktiver globaler Sysadmin immer. Wenzel unverändert (globale Rechte).

- **W6 – Rechtekatalog (Nutzerentscheidung 05.11.2026):** Eigener Katalog „Preisanfragen“ mit den drei Aktionen und eigener Vergabe je Rolle in der Rechteverwaltung, nach dem Muster der Kundendokumente. Der bestätigte Angebots-Rollenstandard (39 Aktionen) und gespeicherte Rollenentwürfe bleiben unverändert.
- **W7 – Bestandsrollen (Nutzerentscheidung 05.11.2026):** Eine additive Migration trägt die Rollenstandards aus W5 für bestehende Mandantenrollen mit den Rollencodes `admin`, `sales_internal`, `sales_external`, `disponent`, `viewer` ein; bestehende Rechte bleiben unverändert. Neue Mandanten erhalten die Standards über die Grundausstattung.

## Umsetzungsreihenfolge (Vorschlag)

1. **C-II-b1:** Kontakt anlegen (W3), Logistik übernehmen, KI-Adress- und Lademittelerkennung (W2), Frachtmatrix-Import mit Eigentum (W4), Signaturerkennung im Angebot; jeweils eigene Mandantenprüfung im Dienst.
2. **C-II-b2:** Preisanfragen (W1) mit Mandantenbezug der Anfragen (additive Migration, Bestand → Wenzel), Mandantenversand, Liste/Formular/Gespräch/Übernahme im Mandantenweg.

## Umsetzung C-II-b1 (05.11.2026, Arbeitskopie `wc-c2b`)

- **Ansprechpartner anlegen (W3):** `LegacyOfferTenantGate::customerContact()/requireCustomerContact()/customerContactAllowed()` prüfen im Mandantenweg das Kundenrecht `action.customers.contacts.edit` und `TenantOfferAccess::customer()` (Kunde für den Mandanten nicht gesperrt/archiviert). Controller (403), Dienst `OfferCustomerContactCreateService::save()` (eigene Prüfung) und Schaltfläche im Angebotsformular verwenden dieselbe Regel. Signaturerkennung im Angebot: dasselbe Kundenrecht, zentraler KI-Zugang (W2).
- **Logistik übernehmen:** neue Klasse `TenantOfferLogisticsReuse`: Quelle mit Angebotsaktion `logistics.reuse`, Ziel bearbeitbar (`TenantOfferAccess::editable`), Zielkunde für den Mandanten zulässig, Zielliste nur Angebote des Mandanten mit Bearbeitungsrecht, referenzierte Bausteine und Tarifsätze müssen dem Mandanten gehören oder freigegeben sein. Fremde Quelle/Ziel → 403. Schaltfläche „Logistik übernehmen“ in der Detailansicht zusätzlich an `logistics.reuse` gebunden (Wenzel-Weg unverändert).
- **KI-Adress- und Lademittelerkennung (W2):** `LegacyOfferTenantGate::requireBlock()` (Angebot und Baustein des Mandanten, Aktion `edit`) in `OfferAddressAiContext` (ersetzt `requireLegacy`) und neu in `OfferLoadingImportContextService`; 403 an den JSON-Endpunkten.
- **Frachtmatrix-KI und Import (W2/W4):** KI-Übernahme im Mandantenweg geöffnet (Baustein-Prüfung). Ein beim Excel-/KI-Import angelegter Tarifsatz wird im Mandantenweg als Eigentum des Mandanten registriert (`LegacyOfferResourceFilter::ownImported`). Auswahllisten der Frachtseite, des Baustein-Editors und die automatische Satzwahl beim Import verwenden `LegacyOfferResourceFilter::scope()`: im Mandantenweg nur eigene/freigegebene Sätze, auf Wenzels Weg ohne Sätze anderer Mandanten (nicht registrierte Sätze bleiben sichtbar – für Wenzel heute keine Änderung). Zonenmodelle bleiben allgemein.
- Routen `reuse-logistics*`, `customer-contact/create`, `customer-contact/signature-extract`, `address-ai/extract`, `loading-import/extract` jetzt `tenantReady`; Preisanfragen bleiben bis C-II-b2 geschlossen.

## Produktivstand C-II-b1

05.11.2026 hochgeladen; lesend nachgeprüft (prod-probe33: 17/17 Hashes, PHP-Syntax, Schalter nicht gesetzt, Fehlerlog ohne Befund); vom Nutzer an einem Wenzel-Angebot abgenommen (Logistik übernehmen, Neuen Ansprechpartner anlegen, Mit KI erkennen, Matrixauswahl unverändert).

## Befunde außerhalb des Umfangs (offen, nicht geändert)

- **Importsatz `tariff_basis`:** Der Import schreibt den Lademittelcode in die Enum-Spalte `tariff_basis` (`PAL`/`LDM`/`KG`/`custom`). Bei anderen Codes lehnt eine Datenbank im Strict-Modus den Import ab; ohne Strict-Modus wird ein leerer Wert gespeichert. Lokal stehen 152 Sätze mit leerem Wert. Ob produktiv Strict-Modus aktiv ist und wie viele Sätze betroffen sind, ist nicht geprüft. Bestandsverhalten, unabhängig von C-II-b.
- **Preisanpassung (`/system/offers/price-adjustments`):** Die Massen-Preisanpassung ändert alle Tarifpreise, alle Angebotsbausteine und alle Frachtzeilen ohne Mandantenbezug. Sobald weitere Mandanten Angebote führen, würde ein Lauf auf Wenzels Weg auch deren Daten ändern. Vor der Freischaltung von Global Mind zu entscheiden.
- **Seite „Gesendetes Angebot bearbeiten?“ (`edit-locked.php`):** „Logistik für anderen Kunden“ prüft dort nur die Routenfreigabe, nicht das Recht `logistics.reuse`; ohne Recht antwortet der Aufruf mit 403 (Darstellung nicht an das Recht gebunden).

## Prüfstand C-II-b1

- `tests/tenant_offer_special_functions_browser_test.js` (synthetische Webinstanz, Global Mind, neu): vorher rot, nachher grün – Kontakt anlegen mit Mandant im Audit, gesperrter/unbekannter Kunde 403, Logistik nur zwischen eigenen Angeboten (fremdes Ziel nicht gelistet und unverändert, fremde Quelle 403), KI-Endpunkte fremd 403/eigen zugelassen, Frachtimport legt Satz im Eigentum des Mandanten an. Testgrenze: angemeldet als globaler Sysadmin, Rechteverweigerung für normale Benutzer nicht im Browser geprüft (Regel über die bestehenden Resolver).
- `tests/legacy_offer_resource_filter_web_test.php` erweitert (vorher rot, nachher grün): Tarifsatz eines anderen Mandanten fehlt in Wenzels Auswahl, nicht registrierte Sätze bleiben.
- Bestehende Browsertests mit neuem Stand grün: `tenant_offer_paket_c_browser_test.js` (KI-Erkennung jetzt offen erwartet), `offer_customer_contact_browser_test.js`, `offer_address_ai_browser_test.cjs`, `offer_loading_ai_browser_test.js`.
- PHP-Regressionsvergleich 333 betroffene Tests vorher/nachher: 328 gleich; die übrigen 5 wichen nur vor ihrer Anpassung ab und sind danach in beiden Ständen grün.
- Angepasste Bestandstests (erwarteten den gesperrten Stand bzw. laden Klassen von Hand): `tenant_route_policy_test.php`, `offer_address_ai_routes_test.php`, `offer_loading_ai_routes_test.php`, `offer_remaining_direct_routes_test.php`, `contact_signature_controller_test.php`, `offer_loading_ai_context_test.php`.

## Umsetzung C-II-b2 – Preisanfragen (05.11.2026, Arbeitskopie `wc-c2b2`)

- **Migration 487** (additiv): Spalte `spot_price_requests.tenant_id` (NULL = Anfrage des bisherigen Wegs/Bestandsmandant, keine Rückfüllung) mit Index; Audittabelle `tenant_price_request_action_permission_audit`; Rollenstandards W5 für bestehende Mandantenrollen (`INSERT IGNORE`, nur Rollen mit aktiver Angebots-Aktionsrichtlinie).
- **Rechte (W5/W6):** `TenantOfferPriceRequestActionCatalog` (`price_requests.view/create/respond`), Auflösung über den bestehenden `OfferActionPermissionResolver`; eigener Abschnitt „Preisanfragefunktionen“ in der Rechteverwaltung (`TenantOfferPriceRequestAdministration`, signiertes Formular, Audit). Grundausstattung neuer Mandanten trägt die Standards ein. Der 39er-Angebotsstandard bleibt unverändert.
- **Zugriff:** `TenantPriceRequestAccess` – im Mandantenweg Anfrage des Arbeitsmandanten plus Recht, live geprüft; auf Wenzels Weg sind Anfragen anderer Mandanten unsichtbar (zentral im Lader `SpotPriceRequestService::full()`, Liste, Suche, Übernahmeoptionen). Zuordnung der Einstiege: Liste/Detail/Entsperren `view`; Anlegen, Bearbeiten, Löschen (zusätzlich wie bisher nur Superadmin), Übernahme in den SPOT-Baustein `create`; Antworten/Ablehnen `respond`; Rückfragen `view` und (`create` oder `respond`). Kunden-/Kontaktauswahl ohne für den Mandanten gesperrte oder archivierte Kunden.
- **Disponenten (W1):** im Mandantenweg aktive Mitglieder mit Mandantenrolle `disponent` (`SpotPriceRequestService::dispatcherUsers()`), auch im SPOT-Baustein und bei `offers.spot_dispatcher_user_id`.
- **Versand:** Anfrage-, Status- und Rückfragemails zu Anfragen weiterer Mandanten über `TenantMailDelivery` des Anfragemandanten (`TenantPriceRequestMail`, Archivkopie des Mandanten, kein globaler Rückfall); Anfragen des bisherigen Wegs unverändert. Mailtexte weiter über die Mandantenvorlagen (`TenantMailTemplateStore`, nutzt jetzt die Anfrage-Zuordnung).
- **Oberfläche:** Schaltflächen „Neue Preisanfrage“, „Bearbeiten“, „Ablehnen“, Antwortbereich, „Preisanfrage anfragen/laden“, Kundenadresse laden und Disponentenauswahl richten sich im Mandantenweg nach den Rechten; Wenzels Weg unverändert. Alle Preisanfrage-Routen `tenantReady`.
- **Nicht geändert (offen):** „Angebot aus Mail“ mit Preisanfrage-Vorbelegung bleibt im Mandantenweg gesperrt (C-II-d). Arbeitsbereich-Verknüpfungen (`WorkspaceEntityService`) zeigen Preisanfragen im Mandantenweg weiterhin nicht. Navigation ohne Rechtebindung (Aufruf ohne Recht → 403).

### Prüfstand C-II-b2

- `tests/tenant_price_request_access_web_test.php` (neu, synthetische Instanz, Testdaten werden entfernt): Rollenstandards Disponent/Lesend/Innendienst, 39er-Standard unverändert, Mandantenkontext, Disponentenliste nur Mandanten-Disponenten, eigene Anfrage sichtbar, Bestandsanfrage im Mandantenweg und Mandantenanfrage auf Wenzels Weg unsichtbar, Mailweg je Anfrage.
- `tests/tenant_price_request_browser_test.js` (neu): Global Mind legt eine Schnellanfrage an (nur eigener Disponent auswählbar), Zuordnung zum Mandanten, Liste/Detail Desktop und Mobil, in Wenzels Arbeitsbereich nicht gelistet und 403; Rechteverwaltung zeigt Migrationsstandard, Speichern mit Audit.
- Migration 487 lokal zweimal eingespielt (wiederholbar).
- PHP-Regressionsvergleich 306 Tests vorher/nachher: gleich bis auf 5 an die geöffneten Routen angepasste Tests (danach grün) und den neuen Zugriffstest (vorher rot, nachher grün). Bestehende Preisanfrage-Browsertests: 9 grün im Mandantenmodus, 6 zusätzlich grün auf Wenzels bisherigem Weg; `price_request_conversation_list_browser_test.js` und `price_request_mail_format_browser_test.js` bereits im Ausgangsstand rot.
- Produktiv lesend (prod-probe34, 05.11.2026): 18 zu ersetzende Dateien hashgleich, `schema_migrations` nur bis 180 → Migration 487 einzeln einspielen; 8 Preisanfragen, je 5 Standardrollen bei Global Mind und Wenzel.
- Befund im Test: Die Preisanfrage-Schemahilfe führt DDL aus (implizites Commit); Tests räumen deshalb ausdrücklich auf.
