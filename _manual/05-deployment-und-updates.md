# Deployment, Migrationen und Tests

## 28.09.2026 – Altpositionen und Standorte im Mandanten-PDF

`TenantOfferPdfLegacyContent`, die View `app/Views/offers/pdf/legacy-content.php` sowie die angepassten `TenantOfferPdfCountries`, `TenantOfferPdfPreparation` und `TenantOfferPdfDocument` gemeinsam bereitstellen. Keine Migration, neue Runtime-URL oder zusätzlichen Dateirechte. Angebotsabschnitte, Positionen und Standorte werden aus dem erfassten Stand ausgegeben. Tarifzeilen und Preisänderungen dienen nur als geprüfter Matrixnachweis und werden nicht zusätzlich gedruckt.

Vor Freigabe historischer Angebote prüfen, dass jede gespeicherte `offer_freight_tariff_lines`-Zeile über `offer_freight_matrix_cells.source_offer_line_id` in der für ihren Baustein ausgewählten Angebotsmatrix vertreten ist. Ein unvollständiger Altstand bricht die PDF-Erzeugung bewusst ab und benötigt eine fachlich geprüfte Übernahme; es gibt keinen Rückfall auf aktuelle Tarife oder lose Altpreise. Regression: `php tests/tenant_offer_pdf_legacy_content_test.php` und sämtliche `tests/tenant_offer_pdf_*_test.php`. Lokal geprüft; Produktivbereitstellung und historische Datenabnahme stehen aus.

## 28.09.2026 – Intermodal im Mandanten-PDF

`TenantOfferPdfIntermodal`, `TenantOfferPdfIntermodalPresentation`, die angepasste PDF-Vorbereitung/-Komposition sowie `IntermodalRenderer`, `IntermodalMapService` und `IntermodalTransportDiagramRenderer` gemeinsam bereitstellen. Die gebündelten Dateien `public/assets/pdf/intermodal/truck.svg` und `train.svg` sind verpflichtend; sie werden als bereinigte Bytes in den unveränderlichen PDF-Stand aufgenommen. Keine Migration, keine neue externe Runtime-URL und keine zusätzlichen Schreibrechte. Die Mandanten-PDF ruft für Intermodal weder OSRM, OSM-Kacheln noch Overpass auf und schreibt keinen Karten-Cache. Die operative Streckenverwaltung und Bildschirmvorschau verwenden ihre bisherigen Dienste unverändert.

Regression: `php tests/tenant_offer_pdf_intermodal_test.php` sowie sämtliche `tests/intermodal_*_test.php`. Das synthetische zweiseitige A4-Dokument wurde mit Poppler gerendert und visuell geprüft. Lokal umgesetzt; Produktivbereitstellung steht aus.

## 28.09.2026 – Lagerlogistik-Katalog und PDF je Mandant

Vor Auslieferung des neuen Lagerlogistik-PDF-Adapters Migration `354_tenant_warehouse_catalogs.sql` ausführen. Sie legt `tenant_warehouse_catalogs` und `tenant_warehouse_catalog_audit` an und kopiert die bisherigen `warehouse_logistics_*`-Einstellungen einmalig ausschließlich zu Wenzel. Wiederholte Ausführung überschreibt keinen bestehenden Mandantenstand. Anschließend unter **Einstellungen → Lagerlogistik** den angezeigten Arbeitsmandanten und bei Wenzel Standorte, Auftragsmail, Leistungen, Modularten, Einheiten und Lagerarten prüfen. Jeden weiteren Mandanten ausdrücklich einrichten; es gibt keinen Rückfall auf Wenzel-Werte.

Migration, `TenantWarehouseCatalogSettings`, beide `TenantOfferPdfWarehouse*`-Klassen, Vorbereitung/Komposition, Lagerlogistikservices/-renderer, Controller und Views gemeinsam bereitstellen. Datenbank einschließlich Katalog und Audit konsistent sichern. Bei Code-Rollback die neuen Tabellen und zwischenzeitliche Mandantenwerte erhalten. Regression: `php tests/tenant_warehouse_catalog_mariadb_test.php`, `php tests/tenant_offer_pdf_warehouse_test.php`, `php tests/offer_warehouse_service_test.php`, `php tests/offer_warehouse_renderer_test.php`, `php tests/tenant_offer_pdf_document_test.php` und der Angebotsworkflow. Lokal geprüft; Produktivmigration und Produktivbereitstellung stehen aus.

## 28.09.2026 – Lead-Ereignis und Außendienstinformation nach Angebotsversand

Nach Migration 057 zusätzlich `tools/local-test/tenant-offer-sent-followups.sql` als Migration 058 ausführen. Sie ergänzt die eindeutige Mandant-/ID-Bindung von `tenant_offer_deliveries` und legt `tenant_offer_sent_notifications` an. `TenantOfferSentLead`, `TenantOfferSentNotification`, den angepassten `TenantOfferDelivery`, Controller und View sowie `tools/process-tenant-offer-sent-notifications.php` gemeinsam bereitstellen. Anschließend den Worker minütlich als PHP-CLI-Aufgabe einrichten.

Vor Aktivierung Einstiegsdomain, Mandantenabsender/-transport, aktive Außendienstzuordnungen und den persönlichen Schalter „Außendienstinformation nach Kundenversand“ prüfen. Lead-Ereignis und Benachrichtigungsaufträge entstehen atomar mit bestätigtem Versand, Versandarchiv und Audit. Der externe Folgetransport erfolgt nach dem Commit. `sending`/`uncertain` nie automatisch wiederholen. Nach Code-Rollback die Nachweistabelle und Lead-Ereignisse erhalten und den Worker deaktivieren.

Regression: `php tests/tenant_offer_workflow_mariadb_test.php`, `php tests/tenant_route_policy_test.php`, `php tests/router_declarative_permissions_test.php` und der lokale Angebots-Browserlauf. Die lokale Migration ist installiert; Produktivmigration, reale Mailabnahme und Produktivbereitstellung stehen aus.

## 28.09.2026 – Angebotsfreigabebenachrichtigungen je Mandant

Nach Migration 056 zusätzlich `tools/local-test/tenant-offer-approval-notifications.sql` als Migration 057 ausführen. Sie legt `tenant_offer_approval_notifications` an. `TenantOfferApprovalNotification`, den angepassten Freigabeworkflow, Controller und View sowie den CLI-Worker `tools/process-tenant-offer-approval-notifications.php` gemeinsam bereitstellen. Anschließend den Worker minütlich als PHP-CLI-Aufgabe einrichten; er benötigt keinen HTTP- oder Cron-Schlüssel.

Vor Aktivierung Einstiegsdomain, Absender und Mailtransport jedes Mandanten sowie die persönlichen Schalter „Freigabe angefordert“ und „Freigabe erteilt“ prüfen. Anforderungen gehen an die ausdrücklich gewählten Prüfer; nach vollständiger Freigabe werden Anforderer und aktuelle Angebots-Außendienstzuordnungen benachrichtigt. Aktive Mitgliedschaft und wirksame Objekt-/Aktionsrechte werden unmittelbar vor dem Versand erneut geprüft. Der Ablauf verwendet keine globalen Mail-/Microsoft-Fallbacks und derzeit bewusst keine globalen HTML-Vorlagen.

`tenant_offer_approval_notifications`, Freigaben, unveränderliche Freigabe-PDFs und Workflow-Audit konsistent sichern. `pending` mit hohem Alter sowie `failed`, `sending` und `uncertain` überwachen; `sending`/`uncertain` niemals automatisch wiederholen. Nach Code-Rollback die Nachweistabelle erhalten und den neuen Worker deaktivieren. Regression: `php tests/tenant_offer_workflow_mariadb_test.php`, `php tests/offer_approval_controller_test.php`, `php tests/tenant_route_policy_test.php`, `php tests/router_declarative_permissions_test.php` und der lokale Angebots-Browserlauf. Keine echte Nachricht im lokalen Testbetrieb.

## 28.09.2026 – Interner Angebotsversand je Mandant

Nach Migration 055 zusätzlich `tools/local-test/tenant-offer-internal-deliveries.sql` als Migration 056 ausführen. Sie legt `tenant_offer_internal_deliveries` an. `TenantOfferInternalDelivery`, `TenantOfferInternalDeliveryController`, View, deklarative GET-/POST-/Klärungsroute und die aktualisierten Frontend-/Betriebsunterlagen gemeinsam bereitstellen. Neue Rollenrechte entstehen nicht: Versand benötigt `offers.mail` und `action.offers.internal.send`; Klärung zusätzlich den vorhandenen Scope `offers.delivery.reconcile` auf Stufe 3. Der ausgewählte Empfänger benötigt aktive Mitgliedschaft im selben Mandanten und `action.offers.pdf.open` am konkreten Angebot.

Vor Aktivierung Mailtransport und Absender jedes Mandanten prüfen. Der neue Mandantenweg verwendet weder globale Mail-/Microsoft-Einstellungen noch die globale Benutzerkopie. `tenant_offer_internal_deliveries`, Angebote und Workflow-Audit konsistent sichern. `sending` ab 15 Minuten und `uncertain` überwachen, niemals automatisch wiederholen. Nach Code-Rollback die Nachweistabelle erhalten. Regression: `php tests/tenant_offer_workflow_mariadb_test.php`, `php tests/tenant_route_policy_test.php`, `php tests/router_declarative_permissions_test.php` und der lokale Angebots-Browserlauf. Keine echte Nachricht im lokalen Testbetrieb.

## 28.09.2026 – Angebots-Kundenlinks per Mandantenmail

Nach Migration 054 zusätzlich `tools/local-test/tenant-offer-customer-link-deliveries.sql` als Migration 055 ausführen. Sie legt `tenant_offer_customer_link_deliveries` an; die Anwendung speichert darin den Versuch vor dem Transport, aber weder Token noch Nachrichtentext. `TenantOfferPublicLinkDelivery`, `TenantOfferPublicLinkController`, die View, beide neuen POST-Routen und die aktualisierten Betriebsunterlagen gemeinsam bereitstellen. Keine neuen Rollenrechte: Versand benötigt `offers.mail` und `action.offers.link.send`, die Klärung zusätzlich den vorhandenen Scope `offers.delivery.reconcile` auf Stufe 3.

Vor Aktivierung Mandantenabsender, Transport, Einstiegsdomain, Migrationen 054/055 und die gemeinsame Sicherung von Datenbank, `storage/offer_public_documents` und `storage/offer_pdf_archive` prüfen. `sending` ab 15 Minuten und `uncertain` überwachen, nie automatisch wiederholen. Nach Code-Rollback die Nachweistabelle erhalten. Ein bestätigt fehlgeschlagener Versuch kann wegen des absichtlich nicht gespeicherten Tokens nur über einen neu angelegten Link wiederholt werden. Regression: `php tests/tenant_offer_workflow_mariadb_test.php`, `php tests/tenant_route_policy_test.php`, `php tests/router_declarative_permissions_test.php` und der lokale Angebots-Browserlauf. Keine echte Nachricht im Testbetrieb.

## Mandantenverwaltung produktiv (23.09.2026)

Die Verwaltungsoberfläche unterstützt jetzt auch den Produktionsbetrieb mit `TENANT_PERMISSION_UI=1`. Vor der Aktivierung Migration 340 ausführen und einen ausdrücklichen Mandantenadministrator einrichten. Anwendungscode, Navigation und Views gemeinsam ausliefern. Einrichtung, Grenzen und Rückfall: [Mandantenverwaltung im Produktivbetrieb](35-mandantenverwaltung-produktiv.md). Migration 340 laut Nutzer produktiv eingespielt; Codebereitstellung, Konfigurationsschalter und Administratorzuordnung noch zu bestätigen.

> Adressumstellung vom 22.09.2026: Anwendungslinks verwenden jetzt `/system`; alte `/admin`-Links bleiben kompatibel. Microsoft-Redirect-URIs bleiben registriert wie bisher. Siehe [Kapitel 34 – Systemadressen](34-system-adressen.md).

## LTL: Preis bis x Lademittel (28.09.2026)

**Layoutkorrektur ohne Scrollbalken:** Zusätzlich `public/assets/admin/offer-ltl-positions.css` zusammen mit der aktuellen Bausteinview und `offers/spot/ltl-position.php` bereitstellen. Die Darstellung richtet sich über Container Queries nach der verfügbaren Breite; keine festen Mindestbreiten und kein horizontales Verschieben der Positionsfelder. Browserregression deckt 320 bis 1920 Pixel ab.

Gemeinsam bereitstellen: `app/Services/OfferFreightSpotService.php`, `app/Views/OfferFreightSpotRenderer.php`, `app/Views/offers/block-edit.php`, die neuen Views `app/Views/offers/spot/ltl-position.php` und `app/Views/offers/spot/ltl-total.php`, das neue Asset `public/assets/admin/offer-ltl-pricing.js` und `public/assets/admin/offer-loading-import.js` (Cacheversion 2). Die Checkbox wird je Position als `price_up_to_quantity` in den vorhandenen JSON-Daten gespeichert; keine Migration oder neue Konfiguration. Bestandspositionen bleiben ohne Pauschaloption.

Prüfung: `php tests/offer_ltl_price_up_to_test.php` sowie Browserregression `tests/offer_ltl_price_up_to_browser_test.js` für Speichern/Öffnen, neue Positionen, Kopieren, Zurücksetzen, Gesamtpreisverteilung und Import. Die vorhandenen SPOT-/FTL-/Mandanten-PDF- und Importregressionen ergänzen die Abnahme. Synthetische PDF visuell prüfen: „Bis 7 Lademeter“ und ein einmaliger Pauschalpreis. Lokal umgesetzt; Produktivbereitstellung und Aktivierung in bestehenden Angeboten erfolgen gesondert.

## Standard-Trailer für FTL (18.09.2026)

Gemeinsam bereitstellen: TransportVehicleService, TransportVehicleController, OfferController, die Transportfahrzeug-View sowie block-edit und die FTL-Teilviews unter offers/spot. Unter `/admin/tools/transport-vehicles` im Bereich „Standard-Trailer für FTL“ einen aktiven Trailer wählen und mit „Standard-Trailer speichern“ bestätigen. Erforderlich ist transport.manage. Die bestehende POST-Route und CSRF-Prüfung gelten auch für diese Einstellung.

Die Fahrzeug-ID wird als `transport_default_ftl_vehicle_id` in `offer_settings` gespeichert; keine Migration notwendig. Die Transportverwaltung benötigt weiterhin Migrationen 308/309. Änderungen an der Fahrzeugbezeichnung wirken auf künftig geöffnete Formulare. Bereits gespeicherte Trailertexte werden nicht ersetzt. Bei keiner Auswahl, deaktiviertem oder entferntem Fahrzeug beziehungsweise Wechsel zu Anhänger gilt wieder „Standard-Planentrailer“. Das Löschen der Auswahl erfolgt über „Keine Auswahl“.

Abnahme: Standard wählen, neuen LTL/FTL-Baustein öffnen, eine FTL-Relation und eine weitere Frachtposition hinzufügen; beide müssen die gewählte Bezeichnung zeigen. Abweichenden Trailer speichern und erneut öffnen: der gespeicherte Text muss erhalten bleiben. Regressionen: `php tests/transport_default_trailer_test.php`, `php tests/transport_vehicle_service_test.php`, `node tests/offer_ftl_add_position_browser_test.js`. Lokal geprüft; produktiv noch nicht bereitgestellt.

## LTL/FTL: weitere Frachtpositionen und gemeinsame Relationsköpfe (18.09.2026)

`app/Services/OfferFreightSpotService.php`, `app/Views/OfferFreightSpotRenderer.php`, `app/Views/offers/block-edit.php`, die Teilviews `app/Views/offers/spot/ftl-relation.php` / `ftl-position.php` sowie `public/assets/admin/offer-ftl-positions.js` gemeinsam bereitstellen. Keine Migration. Der FTL-Button „Weitere Frachtposition hinzufügen“ ergänzt Anzahl, Trailer, Beladung und Positionspreis innerhalb der aktuellen Relation. Absender/Empfänger, Beschreibung und Merkmale werden einmal pro Relation gepflegt; Änderungen gelten für alle ihre Positionen. Die Option „Sonstiges“ erlaubt eine eigene Beladungsbeschreibung je Position. Beim Wiederöffnen werden Positionen über den gespeicherten Relationsschlüssel zugeordnet; alte flache Formulare bleiben unterstützt. Neue leere Relationen weiterhin über „Relation hinzufügen“ anlegen. Bei unmittelbar aufeinanderfolgenden gleichen Relationen unterdrückt die PDF-Ausgabe den wiederholten Kopf. Sobald Transportart, eine Adresse oder die Stoppreihenfolge wechseln, erscheint wieder ein vollständiger Kopf. Auch die Rückkehr zu einer früheren Relation nach einer anderen Relation bekommt einen Kopf, damit die Zuordnung eindeutig bleibt.

Die gespeicherten Relationen werden nicht zusammengeführt; Positionen, Preis- und Gewichtsberechnung bleiben bestehen. Prüfung nach Auslieferung: FTL-Position ergänzen, Trailer/Preis ändern, speichern, erneut öffnen und gemeinsame Adressen sowie beide Positionen im PDF prüfen; zusätzlich LTL-Duplikate mit Gesamtgewicht sowie geänderte Zieladresse prüfen. Regressionen: `php tests/offer_freight_spot_pdf_relation_header_test.php`, `php tests/offer_freight_spot_service_test.php`, `php tests/offer_freight_spot_pdf_dimensions_position_test.php`, `php tests/offer_ftl_positions_test.php`, `node tests/offer_ftl_add_position_browser_test.js`. Lokal umgesetzt, produktive Bereitstellung steht aus.

## Zusatzleistungen: Übernahme-Aktion im Texteditor (18.09.2026)

Gemeinsam bereitstellen: `public/assets/admin/editorjs-init.js`, `app/Admin/Layout.php` (Editor-Asset-Version `1460`) und `app/Views/offers/service-options/central-additional-form.php`. Keine Datenbankmigration oder Änderung zentraler Leistungen erforderlich. Die gemeinsame Editor-Speicherung erhält die gedrückte Formularaktion und ihre Zieladresse. Der Übernahme-Button sendet unmittelbar an `/admin/offers/block-edit/`, ohne vorgeschaltete Verzeichnisweiterleitung.

Nach Auslieferung in einem Testangebot „Leistungen übernehmen und bearbeiten“ aufrufen: Die Angebotskopie muss als editierbare Liste erscheinen. Preis ändern, Baustein speichern, neu öffnen und anschließend „Speichern und weiter“ prüfen. Normales Speichern vor einer Übernahme darf keine Angebotskopie erzeugen. Automatische Regression: `node tests/offer_additional_services_browser_test.js` mit Playwright sowie `php tests/offer_service_options_service_test.php`, `php tests/offer_service_options_renderer_test.php` und `php tests/lead_history_editor_test.php`. Browseranfragen werden vollständig abgefangen; der Browsertest simuliert die Serverantworten und prüft die übertragenen Formularwerte, nicht die produktive Datenbank. Lokal geprüft; produktive Bereitstellung steht aus.

## UID-Prüfung: nur aktive Unternehmen (16.09.2026)

`MonthlyVatCustomerPolicyService`, die angepassten `MonthlyVatCheckService`, `MonthlyVatCountryPolicyService`, `MonthlyVatSettingsPageService`, `SystemAdministrationController` und die betroffenen Views unter `system/monthly-vat-*` gemeinsam bereitstellen. Keine neue Route oder Datenbankmigration. `monthly_vat_check_active_only` wird beim Speichern als boolesche Einstellung in `offer_settings` angelegt; ohne Einstellung bleibt die bisherige Auswahl erhalten. Bestehende Superadmin-/Sysadmin-Zugriffsregel und CSRF-Prüfung gelten unverändert.

Nach Bereitstellung unter UID-Prüfberichte → Prüfeinstellungen den Schalter „Nur aktive Unternehmen prüfen“ aktivieren und speichern. Er betrifft weitere Prüfungen in laufenden und neuen Sammelprüfläufen einschließlich technischer Wiederholungen. Historische Ergebnisse bleiben erhalten. Bei einem Code-Rollback berücksichtigt die Vorversion den Schalter nicht; für einen erforderlichen Rückfall daher die Prüfverarbeitung vorher kontrolliert anhalten. Regressionen prüfen Statusfilter, Länderpläne/Blacklist, Cron, Wiederholungen, dynamische Fortschrittszahlen, unveränderte Altberichte, ältere Formulare und fehlerhafte Einstellungen mit isolierter Datenbank und kontrolliertem Registeradapter.


## Monolith-Abschluss 22b–25: zusammengehörige Auslieferung (16.09.2026)

Dieser lokale Refactor ist noch nicht deployt. Gemeinsam ausliefern: `public/index.php`, `app/Helpers/admin.php`, `app/Http/routes.php`, alle umgestellten Controller/Services/Views sowie die neuen Hilfe-, Umsatz-, Infrastruktur- und Darstellungsdienste. Ein isolierter Austausch des Frontcontrollers führt zu fehlenden Klassen beziehungsweise alten globalen Aufrufen. Die entfernten Dateien unter `app/Services/RouteHandlers/`, `app/Services/RouteHandlerService.php` und `app/Admin/RevenueModule.php` gehören nicht mehr zum Laufzeitstand.

Für diese Zerlegung ist keine Datenmigration, kein neuer Schlüssel und kein neuer externer Dienst erforderlich. Gleichzeitig im Arbeitsverzeichnis vorhandene fachliche Migrationen (Leadbericht, Kundenbereinigung, Lead-Queue und UID-Prüfpläne) haben ihre eigenen Auslieferungsbedingungen und sind durch diese Aussage nicht freigegeben.

Vor Auslieferung zusammengehörige Anwendungsversion sichern; neue Version vollständig bereitstellen und PHP-FPM/OPcache gemäß bisherigem Ablauf aktualisieren. `/admin/system/build-check` zeigt jetzt Modulprüfsummen statt veralteter Zeilenmarker. Sein Invalidierungsbutton betrifft nur die angezeigten Dateien und ersetzt keinen vollständigen OPcache-/FPM-Neustart bei einem Gesamtrelease.

Nach Auslieferung prüfen: Anmeldung/2FA, Hilfesuche und Hilfeassets, Angebotsanlage/-bearbeitung/PDF, Kontakt- und Ländertexte, öffentliche Angebotsdownloads, Ausschreibungsantworten, Umsatzfilter/Zuordnungen, Maileinstellungen, UID-/MSSQL-Seiten und authentifizierte Cronaufrufe. Bestehende URLs und Zugriffsregeln bleiben bestehen. Der bestehende technische Aufruf `Audit::request()` steht nun vor dem Controllerdispatch. Diese Kompatibilitätsmethode ist derzeit bewusst ohne Wirkung; Änderungen werden weiterhin ausschließlich durch den DB-Mutationslayer protokolliert.

Rückfall: die vorherige vollständige Anwendungsversion einschließlich ihrer Helfer und Handler wiederherstellen, OPcache/FPM aktualisieren. Keine Datenrückmigration für diese Extraktion notwendig. Lokale Regressionen verwenden isolierte Datenbanken und kontrollierte Adapter; produktive MySQL-/Microsoft-/Cron-Integration ist separat abzunehmen.

## Kundenanlage: UID-Ausnahmen und Adressdubletten (15.09.2026)

Vor Freigabe Migration `326_customer_uid_absence_reason.sql` ausführen. Sie ergänzt die nullable Spalte `customers.uid_absence_reason`; vorhandene Kunden erhalten keine automatische Einstufung. Gemeinsam bereitstellen: `CustomerVatRequirementService`, `CustomerAddressDuplicateService`, `CustomerFormService`, `CustomerController`, deklarative Route in `app/Http/routes.php`, Kundenformular und Kundendetail, Teilviews `customers/uid-absence.php` und `customers/address-duplicates.php` sowie `public/assets/admin/customer-creation-validation.js?v=1`. Keine neuen Cronjobs oder externen Dienste.

Nach Bereitstellung Kundenanlage mit UID sowie mit jedem der drei Ausnahmegründe prüfen; bei einer eindeutigen vorhandenen Adresse muss die Anlage auch ohne JavaScript scheitern. Beim Bearbeiten einen Grund pflegen und später wieder eine UID ergänzen. Die Einzelheiten zur Definition einer Dublette stehen im [Adresshandbuch](24-unternehmensadressen.md). Falls die Datenmigration fehlt, werden gewählte Ausnahmegründe mit einer verständlichen Fehlermeldung abgelehnt.

Tests: `php tests/customer_creation_identity_test.php`, `node tests/customer_creation_identity_browser_test.js`, bestehende Kundenformular-/Außendienst-/Adresszusatztests sowie Architekturprüfung. Geprüft sind echte PDO-Abfragen auf isolierter SQLite-Datenbank, serverseitige Formularablehnung und Wiederherstellung, Speicherung/Löschen des Ausnahmegrunds im Bearbeitungsablauf, Live-Abgleich, Länder/Umlaute/Hausnummern und Browserpflichtfelder. MySQL-DDL und produktive Daten wurden nicht verändert. Rollback des Codes kann die nullable Spalte samt Daten erhalten; alte Versionen erzwingen die neuen Regeln nicht. Lokal geprüft, noch nicht deployt.

## Länder-Blacklist der UID-Monatsprüfung (15.09.2026)

`MonthlyVatCountryPolicyService`, `MonthlyVatCheckService`, `SystemAdministrationController`, View `system/monthly-vat-check.php`, neue Teilview `system/monthly-vat-country-blacklist.php` und `public/assets/admin/monthly-vat-country-blacklist.js?v=1` gemeinsam bereitstellen. Bestehende Zugriffsregeln und CSRF-Prüfung bleiben unverändert; keine neue Route oder DDL-Migration. Die Einstellung `monthly_vat_check_excluded_countries` wird beim ersten Speichern als JSON in `offer_settings` angelegt. Ohne Einstellung werden keine Länder ausgeschlossen. Beschädigte Konfiguration/Lesefehler werden nicht als leere Blacklist behandelt.

Nach Bereitstellung unter Einstellungen → Monatliche UID-/VAT-Prüfung die Länder auswählen und speichern. „Nicht-EU-Länder auswählen“ markiert die angebotenen Nicht-EU-Länder zusätzlich zu vorhandenen Ausschlüssen; einzelne Länder lassen sich wieder freigeben. „Auswahl aufheben“ und Speichern stellt das bisherige Prüfverhalten wieder her. Cron und manuelle Monatsläufe berücksichtigen die gespeicherte Auswahl auch beim Fortsetzen und Wiederholen. Bereits abgeschlossene Ergebnisse bleiben erhalten; eine gerade laufende Registeranfrage wird nicht rückwirkend abgebrochen. Bei Rücknahme dieser Anwendungsversion wird die Einstellung vom alten Code nicht berücksichtigt; erforderliche Ausschlüsse daher vor einem Rollback organisatorisch absichern.

Prüfung: `php tests/monthly_vat_country_blacklist_test.php`, `php tests/monthly_vat_check_actions_new_structure_test.php`, `php tests/monthly_vat_progress_permission_test.php`, `php tests/vat_services_test.php`, `node tests/monthly_vat_country_browser_test.js`. Registerzugriffe im Funktionstest sind ersetzt, Testdatenbank und Browserantworten isoliert; kein produktiver Lauf oder Mailversand. Produktiv noch nicht bereitgestellt.

## Sicherheitsupdate: Authentifizierung, Uploads und Schlüssel (15.09.2026)

Lokal umgesetzt, noch nicht produktiv bereitgestellt. Gemeinsam ausliefern: `PublicErrorReference`, `Csrf`, `CustomerAccessKeyService`, `CustomerAccessCipher`, `CustomerContactImageService`, `SecurityHeaders`, gemeinsame Helpers, direkter Admin-Bootstrap und Login-/2FA-/Geräteprüfseiten, Kontakt-/Angebotscontroller, `CustomerFormService`, `CustomerLogoService`, bereinigter Frontcontroller und `tools/protect-customer-access-key.php`. Die beiden `.htaccess` im Projektroot und unter `public/` sind jetzt explizit versioniert, damit die Header für statische Dateien Teil des Deployments sind. Serverindividuelle Regeln vor dem Zusammenführen vergleichen; keine Secrets in diese Dateien schreiben.

Bereitstellungsablauf:

1. Vorhandenen `APP_KEY` prüfen (mindestens 32 Zeichen, kein Platzhalter), gesichert beibehalten und zusammen mit einem konsistenten Datenbankbackup separat absichern. Einen fehlenden Wert nur vor der Umstellung bereitstellen; vorhandene APP_KEY-abhängige Daten berücksichtigen. Schlüsselwerte weder in Ausgaben noch in Tickets kopieren.
2. Anwendung und Worker für die zusammengehörige Aktualisierung anhalten. PHP-Erweiterungen DOM, fileinfo und OpenSSL sowie Schreib-/Leserechte der Bildablage prüfen.
3. Zusammengehörige Dateien bereitstellen, dann im Projektroot `php tools/protect-customer-access-key.php` mit derselben Umgebung und demselben PHP-Benutzer wie die Anwendung ausführen. Das Tool gibt keinen Schlüssel aus. Bei Fehlschlag nicht freigeben: Umgebung und gesicherten Datenbankzustand prüfen. Keine DDL-Migration notwendig.
4. PHP-FPM/OPcache aktualisieren. Login, 2FA, Geräteprüfung, bestehende Kundencodes, Microsoft-Verbindungen, Portalzugangsdaten und Kontaktbilder prüfen. Danach Worker wieder starten. Die Schlüsselumstellung erhält vorhandene Verschlüsselungsschlüssel und Datenformate der Nutzdaten.
5. Apache `mod_headers`/AllowOverride sowie tatsächliche Header einer HTML-Seite und einer direkten SVG-Datei prüfen. Bei nginx-/CDN-Auslieferung äquivalente SVG-Sandbox und `nosniff` konfigurieren und Asset-Caches leeren. Die lokale Browserprüfung ersetzt diese Serverprüfung nicht.

Rollback: Nach Umstellung auf `wrapped:v1:` kann alter Code den Schlüssel nicht mehr lesen. Bei gestoppten Schreibzugriffen nur die zusammengehörige vorherige Anwendung und das gesicherte Datenbanksnapshot mit passendem `APP_KEY` wiederherstellen. Nach erneuten produktiven Schreibzugriffen keinen pauschalen Datenbank-Restore durchführen; stattdessen einen kontrollierten Rückmigrationsplan erstellen. Alte Sicherungen können weiterhin Klartextschlüssel enthalten und bleiben besonders schützenswert.

Regression: `security_auth_error_test.php`, `security_csrf_shared_test.php`, `security_customer_images_test.php`, `security_customer_logo_response_test.php`, `security_customer_key_test.php`, `security_headers_test.php` unter `tests/`; zusätzlich bestehende Login-/2FA-, Session-Recovery-, Kunden-, Microsoft-, VAT- und Portaltests. `node tests/security_policy_browser_test.js` prüft im lokalen Chrome erzwungene CSP-Sperren, weiterhin mögliche eigene Formularaktionen und Skriptsperren bei direktem SVG-Aufruf. Testdaten und Netzwerkantworten sind isoliert; keine Produktivzugänge oder Nachrichten. Die vollständige Skript-CSP bleibt offen (siehe Sicherheitshandbuch).

## Paket 22a – Verbesserungsvorschläge (15.09.2026)

Gemeinsam ausliefern: `ImprovementSuggestionController`, die umgestellten Aufrufer in `SystemAdministrationController`, `ImprovementSuggestionCreateService`, `ImprovementSuggestionRepository`, `ImprovementSuggestionScreenshotService`, `ImprovementSuggestionUrlService`, `ImprovementSuggestionNotificationService`, `system/improvement-suggestion-create-error.php`, `RouteHandlerService` und `public/index.php`. Die beiden alten Handler `improvement-suggestion-create.php` und `improvement-suggestion-screenshot.php` unter `app/Services/RouteHandlers/` entfallen. Die vorhandenen deklarativen Routen und Zugriffsregeln bleiben erhalten.

Keine neue Migration; Basistabelle aus Migration 215 bleibt erforderlich. Die optionalen Referrer-Spalten werden verbindungsbezogen geprüft. Dateiablage und bisherige Screenshots bleiben kompatibel; vorhandene PHP-Erweiterungen fileinfo/mbstring und Dateirechte für `storage/improvement_suggestions` werden weiter benötigt. Die Vorschlagsanlage startet ihre eigene Transaktion und lehnt einen bereits offenen Transaktionskontext vor Dateiablage ab. Mailtransport, globale Einstellungen und URL-Basis sind vorhandene Integrationsabhängigkeiten; deren weitere Auslagerung gehört zu Paket 24.

Prüfungen: `php tests/improvement_suggestion_creation_test.php`, `python3 tests/improvement_suggestion_http_test.py`, `php tests/improvement_notification_preferences_test.php`, `php tests/improvement_suggestion_reply_test.php`, `php tests/improvement_reply_images_test.php`, `php tests/monolith_growth_guard_test.php`. Der HTTP-Test benötigt einen lokalen PHP-Testserver; Datenbank/Dateien liegen temporär, Benachrichtigungen sind ersetzt. Kein Produktivversand oder Live-MySQL-Test. Rollback durch Wiederherstellung der zusammengehörigen Anwendungsversion einschließlich alter Handler; keine Datenrückmigration nötig.

## Monats- und Kundentabellen: gemeinsames Layout (14.09.2026)

`app/Views/reports/commercial-status.php` und `public/assets/admin/commercial-status-analysis.css?v=4` gemeinsam bereitstellen. Beide Tabellen nutzen feste Breite und senkrechte Überschriften einschließlich „Gesamt“. Die Kundenspalte ist breiter und erlaubt den vollständigen Umbruch langer Namen. Unter 700 Pixel Inhaltsbreite werden beschriftete Werte je Monat/Kunde angezeigt; unter 400 Pixel einspaltig. Keine Migration und keine Änderung der Auswertungslogik.

Prüfung: `node tests/commercial_status_analysis_browser_test.js` (fünf Bildschirmbreiten, vollständiger Statuskatalog, lange Überschriften/Kundennamen), `php tests/commercial_status_analysis_test.php`. Lokal geprüft; Deployment ausständig.

## Monatsauswertung: kompakte Statusspalten (14.09.2026)

View `app/Views/reports/commercial-status.php` und `public/assets/admin/commercial-status-analysis.css?v=3` gemeinsam bereitstellen. Keine Migration. Die Monatsübersicht nutzt senkrechte Überschriften und feste Tabellenbreite; unter 700 Pixel Inhaltsbreite erscheinen die Werte als beschriftete Monatsblöcke (unter 400 Pixel einspaltig). Gilt durch die gemeinsame View für Angebote und Ausschreibungen. Die Kundentabelle bleibt unverändert.

Validierung: `node tests/commercial_status_analysis_browser_test.js` mit vollständigem Statuskatalog und langer individueller Statusbezeichnung, fünf Ansichtsbreiten, Screenshots der Desktop-/Mobilansicht. `php tests/commercial_status_analysis_test.php` sichert die unveränderte Auswertung. Lokal geprüft; produktives Deployment ausständig.

## Außendienstfilter in Statusauswertungen (14.09.2026)

`CommercialStatusAnalysisController`, `CommercialStatusAnalysisService`, `CustomerListService`, View `reports/commercial-status.php` und CSS `commercial-status-analysis.css?v=2` gemeinsam bereitstellen. Der bestehende Außendienstkatalog der Unternehmensliste wird wiederverwendet; keine Schemaänderung. Die zugrunde liegende Auswertungsberechtigung für Ausschreibungen setzt weiterhin Migration 325 voraus.

Regression: `php tests/commercial_status_analysis_test.php` und `node tests/commercial_status_analysis_browser_test.js`. Geprüft sind Kundenzuordnung, ausgeschlossene andere Kunden, inaktive Kontakte, leere Ergebnisse, ungültige IDs, identische Filterung fehlender Datumsangaben, alphabetische Namensausgabe, Filterwechsel bei erhaltenem Zeitraum und ausgerichtete Formularfelder auf Desktop/Mobil. Lokal geprüft, nicht produktiv bereitgestellt.

## Statusauswertungen über alle Kunden (14.09.2026)

Migration `325_tender_analytics_permission.sql` vor Freigabe der Ausschreibungsauswertung ausführen; für Angebote wird die bestehende Berechtigung aus Migration 302 genutzt. Controller `CommercialStatusAnalysisController`, Service `CommercialStatusAnalysisService`, View `reports/commercial-status.php`, CSS `commercial-status-analysis.css?v=1`, deklarative Routen und die beiden Listen-Views gemeinsam ausliefern. Keine Änderung bestehender Angebots-/Ausschreibungsdaten und keine externen Dienste oder Cronjobs. Die Auswertungsabfragen lesen aggregierte Werte und führen keine Schema-Initialisierung aus.

Prüfung: `php tests/commercial_status_analysis_test.php`, `php tests/customer_offer_analysis_test.php`, `php tests/monolith_growth_guard_test.php`, `node tests/commercial_status_analysis_browser_test.js` (Playwright/Chrome). Regressionen prüfen echte PDO-Abfragen auf isolierter SQLite-Datenbank, beide Rechte pro Route, Angebotsdatum trotz späterer Annahme, inklusive Tagesgrenzen, ausgeschlossene Papierkorbeinträge, Sonderstatus, Ausschreibungsgewinne, fehlende Daten, HTML-Escaping sowie Desktop-/Mobilansicht. Produktive MySQL-Daten und Deployment wurden lokal nicht geprüft.

## Verantwortungszeilen: reine Bleistift-Aktion (14.09.2026)

Matrix-View `app/Views/settings/contact-responsibility-matrix.php` und `contact-responsibility-matrix.css?v=7` gemeinsam bereitstellen. Die rechte Aktion zeigt nur das Bleistift-Icon, mit Tooltip „Bearbeiten“ und abteilungsspezifischem `aria-label`. Bestehende SVG-View bleibt erforderlich. Keine Migration oder Änderung des Bearbeitungsziels. Prüfung: `node tests/contact_responsibility_matrix_browser_test.js`.

## Sichtbares Bearbeiten-Icon (14.09.2026)

`app/Views/shared/icons/pencil.php`, `app/Views/settings/contact-responsibility-matrix.php` und `contact-responsibility-matrix.css?v=6` gemeinsam bereitstellen. Das unveränderte UIkit-Bleistiftsymbol wird als SVG bereits im HTML ausgeliefert und übernimmt die Textfarbe. Es bleibt bei verzögerter oder fehlender UIkit-Iconinitialisierung sichtbar. Die ältere leere `uk-icon`-Hülle wird ersetzt; keine zusätzliche JavaScript-Initialisierung, externe Quelle oder Migration. Prüfung: `node tests/contact_responsibility_matrix_browser_test.js` blockiert die UIkit-Skripte ausdrücklich.

## Verantwortungsübersicht: rechte Aktionsspalte (14.09.2026)

`app/Views/settings/contact-responsibility-matrix.php` und `public/assets/admin/contact-responsibility-matrix.css?v=5` gemeinsam bereitstellen. „Bearbeiten“ steht rechts am Ende jeder aktiven Abteilungszeile mit Bleistift-Icon. Mobil folgt die Aktion den fachlichen Angaben. Keine Migration oder Änderung der Berechtigungen/Speicherlogik. Prüfung: `node tests/contact_responsibility_matrix_browser_test.js`.

## Migration 323: Fehler 1005 / errno 121 (14.09.2026)

Ursache bei vorhandenen Tabellen aus dem früheren Matrix-Entwurf: Die Constraint-Namen `fk_wadls_department`, `fk_wadl_scope` und `fk_wadl_contact` waren erneut verwendet worden. MySQL verlangt datenbankweit eindeutige Fremdschlüsselnamen. Die aktuelle Fassung von `323_department_area_leaders.sql` verwendet stattdessen `fk_wenzel_department_lead_scopes_department`, `fk_wenzel_department_leads_scope` und `fk_wenzel_department_leads_contact`.

Die vollständige korrigierte Migration 323 erneut ausführen, anschließend die noch ausständige Migration 324. `CREATE TABLE IF NOT EXISTS` lässt bereits vorhandene Tabellen unverändert. Keine Tabellen löschen und keine Fremdschlüsselprüfung abschalten. Bereits vorhandene, erfolgreich erzeugte Zieltabellen benötigen keine Umbenennung ihrer Constraints. Zur rein lesenden Diagnose: `SELECT TABLE_NAME, CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_TYPE = 'FOREIGN KEY' AND CONSTRAINT_NAME IN ('fk_wadls_department','fk_wadl_scope','fk_wadl_contact');`.

Prüfung: `php tests/department_lead_constraint_names_test.php`, `php tests/department_area_lead_test.php`, `php tests/department_responsibility_test.php`. Die fachlichen Tests verwenden SQLite; die Prüfung der datenbankweit eindeutigen Constraint-Namen erfolgt zusätzlich separat, weil SQLite diese MySQL-Regel nicht erzwingt.

## Ansprechpartner-Einstellungen: Reiter und Kontaktbearbeitung (14.09.2026)

`ContactSettingsController`, `app/Views/settings/contacts.php`, alle `contact-settings-*.php`-Views und die Assets `contact-settings.css?v=1`, `contact-settings-tabs.js?v=2`, `contact-settings-list.js?v=1` gemeinsam bereitstellen. Keine zusätzliche Migration oder Berechtigung. Die zuvor dokumentierte Abteilungsleitungs-Migration bleibt für die neue Leitungszuordnung erforderlich, unabhängig von dieser Darstellungsänderung.

Unter Einstellungen → Wenzel-Ansprechpartner stehen vier Reiter zur Verfügung. Ansprechpartner bündelt die persönlichen Stammdaten, Zuordnung, PDF-/Signatur-Einstellungen und die persönlichen Verantwortlichkeiten. Die Personenliste ist während der Bearbeitung eingeklappt. „Ansprechpartner speichern“ speichert das gesamte Personenformular einschließlich eingeklappter PDF-Einstellungen. Die persönlichen Verantwortlichkeiten werden nach Einrichtung der Abteilungshierarchie aus der Abteilung abgeleitet; ihre Ansicht verlinkt zur zentralen Zuordnung. Vor Migration bleibt die bisherige separate Speicheraktion verfügbar. Abteilungen/Auftragsmail, globale Verantwortungsmatrix und Rollen haben jeweils einen eigenen Reiter und ihre bisherigen Speicheraktionen.

Bestehende Direktlinks `#contacts`, `#departments`, `#areas`, `#roles` und `#contact-editor` funktionieren weiter; `#contact-responsibilities` öffnet die persönlichen Verantwortlichkeiten und ist das Rücksprungziel nach deren Speicherung. Reiterwechsel lädt die Seite nicht neu und verwirft keine Eingaben. Eine neue Person wird über eine eigene Neuanlage-URL geöffnet. Bei deaktiviertem JavaScript werden alle Bereiche untereinander angezeigt.

Prüfung: `node tests/contact_settings_tabs_browser_test.js` prüft reale Views mit isolierten Testdaten, Direktlinks, Navigation/Tastatur, Formularwerte, Validierung eingeklappter Felder, Neuanlage, verknüpfte Signaturen und Desktop/Mobil. Zusätzlich Kontaktstruktur-/Löschtests, Verantwortungsmatrix-Regressionen und Monolith-Architekturprüfung ausführen. Keine Produktivdaten oder E-Mails für diese Tests erforderlich.

## Verantwortlichkeiten: Bereich → Abteilung → Bereichsleitung (14.09.2026)

**Verbindliches Modell:** Jede Abteilung gehört genau einem Bereich. Die intern „Bereichsleitung“ genannte Leitung wird der Abteilung zugeordnet. Eine Person kann mehrere Abteilungen leiten, auch außerhalb ihrer eigenen Mitarbeiter-Abteilung. Die Disponenten einer Abteilung folgen deren Bereich; bestehende individuelle Bereichsrollen sind nach expliziter Abteilungszuordnung nicht mehr maßgeblich. Keine Leitung bedeutet keinen Andruck. Identische Personen werden in der PDF-Ausgabe weiterhin dedupliziert.

Migrationen `323_department_area_leaders.sql` und anschließend `324_department_area_assignment.sql` ausführen. 323 speichert explizite Abteilungsleitungen einschließlich bewusst leerer Auswahlen. 324 ergänzt `wenzel_department_area_assignment`: Primärschlüssel `department_id` stellt genau einen Bereich pro gepflegter Abteilung sicher. Die Tabelle gemeinsam mit `wenzel_department_lead_scopes`, `wenzel_department_leads` und den Stammtabellen sichern. Referenzierte Bereiche können nicht versehentlich gelöscht werden; eine Abteilung wird durch Änderung ihrer Zuordnung verschoben.

Migration 324 errät keine Zuordnung aus unterschiedlichen Mitarbeiterrollen. Ungepflegte Abteilungen erscheinen als „Noch nicht zugeordnet“. Ihre bisherigen Mitarbeiter-/Bereichsrollen bleiben für bestehende Abläufe wirksam, bis die Abteilung explizit gespeichert wird. Bisherige Bereichsleitungen werden zur Prüfung vorausgewählt, soweit noch keine explizite Abteilungsleitung besteht. Die erste Speicherung bestätigt sowohl genau einen Bereich als auch die gewählte Leitung. Kein Umschreiben historischer Mitarbeiterdaten oder bereits erzeugter PDF-Dateien.

Bedienung im Reiter Verantwortlichkeiten: Die kompakte Übersicht zeigt Bereich | Abteilung | Bereichsleitung | Disponenten, eine Zeile je Abteilung. „Bearbeiten“ öffnet ausschließlich die gewählte Abteilung mit drei Feldern in derselben Hierarchie. Bereich wählen, Leitung auswählen, „Zuordnung speichern“. „Weitere Bereichsleitung“ erlaubt bei Bedarf mehrere Personen. Eine Person darf bei mehreren Abteilungen gewählt sein. Disponenten werden automatisch über die Mitarbeiter-Abteilung angezeigt; ihr Name öffnet die Bearbeitung in einem neuen Tab. Abteilungen ohne Mitarbeiter können bereits zugeordnet werden. „Bereiche verwalten“ bietet die kompakte Stammdatenpflege, „Abteilung anlegen“ wechselt zum vorhandenen Abteilungsreiter.

Nach Migration zeigt die persönliche Verantwortlichkeitsansicht die abgeleitete Struktur und verlinkt zur Abteilungszuordnung. Eine konkurrierende manuelle Disponenten-Bereichszuordnung entfällt dort. Der Bereich im Personenformular wird anhand der gewählten Abteilung als deaktiviertes Feld angezeigt und bei einem Abteilungswechsel automatisch aktualisiert. Das Info-Icon oberhalb des rechten Feldrands zeigt „Wird über die Abteilung festgelegt.“ bei Mausberührung, Tastaturfokus oder Antippen. Alte individuelle Bereichswerte bleiben intern erhalten, bestimmen die neue Hierarchie jedoch nicht. Bei einem deaktivierten zugeordneten Bereich wird nicht auf alte Mitarbeiterbereiche zurückgefallen.

`DepartmentResponsibilityService` validiert aktive Abteilung/Bereich und aktive, nicht gelöschte Personen. Bereich und Leitung werden in einer Transaktion gespeichert. Eine Abteilungssperre und Versionsvergleich verhindern unbemerkte Überschreibungen durch ältere Formulare. Ungültige Auswahl oder Schreibfehler rollen beide Änderungen zurück. Der Controller verwendet die bestehende `offers.blocks`-Berechtigung und CSRF-Prüfung; Audit-Ereignis `contact.department_responsibility_saved`. Keine neue Route oder Fachlogik im Frontcontroller.

Gemeinsam ausrollen: neue Migration/Service, `DepartmentAreaLeadService`, `ContactResponsibilityMatrixService`, `OfferContactAreaService`, `ContactSettingsController`, Verantwortungsmatrix-/Personen-Views, `contacts.php`, `contact-responsibility-matrix.css?v=4`, `department-responsibility.js?v=1`, `contact-settings-tabs.js?v=2`. Ohne vollständige Migration zeigt die Matrix einen Hinweis und bietet keine neue Zuordnungsspeicherung an.

Prüfung: `php tests/department_responsibility_test.php` (Migration, eindeutiger Bereich, Verschieben, Rollback nach Teiländerung, veraltete Formulare, inaktive/gelöschte Auswahl, geteilte und leere Leitung, PDF); `node tests/contact_responsibility_matrix_browser_test.js` (drei bündige Bearbeitungsfelder, kompakte Übersicht, Suche, Speicherung und Mobilansicht); `node tests/contact_settings_tabs_browser_test.js` (Reiter-/Personenintegration). Bestehende Rollen-/PDF-, Kontaktstruktur-/Lösch- und Monolith-Tests ergänzen die Prüfung.

## Terminende-Voreinstellung in Leads (14.09.2026)

`public/assets/admin/lead-appointment-defaults.js`, `app/Views/leads/appointment-defaults-script.php`, `LeadController` und `app/Admin/lead_master_details.php` gemeinsam bereitstellen. Keine Migration oder Serverkonfiguration. Die Voreinstellung ist eine Formularhilfe: Beginn plus eine Stunde, bei Überschreiten von Mitternacht am Folgetag. Sie funktioniert in Anlage/Bearbeitung und Stammdaten; JavaScript muss aktiviert sein. Bestehende serverseitige Datumsvalidierung bleibt maßgeblich.

Manuelle Ende-Korrekturen werden erhalten. Leeres Ende bzw. vorhandener Ein-Stunden-Vorschlag folgt Startänderungen; ein bereits gespeichertes abweichendes Ende wird nicht überschrieben. Leeren des Endes aktiviert den Vorschlag für die nächste Startänderung erneut. Bestehende Datensätze werden nicht beim bloßen Öffnen verändert. Prüfung: `node tests/lead_appointment_defaults_browser_test.js` (Playwright/Chromium), `php tests/lead_create_input_integrity_test.php`, `php tests/monolith_growth_guard_test.php`.

## Antwortbilder bei Verbesserungsvorschlägen (14.09.2026)

Migration `_database/migrations/322_improvement_reply_images.sql` nach der vorhandenen Antwortmigration 241 einmalig ausführen. Gemeinsam bereitstellen: `ImprovementSuggestionReplyService`, `ImprovementReplyImageService`, beide betroffenen Controller, `app/Http/routes.php`, die drei Antwort-Views unter `app/Views/system/`, `public/assets/admin/improvement-reply-images.js` und den um die alten Antworthelfer verkleinerten `public/index.php`. Vor Migration bleiben Textantworten möglich; die Bildauswahl zeigt stattdessen einen Migrationshinweis. Ein Bild-POST ohne Migration wird vor Speicherung und Versand abgelehnt.

PHP benötigt GD mit PNG-/JPEG-Unterstützung; für WebP-Eingang zusätzlich GD-WebP-Unterstützung. Upload-Limits: maximal fünf Bilder, jeweils 5 MiB, zusammen 10 MiB (auch nach Aufbereitung); maximal 12 Megapixel und 8.000 Pixel je Seite. `upload_max_filesize` mindestens `5M`, `post_max_size` mindestens `16M`, `max_file_uploads` mindestens 5; Webserver-/Proxy-Requestlimit entsprechend mindestens 16 MiB. Der Mailtransport muss die durch Base64 ungefähr um ein Drittel vergrößerten Anhänge zulassen.

Der PHP-Prozess benötigt Schreibrechte auf `storage/improvement_suggestions/replies/` (automatisch angelegt, Verzeichnis 0750, Dateien 0640). Diesen privaten Ordner gemeinsam mit der Datenbank sichern und wiederherstellen; keine statische Webfreigabe. Bilder werden ausschließlich nach Login, `settings.view` und Sysadmin-Prüfung ausgeliefert, ohne Browsercache. Bei SMTP-/Graph-Fehlern bleiben Bilder am fehlgeschlagenen protokollierten Antwortversuch erhalten. Vor erneutem Versand Bilder erneut hinzufügen; es gibt keinen automatischen Neuversand. Dateibereinigung erfolgt bei Fehlern vor Anlage des Antwortversuchs; keine neue Cronaufgabe.

Prüfung: `php tests/improvement_reply_images_test.php`, `php tests/improvement_suggestion_reply_test.php`, `php tests/improvement_notification_preferences_test.php`, `php tests/monolith_growth_guard_test.php` und `node tests/improvement_reply_images_browser_test.js` (Playwright/Chromium). Der Browsertest startet einen isolierten lokalen PHP-HTTP-Server, nutzt echte Multipart-Uploads und einen simulierten Mailtransport; er verschickt keine E-Mails.

## Lead-Umsatzplanung und Angebotsarten (14.09.2026)

**PDF und formatierte Eingabe:** Zusätzlich `LeadPdfService`, `LeadPdfRenderer`, den erweiterten `LeadSalesPotentialService`, `sales-potential-fields.php` und `public/assets/admin/lead-sales-potential.js` gemeinsam bereitstellen. Keine weitere Migration. Bei vorhandenem Umsatz (auch 0) und mindestens einer Angebotsart erscheint „Potential“ zwischen Stammdaten und Teilnehmern; bei unvollständigen oder alten Daten entfällt der gesamte Bereich. Beide Exporte (mit und ohne Dokumente) nutzen dieselbe Darstellung. Bereits erzeugte PDFs ändern sich erst bei erneutem Export.

Das Umsatzfeld gruppiert Zahlen schon beim Tippen und zeigt nach Verlassen zwei Dezimalstellen. Dezimalstellen mit Komma eingeben; ein getippter Dezimalpunkt wird umgewandelt. Einfügen unterstützt auch Zahlen mit Dezimalpunkt. Tausenderpunkte sind reine Darstellung, gespeichert wird weiterhin der exakte Dezimalbetrag. Ohne JavaScript akzeptiert die Servervalidierung ebenfalls deutsche Zahlen mit Tausenderpunkten, einschließlich ganzer Beträge. Prüfung: `php tests/lead_pdf_potential_test.php` (benötigt mPDF und Poppler/pdftotext; optionaler PDF-Ausgabepfad), `php tests/lead_sales_potential_test.php`, `node tests/lead_sales_potential_browser_test.js`.

Migration `_database/migrations/321_lead_sales_potential.sql` einmalig ausführen. Anschließend `LeadSalesPotentialService`, `LeadController`, `app/Admin/lead_master_details.php` und die drei Views `sales-potential-fields.php`, `sales-potential-summary.php`, `sales-potential-error.php` unter `app/Views/leads/` gemeinsam bereitstellen. Das Schema wird vor Anzeige geprüft; vor vollständiger Migration werden die neuen Felder nicht angeboten. Alte Formulare ohne Feldmarker überschreiben die neuen Daten nicht.

Bedienung: Lead anlegen/bearbeiten bzw. Details → Stammdaten bearbeiten → Verkaufschance. Checkbox „Als Verkaufschance kennzeichnen“, optionale Abschlusswahrscheinlichkeit (10, 25, 50, 75 oder 100 %) sowie optionaler EUR-Betrag und Zeitraum pro Jahr, pro Monat, pro Woche oder einmalig; Tagespreise, Angebote und Ausschreibungen frei kombinierbar. Ein leerer Betrag bedeutet „Nicht angegeben“, 0 bleibt ausdrücklich 0. Keine Ableitung aus Umsatzimporten, keine automatische Jahreshochrechnung, keine Übernahme in neue Folgeleads oder Kalenderinhalte. Lead-PDFs erhalten den unten beschriebenen Potential-Bereich. Leseberechtigte sehen die Werte in den Details; Änderungen verwenden die bestehenden `customers.edit`- und CSRF-Prüfungen. Audit `lead.saved` bzw. `lead.master_data.updated` enthält `sales_potential`. Keine neuen externen Dienste oder Cronjobs.

Tests: `php tests/lead_sales_potential_test.php`, `node tests/lead_sales_potential_browser_test.js`, `php tests/lead_create_input_integrity_test.php`, `php tests/lead_customer_address_selection_test.php`.


## Leadbericht und Designlayout (15.09.2026)

Migration `_database/migrations/327_lead_report_options.sql` einmal nach 326 ausführen. Neue Spalte `leads.pdf_page_break_after_attendees`, Standard 0. `LeadController`, `lead_master_details.php`, `LeadReportOptionsService`, `LeadPdfDesignService`, `LeadPdfService`, `LeadPdfRenderer` und neue Views sowie `DesignSettingsController`/Designansicht gemeinsam bereitstellen. Vor Migration bleiben Berichte und alte Formulare benutzbar; die neue Leadoption ist ausgeblendet. Keine Änderung bestehender Teilnehmer oder Kalendereinladungen.

**Bedienung:** Unter Lead anlegen/bearbeiten oder Details → Stammdaten bearbeiten → Leadbericht den „Seitenumbruch nach den Teilnehmern“ aktivieren. Teilnehmer erscheinen erst bei mehr als einer Person einschließlich des Organisators. E-Mail-Groß-/Kleinschreibung und interne Benutzerreferenzen verhindern doppelte Organisatoren. Bei ausgeblendeten Teilnehmern erfolgt auch mit gesetzter Option kein Umbruch. Ohne Option laufen Lead-Inhalte und Bearbeitungsverlauf fortlaufend weiter. Bestehende Leads starten ohne manuellen Umbruch. Die Option wird innerhalb derselben Transaktion wie die Stammdaten gespeichert; alte Formulare ohne Kennzeichen erhalten den Wert. Audit `lead.saved` und `lead.master_data.updated` ergänzen `report_options` (true/false; null bei unveränderter Option).

`LeadPdfFilenameService` erhält Umlaute/Unicode-Buchstaben in generierten Lead-PDF-Dateinamen. `LeadDocumentController` überträgt beide Exporte mit UTF-8-`filename*` und ASCII-Fallback; Metadatentitel und UTF-8-Dateiname stimmen überein. Service, PDF-Generator und Controller gemeinsam bereitstellen. Kein Umbenennen gespeicherter Uploads; keine zusätzliche Migration.

Die Metadaten beider Lead-PDF-Exporte enthalten den tatsächlichen Ausgabedateinamen als Titel; `DisplayDocTitle` fordert dessen Anzeige durch den PDF-Viewer an. Der HTTP-Dateiname und der Titel sind damit identisch. Browser-/Viewer-Einstellungen können die Anzeige weiterhin beeinflussen. Keine neue Migration für diese Titeländerung.

Der Dokumentbereich entfällt bei fehlenden Lead-Dokumenten vollständig. „Bericht erstellt am … · Wenzel WeConnect / WeLead“ erscheint mit einem einheitlichen Erstellungszeitpunkt in der echten Fußzeile jeder Berichtsseite, 8 mm über dem unteren Seitenrand. mPDF reserviert bei sehr kleinem unteren Rand automatisch ausreichend Platz plus 3 mm Abstand zum Inhalt. Angehängte Dokumente erhalten diese Berichtsfußzeile nicht.

**Layout:** Einstellungen → Design & PDF → Leadbericht (`/admin/settings/design/#leadbericht`), bestehende Berechtigung `settings.design` und CSRF. Eigene Seitenränder (Standard oben/links/rechts 15 mm, unten 20 mm), Schriftart und Schriftgrößen für Fließtext, Titel, Leadbezeichnung, Status und Bereichsüberschriften sowie Abstände vor Stammdaten, weiteren Bereichen und innerhalb der Tabellenzellen. Zahlen werden serverseitig begrenzt. Einstellungen unter `lead_pdf_*` in `offer_settings`; keine Konfigurationsmigration nötig. Schriftart kann die globale PDF-Schrift übernehmen, alle Zahlen sind unabhängig vom Angebotslayout. Das Berichtsbriefpapier und dessen Aktivierung werden weiterhin unter Dokumente gepflegt. Beim Deployment den oberen Rand anhand des verwendeten Berichtsbriefpapiers kontrollieren. Beide PDF-Endpunkte erzeugen den Bericht mit den aktuellen Einstellungen; bereits erzeugte Dateien und angehängte PDFs/Adresskarten behalten ihr bisheriges Layout.

**Prüfung:** `php tests/lead_report_options_test.php` prüft Optionen, Wertebegrenzung, Speicherung, Teilnehmer und echte PDF-Seiten/Koordinaten (benötigt mPDF und `pdftotext`; optionales Ausgabeverzeichnis als Argument). `node tests/lead_report_design_browser_test.js` prüft die neuen Formulare mit lokalen Fixtures, gespeicherten Werten und Desktop-/Mobilbreiten (Playwright; optional `PLAYWRIGHT_CHROMIUM_EXECUTABLE`). Bestehende Prüfungen `lead_pdf_service_test.php`, `lead_pdf_potential_test.php`, `lead_pdf_address_maps_test.php`, `lead_pdf_teams_link_test.php` und `lead_sales_potential_test.php` mit ausführen. Keine neuen externen Runtime-Dienste, Secrets oder Cronjobs.

**Rückweg:** Vorherigen Code gemeinsam zurückspielen. Neue Spalte und `lead_pdf_*`-Einstellungen können in der Datenbank verbleiben; keine Datenlöschung für den Rollback erforderlich.


## Hauptkontakt in der Kundenakte anzeigen (14.09.2026)

`app/Views/customers/show.php` und `app/Views/customer-contacts/primary-badge.php` gemeinsam bereitstellen. Im Reiter Ansprechpartner erscheint die bestehende Kennzeichnung `is_primary` neben dem Namen als „Hauptkontakt“ mit Stern. Keine Datenänderung, neue Route oder Migration; Markierung weiterhin im vorhandenen Kontaktformular wartbar. Prüfungen: `php tests/customer_primary_contact_badge_test.php`, `php tests/customer_show_new_structure_test.php`.


## Adresskarten speichern und als PDF verwenden (14.09.2026)

**Lead-PDF mit Dokumenten:** `LeadPdfService` und `AddressMapSnapshotService` gemeinsam aktualisieren. Der kombinierte Export `/admin/leads/pdf-with-documents?id=…` fügt dem Lead zugeordnete Adresskarten nach den hochgeladenen PDF-Dokumenten an, einschließlich Kundenname und vollständiger Standortliste; auch ohne Uploads. Zusätzlich sind die Karten als einzelne PDF-Dateien eingebettet. Es gilt das beim separaten Kartenexport verwendete Angebotsbriefpapier, der eigentliche Bericht behält sein Berichtsbriefpapier. Keine neue Migration über die bestehende 320 hinaus. Gespeicherte Bilder werden verwendet, ohne Geocoding oder Kachelabruf. Bei fehlendem PNG/Briefpapier wird die betroffene Karte im bestehenden PDF-Fehlerablauf genannt. Temporäre Dateien `wenzel-lead-map-*` bleiben nur bis zur Ausgabe bestehen und werden auch bei Fehlern entfernt. Audit `lead.pdf_with_documents.created` enthält zusätzlich `appended_map_count`. Prüfung: `php tests/lead_pdf_address_maps_test.php` (optional Ausgabepfad als Argument), `php tests/lead_pdf_service_test.php`.

**Aktuelle Karte aktualisieren:** `AddressMapController`, `AddressMapSnapshotService`, Tool-View und `address-map.js?v=5` gemeinsam bereitstellen. Keine neue Migration. Eine geladene oder gerade gespeicherte Karte behält beim Bearbeiten, erneuten Verorten und Speichern ihre ID. „Neue Karte“ startet einen zusätzlichen Eintrag. Beim Wechsel zu einem anderen Kunden entsteht beim Speichern ebenfalls ein neuer Eintrag; eine bestehende Karte kann nicht zu einem fremden Kunden umgehängt werden. Name, Standorttabelle und PNG werden ersetzt; Erstellungsdatum und Ersteller bleiben erhalten, Speichervorgänge werden auditiert. Lead-/Angebotszuordnungen verwenden die aktualisierte Karte bei späterer Ausgabe, bereits erzeugte PDF-Dateien bleiben unverändert. Vor dem Speichern geänderter Rohdaten ist „Auf Karte anzeigen“ erforderlich. PDF vor dem Speichern verwendet die aktuellen verorteten Daten.

**Dateiaustausch:** Neues PNG wird unter einem neuen zufälligen Namen geschrieben, dann wird die Kartenzeile unter Datensatzsperre aktualisiert. Fehler rollen die Datenbank zurück und entfernen das neue PNG; das bisherige PNG bleibt erhalten. Nach Commit wird das alte PNG entfernt. Schlägt nur diese Bereinigung fehl, nennt das PHP-Log mit „Address map updated; old image cleanup required“ die alte Datei. Vor manueller Entfernung prüfen, dass kein `customer_address_maps.image_name` mehr darauf verweist. Regressionen zusätzlich: `php tests/address_map_update_test.php` und `node tests/address_map_browser_test.js`.

**Lead-Zuordnung:** Migration `320_lead_address_maps.sql` nach 319 ausführen. `LeadAddressMapService`, `LeadAddressMapController`, die Views unter `app/Views/leads/`, die aktualisierten Lead-/Kundenansichten, `AddressMapSnapshotService` und `app/Http/routes.php` gemeinsam bereitstellen. Vor Migration bleibt die Leadansicht lesbar; Zuordnungen benötigen die neue Tabelle. Keine neuen Cronjobs oder externen Dienste. Zuordnung unter Kunde → Dokumente → Adresskarten → Lead zuordnen oder direkt unter Lead → Dokumente. Nur Karten desselben Kunden sind auswählbar; Benutzer benötigen `customers.edit` zusätzlich zu `customers.view`. Die Karte wird inklusive Rohdatentabelle verknüpft; ausdrücklich gespeicherte Änderungen derselben Karte erscheinen auch im Lead. Der PDF-Button exportiert die einzelne Karte mit Briefpapier und Kundenname. Zugeordnete Karten werden im Export „PDF mit Dokumenten“ angehängt; der einfache Leadbericht bleibt unverändert.

**Löschschutz für Leads:** Auch Verwendungen in Leads sperren die dauerhafte Kartenlöschung. Zuerst im Lead unter Dokumente „Zuordnung entfernen“ ausführen. Gelöschte Leads behalten ihre Verwendungen für die Historie und sperren damit weiterhin die Kartenlöschung. Die Relationstabelle zusammen mit den Karten-Tabellen und dem privaten PNG-Ordner sichern.

**Karten löschen:** `AddressMapSnapshotService`, `AddressMapController`, `app/Views/customers/address-maps.php` und `app/Http/routes.php` gemeinsam aktualisieren. Keine neue Migration. Mit `customers.edit` unter Kunde → Dokumente → Adresskarten löschen; ohne diese Berechtigung bleiben Öffnen/PDF verfügbar. Verwendete Karten müssen zunächst aus den Angeboten entfernt werden, wobei deren bestehende Bearbeitungssperren gelten. Die Aktion löscht Karte und Rohdaten dauerhaft; Wiederherstellung nur aus Datensicherung.

Dateisystem und Datenbank werden über temporäres Umbenennen gekoppelt. Bei einem Datenbankfehler wird das PNG zurückbenannt. Nach Prozessabbruch oder einem protokollierten Bereinigungsfehler können `*.png.delete-*` in `storage/customer_address_maps` verbleiben: anhand des PNG-Namens in `customer_address_maps.image_name` prüfen; bei vorhandenem Datensatz und fehlendem Original das PNG zurückbenennen, bei endgültig gelöschtem Datensatz den Rest entfernen. Nicht pauschal löschen. Tests: erweiterter `address_map_snapshot_test.php` und `customer_address_map_delete_browser_test.js`.

**Ergänzung Rohdaten und Kundenname:** `AddressMapSnapshotService`, `AddressMapController`, Tool-View und `address-map.js?v=4` gemeinsam bereitstellen. Keine zusätzliche Migration: In `rows_json` werden neue Stände als Objekt `{version:2, rows:[…], source:{text, default_country}}` gespeichert. Der neue Leser verarbeitet auch bisherige Zeilenlisten und rekonstruiert daraus eine bearbeitbare TSV-Tabelle. Alte Programmstände ohne diesen Leser dürfen nicht auf neue Kartenstände zurückgerollt werden; den neuen Snapshot-Service auch für den Angebots-PDF-Prozess mitführen. Die bestehenden Sicherungen von Tabelle und privater PNG-Ablage enthalten damit auch die Rohdaten.

Karte laden → Tabelle bearbeiten → „Auf Karte anzeigen“ → als neuen Stand beim Kunden speichern. Originale Extra-Spalten bleiben bei neu gespeicherten Rohdaten erhalten; bei alten Karten können nur die damals gespeicherten Standortfelder rekonstruiert werden. Kundenadressen werden als bearbeitbare Kopie bereitgestellt, ohne Stammdaten zu verändern. Bis zur erneuten Verortung sind PDF und Speichern nach Eingabeänderungen deaktiviert. Beim direkten PDF-Export genügt die Kundenauswahl für den Andruck des Kundennamens; gespeicherte Karten behalten ihren zugeordneten Kunden.

**Ergänzung Dokumentenreiter:** `CustomerShowService`, `app/Views/customers/show.php`, neue `app/Views/customers/address-maps.php`, `address-map.js?v=3` und Tool-View gemeinsam aktualisieren. Bereits gespeicherte Karten werden nun unter Kunde → Dokumente angezeigt und im Zähler berücksichtigt; kein erneutes Speichern und keine weitere Migration erforderlich. Nach dem Speichern/Laden führt ein Link direkt zum Dokumentenreiter. PDF wird aus dem gespeicherten Kartenstand über den vorhandenen geschützten Export erzeugt. Tests zusätzlich: `customer_show_new_structure_test.php` und die erweiterten Snapshot-/Browserregressionen.

Vor Aktivierung Migration `_database/migrations/319_customer_address_maps.sql` ausführen. Sie legt `customer_address_maps` und `offer_address_maps` an, ohne Stammdaten zu verändern. Gemeinsam deployen: neue `AddressMapSnapshotService`, `AddressMapImageService`, `AddressMapPdfService`, `OfferAddressMapController`; erweiterte `AddressMapController`, `AddressMapService`, `OfferDocumentService`, `OfferPdfGenerationService`; Tool-/PDF-/Angebotsdokument-Views, Kundenansicht, Routen, `address-map.js?v=2` und `address-map.css?v=3`. Ohne Migration bleiben Vorschau und direkter PDF-Export nutzbar; Speicherung meldet die fehlende Migration, die Angebotsauswahl bleibt ausgeblendet.

Zusätzlich GD und mPDF bereitstellen; cURL und bestehende Kachelkonfiguration `intermodal_tile_url` bleiben erforderlich. Die bestehende Kachelablage unter `IntermodalMapService::pdfMapStorageRoot()/tiles` muss beschreibbar sein. Externe Kacheln werden nur beim direkten Export bzw. Erstellen einer gespeicherten Karte benötigt. Alle Kacheln des Ausschnitts müssen gültig sein; bei Ausfall wird ein verständlicher Fehler angezeigt. Keine neuen externen Runtime-URLs. Die erste Kartenerstellung kann durch den Kachelabruf länger dauern, gespeicherte Karten werden ohne erneuten Abruf ausgegeben.

Das zentrale Angebotsbriefpapier des Standardunternehmens (ersatzweise Branding-Asset `offer_letterhead_pdf`) muss vorhanden sein. Fehlt es, fordert der PDF-Export zur Einrichtung auf. Im Angebots-PDF gilt das Briefpapier des jeweiligen Angebots; dessen bestehende Einstellungen bleiben maßgeblich. Montserrat-Schriften liegen in `storage/fonts/montserrat`; Seitenränder und Grundschrift stammen aus den zentralen PDF-Einstellungen.

Private Ablage `storage/customer_address_maps` mit PHP-Schreibrechten (Verzeichnis 0770, PNG 0660). **Diesen Ordner zusammen mit beiden neuen Tabellen sichern und wiederherstellen**; er ist fachlicher Bestand und kein löschbarer Cache. Keine direkte Webfreigabe einrichten. Eine Karte besteht aus einer gespeicherten Standorttabelle und ihrem Bild; erneutes Speichern aktualisiert denselben Eintrag. „Neue Karte“ legt einen zusätzlichen Eintrag an. Wird eine Karte aus einem Angebot entfernt, bleibt die Kundenkarte erhalten. Änderungen an Kundenadressen ändern bestehende Karten nicht. Es werden keine Kundenadressen oder Standortnamen an den Kacheldienst geschickt, nur die angefragten Kartenausschnitte.

Benutzung: optionale Excel-Spalte „Name des Standortes“, Liste verorten, Kartenname vergeben; „PDF“ lädt die gesamte Karte einschließlich Standortliste herunter. Zum Speichern Kunden per Livesuche auswählen. Gespeicherte Karten stehen im Tool und im Kundenreiter „Adressen“ zur Verfügung. Unter Angebot → Dokumente → Adresskarten im Angebots-PDF auswählen. Nur Karten des Angebotskunden können neu zugeordnet werden; gesperrte Angebote müssen über den bestehenden Ablauf entsperrt werden. Beim Speichern und Exportieren gelten alle ermittelten Zeilen, nicht lediglich der aktuelle Länder-/Ergebnisfilter.

Regressionen: `php tests/address_map_test.php`, `php tests/address_map_snapshot_test.php`, `php tests/address_map_pdf_test.php`, `node tests/address_map_browser_test.js`, `php tests/offer_pdf_generation_service_test.php`, `php tests/offer_pdf_generation_renderer_test.php`, `php tests/offer_pdf_attachment_service_test.php`, `php tests/monolith_growth_guard_test.php`. PDF-Prüfmuster optional über zweiten Parameter des Snapshot-Tests; `ADDRESS_MAP_REAL_TILES=1` prüft öffentliche Testorte mit echten Kacheln. Produktives Briefpapier nach Bereitstellung zusätzlich mit den eigenen Seitenrändern abnehmen.

## Adresskarte (14.09.2026)

Marker-Anzeige korrigiert: `public/assets/admin/address-map.css` und `app/Views/tools/address-map.php` gemeinsam aktualisieren (CSS-Version 2). Eine gezielte Ausnahme verhindert, dass globale Responsive-Styles die Leaflet-Zeichenfläche auf 0 Pixel Breite reduzieren. Bereits eingefügte Listen vor dem Neuladen sichern und danach erneut „Auf Karte anzeigen“ ausführen. Die PLZ-Cachedateien müssen dafür nicht gelöscht werden.

Gemeinsam bereitstellen: `AddressMapController`, `AddressMapService`, `PostalMapService`, vorhandener gemeinsamer `CustomerLiveSearchService`, `app/Views/tools/address-map.php`, `public/assets/admin/address-map.js`/`.css`, gemeinsame `offer-create-livesearch.css`, deklarative Routen und Menüänderung in `app/Admin/Layout.php`. Lokale Leaflet-Dateien unter `public/vendor/leaflet` müssen vorhanden sein. Zugriff mit `customers.view`; keine zusätzliche Migration.

PHP benötigt cURL, ZipArchive und mbstring. Die optionale Intl-Erweiterung ergänzt weltweite deutsche/englische Ländernamen und Länderoptionen aus ICU; ISO2-Codes und die vorhandenen zentralen Länder-Aliasse funktionieren auch ohne Intl. Der PHP-Benutzer benötigt Schreibrechte auf `storage/cache/address-map` beziehungsweise auf den übergeordneten Ordner für die Erstanlage. HTTPS-Egress zu `download.geonames.org` erlauben. Pro angefordertem Land wird einmal die öffentliche `{ISO2}.zip` geladen (5 Sekunden Verbindungs-, 25 Sekunden Gesamttimeout; maximal 32 MB komprimiert/128 MB entpackt). Nur der erwartete `{ISO2}.txt`-Eintrag wird gelesen, keine Pfade aus Archiven extrahiert. Vorhandene TXT-Dateien können auch administrativ aus GeoNames-Länderdumps bereitgestellt werden.

Cachedateien bleiben bis zur bewussten Aktualisierung verfügbar. Zur Aktualisierung eine neue geprüfte TXT-Datei atomar ersetzen oder die betreffende TXT-Datei entfernen; der nächste Lauf lädt sie erneut. Nach fehlgeschlagenem HTTP-Download verhindert `{ISO2}.failed` eine Stunde lang wiederholte Zugriffe; nach Behebung kann die Markierungsdatei entfernt werden. Lockdateien dürfen bestehen bleiben. Der Cache enthält öffentliche Ortsdaten und kann neu aufgebaut werden; kein notwendiger Bestandteil einer fachlichen Datensicherung.

Kachelquelle bleibt über `intermodal_tile_url` wartbar. Keine Adressdaten werden an GeoNames gesendet; der Browser lädt Kartenausschnitte vom konfigurierten Kacheldienst. Die Kartenposition ist ausdrücklich nur eine PLZ-/Ortsnäherung. Nicht alle Länder/PLZ sind verfügbar; insbesondere GB/CA/NL enthalten im verwendeten Standarddump nur PLZ-Bezirke. Quelle und Lizenznachweis werden auf der Seite angezeigt.

Abnahme: gemischte Liste `PLZ / Ort / Land` mit Österreich und Deutschland, leere Land-Zelle mit AT-Vorgabe, Konflikt bei PLZ/Ort, mehrfach identische Position und Kunde mit mehr als 60 Nebenadressen prüfen. Tests: `php tests/address_map_test.php`, `node tests/address_map_browser_test.js`, Architekturprüfung. Eine laufende Verarbeitung kann nach dem aktuellen Land gestoppt werden; zum Wiederholen erneut starten. Das Schließen der Seite beendet die weitere Länderverarbeitung, bereits geladene Länderdaten bleiben im Cache.

## Portal-Livesuche entsprechend Angebotsanlage (14.09.2026)

Gemeinsam bereitstellen: `app/Services/CustomerLiveSearchService.php`, `OfferLookupService.php`, `TenderPortalService.php`, `app/Http/Controller/TenderPortalController.php`, `app/Views/tenders/portals/index.php` sowie `public/assets/admin/offer-create-livesearch.css`, `tender-portals.css` und `tender-portals.js`. Keine zusätzliche Migration. Der gemeinsame Service muss auch für den bestehenden Angebots-Suchendpunkt verfügbar sein. Bereits geöffnete Portalseiten nach Sicherung ungespeicherter Eingaben neu laden.

Abnahme: Firmenname, Kundennummer oder Ort suchen; Treffer zeigt Firmenname und Zusatzinformationen. Nach Auswahl erscheint die Auswahlkarte mit Link zum Kundenstamm und Entfernen-Aktion. Portal lässt sich nur mit ausgewählter Kunden-ID speichern. Regressionen: `customer_live_search_test.php`, `tender_portal_test.php`, `offer_lookup_new_structure_test.php` und `tender_portal_browser_test.js`. Die folgenden Angaben zum reinen Raster-Fix vom 11.09. sind durch dieses Paket erweitert.

## Ausschreibungsportale und Intermodal-Transportgrafik (11.09.2026)

Korrektur Kundenauswahl: `app/Views/tenders/portals/index.php` enthält den Raster-Fix gegen überlagerte Suchtreffer. Keine zusätzliche Migration und kein Asset-Update nötig. Bereits geöffnete Formulare nach Sicherung ungespeicherter Eingaben neu laden. Abnahme: Kunde suchen, Treffer mit der Maus auswählen, „Kunde ausgewählt.“ kontrollieren; ebenfalls mobil prüfen.

Vor Freigabe der Portalliste Migration `_database/migrations/318_tender_portals.sql` ausführen. Ohne Tabelle zeigt die Portalliste einen Migrationshinweis; das Dashboard bleibt funktionsfähig. Gemeinsam bereitstellen: `TenderPortalService`, `TenderPortalReminderService`, `TenderPortalController`, `TenderCredentialService`, neue Views unter `tenders/portals`, `tender-portals.js`, `app/Http/routes.php`, `SystemCronController`, `DashboardController`, Dashboard-/Ausschreibungs-Views, `app/Admin/Layout.php` und `UserNotificationPreferenceService`.

Seit der automatischen Portalübernahme zusätzlich `TenderWriteService` und `TenderRenderer` gemeinsam mit `TenderPortalService` ausliefern. Migration 318 bleibt Voraussetzung, keine neue Migration. Beim Speichern einer Ausschreibung mit Link wird ein fehlender Portalzugang einschließlich verschlüsselter Zugangsdaten ergänzt; bestehende Portale bleiben unverändert. Ohne Portaltabelle wird dieser Speichervorgang mit einem Hinweis auf Migration 318 vollständig zurückgerollt. Ausschreibungen ohne Link bleiben speicherbar. Kein Massenimport beim Deployment; vorhandene Ausschreibungen werden beim nächsten Speichern berücksichtigt. Regression: `php tests/tender_portal_registration_test.php`, `php tests/tender_category_write_test.php` und `php tests/tender_portal_test.php`.

Cron `/cron/tender-portal-reminders` alle 15 Minuten über den vorhandenen System-Cron-Schlüssel aufrufen (Bearer-Header oder `X-Cron-Key`, nicht im URL-Querystring). Der Endpunkt verweigert fehlende/falsche Schlüssel. Maximal 50 fällige Portale pro Aufruf; fehlende Migration wird im Ergebnis ausgewiesen. Die Webserver-Zeitzone ist für Fälligkeit und bestätigte Logins maßgeblich (Betrieb: Europe/Vienna). Versand setzt einen funktionierenden System-Mailtransport und einen aktiven zuständigen Benutzer mit E-Mail-Adresse voraus. Portal-Verantwortliche benötigen `tenders.view`, zur Bestätigung `tenders.edit`. Weitere Betriebsdetails unter `04-betrieb-und-backup.md`.

Für die Intermodal-Grafik gemeinsam bereitstellen: `IntermodalRenderer`, `IntermodalTransportDiagramRenderer`, `IntermodalDiagramAssetService`, `app/Views/intermodal/transport-diagram-pdf.php`, `app/Views/settings/intermodal-icons.php`, beide geänderten Design-/Intermodal-Einstellungsviews, `DesignSettingsController` sowie `public/assets/pdf/intermodal/truck.svg` und `train.svg`. Die gebündelten Dateien müssen im Deployment enthalten sein. Bestehende `branding_assets` werden verwendet; keine weitere Migration. Icon-Uploads liegen über den bestehenden Uploadweg in `storage/branding/destination-icons` und gehören in das Backup. Die Ansprechpartner-Aktion wird mit `app/Views/customer-contacts/index.php` ausgeliefert.

Relevante Tests: `tender_portal_test.php`, `tender_portal_reminder_test.php`, `customer_contact_create_button_test.php`, `intermodal_diagram_icons_test.php`, `intermodal_transport_diagram_test.php`, `intermodal_quick_entry_test.php`, `monolith_growth_guard_test.php` sowie die Playwright-Tests `tender_portal_browser_test.js`, `intermodal_diagram_settings_browser_test.js` und `intermodal_fixed_browser_test.js`. Das Prüfmuster `output/pdf/intermodal-transportablauf.pdf` enthält ausschließlich Beispieldaten. Keine produktive Bereitstellung in diesem Arbeitsschritt.

## Pflichtanrede bei Ansprechpartner-Anlage (11.09.2026)

Gemeinsam ausliefern: `app/Services/OfferCustomerContactCreateService.php`, `app/Views/offers/customer-contact-create.php`, `app/Views/customer-contacts/index.php` und `public/assets/admin/offer-contact-signature-parser.js` (Asset-Version 2). Die Anrede ist auch nach Signatur-/Texterkennung auszuwählen, wenn sie nicht erkannt wurde. Fehlende oder ungültige Anreden verhindern die Neuanlage; vorhandene Kontakte werden nicht nachträglich verändert. Keine Datenmigration oder neue Berechtigung erforderlich.

Prüfung: `php tests/offer_required_customer_contact_test.php` und `node tests/offer_customer_contact_browser_test.js` (Playwright/Chromium). Im Browser eine Signatur ohne Anrede übernehmen: Speichern muss bis zur Anredenauswahl blockiert sein; eine manuelle Auswahl bleibt bei erneuter Texterkennung ohne Anrede erhalten.

## Aktuell: Intermodal mit identischer FTL-Eingabemaske (11.09.2026)

Diese Vereinfachung ersetzt die nachfolgenden früheren Beschreibungen der Intermodal-Eingabemaske: vollständige gemeinsame FTL-Maske, zusätzlich Start-/Zielterminal pro Relation. Mehrere Relationen werden direkt im Baustein erfasst. Keine Karte, keine Verbindungsauswahl, kein Routing/Geocoding und keine Prüfung einer durchgehenden Bahnstrecke beim Eingeben oder Speichern. Es genügt, dass die beiden unterschiedlichen Terminals vorhanden und aktiv sind; bestehende archivierte Zuordnungen können beibehalten werden.

Gemeinsam bereitstellen: `app/Services/IntermodalQuickEntryService.php`, `IntermodalBlockService.php`, `IntermodalRenderer.php`, `SpotPriceRequestRenderer.php`, `app/Http/Controller/OfferController.php`, `app/Views/offers/block-edit.php`, `app/Views/intermodal/form.php`, `intermodal/terminal-fields.php` und `intermodal/terminals-pdf.php`. Die vorhandenen FTL-Normalisierungs-/PDF-Services einschließlich `IntermodalFtlService` bleiben erforderlich. Keine neue JavaScript-Datei: das Formular nutzt das vorhandene FTL-Skript. `intermodal-form.js` und die vorherigen eigenen FTL-Teilviews werden in diesem Ablauf nicht mehr eingebunden.

Bestandsdaten werden ohne Datenmigration zur FTL-Relation vorbelegt. Beim Speichern werden die Relationen und Terminal-Snapshots separat gespeichert; historische Streckenwerte bleiben für eine spätere Weiterarbeit erhalten. PDF/Text verwenden bei `entry_mode=ftl_terminals` nur FTL-Daten und die ausgewählten Terminals, auch wenn ältere Kartenwerte vorhanden sind. Kundenadressen werden bei Bedarf über die bestehende FTL-Auswahl geladen.

Prüfungen: `php tests/intermodal_quick_entry_test.php`, `php tests/intermodal_customer_addresses_test.php`, `php tests/spot_price_request_service_smoke_test.php`, `php tests/offer_freight_spot_service_test.php`, `php tests/monolith_growth_guard_test.php`, `node tests/intermodal_fixed_browser_test.js` und `node tests/offer_block_design_browser_test.js` (Playwright/Chromium). Keine produktive Bereitstellung oder Änderung produktiver Angebote durch diesen Arbeitsschritt.

## FTL intermodal (11.09.2026)

Ein Intermodal-Baustein entspricht einer FTL-Relation mit einem gespeicherten Bahnabschnitt. Anzahl, Trailer, Beladung, Optionen, Zeitraum und Positionspreis werden wie bei FTL erfasst. Zusätzliche Abhol- und Zustellstellen liegen jeweils vor bzw. nach dem Bahnabschnitt; maximal 20 zusätzliche Adressen je Seite. Für weitere eigenständige Relationen einen weiteren Intermodal-Baustein anlegen. Kundenadressübernahmen befüllen weiterhin die erste Adresse der jeweiligen Seite.

Gemeinsam bereitstellen: `IntermodalFtlService.php`, `IntermodalBlockService.php`, `IntermodalMapService.php`, `IntermodalRenderer.php`, `IntermodalOfferService.php`, `OfferBlockEditorRegistry.php` unter `app/Services/`, `app/Views/OfferFreightSpotRenderer.php`, die Views `intermodal/form.php`, `intermodal/ftl-fields.php`, `intermodal/additional-stop.php` und `public/assets/admin/intermodal-form.js` (Version 4). Die zuvor ergänzte `IntermodalConnectionSelectionService.php` gehört ebenfalls zur Bereitstellung. Keine Migration oder neue externe Quelle. Bestehende Angebotsfassungen werden erst beim regulären Speichern um die FTL-Werte erweitert; die gespeicherte Bahngeometrie bleibt erhalten, sofern keine neue Verbindung oder Aktualisierung gewählt wird.

Die PDF-Ausgabe nutzt den FTL-Renderer einschließlich Anzahl × Positionspreis. Einzelpreis und Gesamtpreis können unabhängig ausgeblendet werden. Straßenadressen werden beim Speichern verortet; fehlgeschlagene Verortung einer geänderten Adresse entfernt deren alte Kartenposition. Regression: `php tests/intermodal_ftl_test.php`, `php tests/intermodal_customer_addresses_test.php`, `php tests/offer_freight_spot_service_test.php`, `php tests/offer_freight_spot_pdf_dimensions_position_test.php`, `node tests/intermodal_fixed_browser_test.js`, `node tests/offer_block_design_browser_test.js` (Playwright/Chromium).

## Intermodal: Start- und Zielterminal statt zusätzlicher Verbindungsauswahl (11.09.2026)

`app/Services/IntermodalConnectionSelectionService.php`, `app/Services/IntermodalBlockService.php`, `app/Views/intermodal/form.php` und `public/assets/admin/intermodal-form.js` gemeinsam bereitstellen (JavaScript-Version 3). Keine Migration. Start und Ziel stammen aus verwendbaren Katalogverbindungen sowie der gespeicherten Angebotsfassung. Ein eindeutiges Paar wird lokal im Browser und erneut beim Speichern aufgelöst; bei mehreren Verläufen ist eine ausdrückliche Auswahl erforderlich. Bestehende Angebotsfassungen werden nicht unbemerkt aktualisiert.

Fehlt eine Verbindung, zunächst unter Einstellungen → Intermodal eine durchgehende, aktive Verbindung aus funktionalen/geprüften Abschnitten pflegen bzw. die vorhandene Sammelaktion ausführen. Im Angebotsformular findet keine externe Streckensuche und keine automatische Kataloganlage statt. Tests: `php tests/intermodal_fixed_connections_test.php`, `php tests/intermodal_customer_addresses_test.php`, `node tests/intermodal_fixed_browser_test.js` und `node tests/offer_block_design_browser_test.js` (Playwright/Chromium).

## Kundenadresse für Intermodal-Start und -Ziel (11.09.2026)

`app/Http/Controller/OfferController.php`, `app/Services/IntermodalRenderer.php`, `app/Views/offers/block-edit.php`, `app/Views/intermodal/form.php` und `public/assets/admin/intermodal-form.js` gemeinsam bereitstellen. Die View bindet JavaScript-Version 2 ein. Keine Migration. Die Auswahl nutzt die vorhandene Adressabfrage des Angebotskunden (maximal 60 Haupt-/Zusatzadressen); bei fehlenden Adressen im Kundenstamm bleiben die Übernahmebuttons deaktiviert. Manuelle Eingabe und externe Adresssuche stehen weiter zur Verfügung.

Start und Ziel getrennt auswählen und übernehmen, danach regulär speichern. Kundenstammdaten werden dadurch nicht geändert. Tests: `php tests/intermodal_customer_addresses_test.php`, `node tests/intermodal_fixed_browser_test.js`, `node tests/offer_block_design_browser_test.js` (Playwright/Chromium).

## Alle Bahnverbindungen aus Abschnitten (11.09.2026)

`app/Services/IntermodalConnectionGenerationService.php`, `app/Http/Controller/IntermodalSettingsController.php` und `app/Views/settings/intermodal.php` gemeinsam bereitstellen. Keine Migration, Cronänderung oder neue externe Quelle. Unter Einstellungen → Intermodal → Bahnverbindungen erstellt „Alle Bahnverbindungen erstellen“ alle aktuell verwendbaren gerichteten Folgen. Erneutes Ausführen ergänzt nur fehlende Folgen; manuell deaktivierte Verbindungen bleiben deaktiviert. Der Lauf benötigt die bestehende Berechtigung `offers.templates` und einen gültigen CSRF-Token.

Ergebnis zeigt neue/vorhandene Folgen, verwendbare/ausgeschlossene Abschnitte und Terminals mit nicht anschließenden Gleisen. Solche Übergänge erst im Abschnittskatalog fachlich korrigieren; die Automatik erzeugt keine Verbindungsgeraden. Das bestehende Limit von 30 Abschnitten je Verbindung bleibt bestehen. Bei mehr als 10.000 möglichen Verbindungen, 50.000 Suchschritten oder zehn Sekunden Planung erfolgt keine Teilanlage. MySQL benötigt `GET_LOCK`/`RELEASE_LOCK`; parallele Läufe werden abgewehrt, Schreibfehler rollen den kompletten Lauf zurück. Angebotsfassungen bleiben unverändert.

Tests: `php tests/intermodal_connection_generation_test.php`, `php tests/intermodal_fixed_connections_test.php`, `node tests/intermodal_fixed_browser_test.js` (Playwright/Chromium). Bereits vor Bereitstellung wurden am 11.09.2026 elf derzeit gültige Verbindungen über die bestehende Live-Maske gespeichert. Vier zusätzliche Folgen nach Poznań benötigen zunächst einen durchgehenden Anschluss der beiden Abschnitte in Wola.

## Layout der Angebotsbaustein-Bearbeitung (11.09.2026)

`app/Views/offers/block-edit.php`, `app/Views/intermodal/form.php`, `app/Views/settings/design-patterns.php` und `public/assets/design-system/wc-design-system.css` gemeinsam bereitstellen. Die zentrale CSS-Datei erhält automatisch eine Version über ihre Änderungszeit. Keine Migration oder Datenänderung. Nach Bereitstellung den Baustein-Editor neu laden; Navigation, einklappbare Zusatzbereiche, lange Feldlabels und Speicherfarben kontrollieren. Die fünf Speicheraktionen und alle fachlichen Felder behalten ihre Bedeutung.

Lokale Regressionen: `php tests/offer_block_edit_priority_layout_test.php`, `php tests/offer_block_edit_new_structure_test.php`, `node tests/offer_block_design_browser_test.js` und `node tests/intermodal_fixed_browser_test.js` (Playwright mit Chromium; optional `PLAYWRIGHT_CHROMIUM_EXECUTABLE`). Der neue Browsertest verwendet ausschließlich lokale Fixtures, prüft 1440/1024/768/390 px und fängt sämtliche Netzaufrufe einschließlich Formularübermittlung ab. Design-Raster und Muster sind in `_docs/grafik-und-designregeln.md` dokumentiert. Der globale Grafik-Scan meldet weiterhin bestehende Legacy-Risikosignale; diese Änderung ist keine repositoryweite Bereinigung.

## Schienennetz-Overlay in der Streckenvorschau

Keine Migration. View und `intermodal-settings.js?v=7` gemeinsam ausliefern. Die Streckenvorschau im Abschnitts-Editor legt das OpenRailwayMap-Netz (`standard`) über den Verlauf, damit dieser am tatsächlichen Gleis ermittelt und geprüft wird. Standard-URL `https://tiles.openrailwaymap.org/standard/{z}/{x}/{y}.png` – die Kacheln lädt der Browser des Bearbeiters. OpenRailwayMap gestattet die öffentlichen Kacheln nur für kleine, nicht kommerzielle Nutzung; für den regulären Betrieb einen eigenen Kachelserver aufsetzen und `intermodal_railway_overlay_url` in `offer_settings` darauf zeigen lassen. Leerer Wert schaltet das Overlay ab. Attribution wird in der Karte angezeigt. Kein Routing, kein Datenimport aus OpenRailwayMap.

## Automatische Abschnittsermittlung

**Werndorf–Batajnica:** `IntermodalMapService.php`, `app/data/intermodal-rail-lines.json` und `app/data/intermodal-werndorf-batajnica.sources.json` gemeinsam bereitstellen. Der Service erkennt bekannte Terminalanschlüsse direkt und filtert räumlich entfernte Vorlagen früh, damit der größere Katalog die Suche nicht ausbremst. Keine zusätzliche Migration oder Stammdatenänderung. Unter „Werndorf <> Batajnica“ **AUT * Werndorf → SRB * Batajnica** auswählen und „Strecke automatisch ermitteln“ ausführen. Beide Richtungen verwenden die lokale vollständige Vorlage mit 6.228 Gleispunkten. Nach fachlicher Kontrolle ausdrücklich speichern, gegebenenfalls als „Funktional“; der Netzvorschlag ist noch kein geprüfter betrieblicher Zuglauf. Bestehende Angebotsfassungen bei Bedarf ausdrücklich aktualisieren. Test: `php tests/intermodal_werndorf_batajnica_test.php`.

**Wola–Poznań:** `IntermodalMapService.php`, `app/data/intermodal-rail-lines.json` sowie `intermodal-wola-poznan.sources.json` und die aktualisierte `intermodal-wien-wola.sources.json` gemeinsam bereitstellen. Keine zusätzliche Migration. Die neue Vorlage berücksichtigt die vom Benutzer geänderten Positionen Wola `51.5792461,19.0074081` und Poznań `52.3707231,16.9818773`; Stammdaten werden nicht überschrieben. Wien–Wola wurde bis zum selben neuen Wola-Gleisknoten verlängert. Beide Abschnitte erneut automatisch ermitteln und nach Kontrolle speichern, damit die neue Gleisverbindung in Bahnverbindungen verwendet wird. Vorlagen mit `terminal_positions` behalten für diese exakten Positionen ihren gemeinsamen Gleisendpunkt; bei späteren Änderungen greift wieder die normale Projektion. Vorhandene Angebotsfassungen bewusst aktualisieren. Tests: `php tests/intermodal_wola_poznan_test.php`, `php tests/intermodal_wien_wola_test.php`, `php tests/intermodal_overpass_request_test.php`.

**Wiencont–Zduńska Wola:** Migration `317_intermodal_wiencont_current_position.sql` nach 316 ausführen; `app/data/intermodal-rail-lines.json` und `app/data/intermodal-wien-wola.sources.json` gemeinsam bereitstellen. Die im Live-Katalog beobachtete Kombination „aut_wiencont / AT / Hafenstraße 8/10 / 48.1369980,16.3687256“ wird gezielt auf die bestätigte Wiencont-Position `48.181337,16.467182` korrigiert. Migration 315 deckte dieses zweite falsche Koordinatenpaar nicht ab. Abweichende spätere Positionen oder andere Adressen bleiben erhalten. Betroffene Wiener Abschnitte werden ungeprüft und erhalten eine neue Revision; deshalb auch Wels–Wien erneut kontrollieren. Vorhandene Angebotsfassungen werden nicht verändert. Unter „Wien <> Wola“ die automatische Ermittlung erneut ausführen: Beide Richtungen verwenden die lokale vollständige Vorlage, auch bei gespeichertem Overpass-Fehler. Nach Kontrolle ausdrücklich speichern und gegebenenfalls „Funktional“ wählen. Tests: `php tests/intermodal_wiencont_current_migration_test.php` und `php tests/intermodal_wien_wola_test.php`.

**Duisburg–Wels:** Die korrigierte `app/data/intermodal-rail-lines.json` und `app/data/intermodal-duisburg-wels.sources.json` gemeinsam bereitstellen. Unter dem vorhandenen Abschnitt „Duisburg <> Wels“ mit **DEU * Duisburg → AUT * Wels** erneut „Strecke automatisch ermitteln“ wählen. Die Vorlage verwendet jetzt die Terminalgleise statt des Hauptbahnhofs als Anfang und ersetzt die drei großen Lücken ab Nürnberg. Beide Richtungen benötigen keinen Kartendienst; ein noch frischer Overpass-Fehlercache verhindert die lokale Ermittlung nicht. Verlauf kontrollieren, bei passender Geometrie mit Status „Funktional“ speichern. Eine Bestätigung des tatsächlich betriebenen Zuglaufs ist weiterhin die Voraussetzung für „Geprüft“. Bestehende Angebotsfassungen bei Bedarf ausdrücklich aktualisieren; keine Datenbankmigration oder Terminaländerung erforderlich. Test: `php tests/intermodal_duisburg_wels_test.php`.

Nach den Migrationen bis einschließlich 316 `IntermodalRouteProposalService.php` und `IntermodalCatalogRouteService.php` zusammen mit den aktualisierten Intermodal-Services, dem Settings-Controller, der View und `intermodal-settings.js?v=7` bereitstellen. Keine weitere Datenmigration nötig. PHP benötigt Schreibrechte auf `storage/generated/intermodal-maps/proposals` für den 24-Stunden-Erfolgscache, den 120-Sekunden-Fehlercache und nicht blockierende Anfragelocks. Unter Einstellungen → Intermodal „Strecke automatisch ermitteln“ testen: Originalterminal und angenäherte Gleisposition mit Koordinaten/Abstand vergleichen. Für Suche, Speicherung und Verwendung gilt dieselbe 3-km-Grenze. Neue Vorschläge bleiben ungeprüft; mit „Funktional“ sind sie bereits verwendbar. Vorhandene Angebote werden nicht automatisch aktualisiert. Alte Vorschlags-/Gleiscaches werden durch neue Schlüssel (`terminal-proposal-v2-real-rail` bzw. `continuous-rail-v7`) ausgeschlossen, damit früher ergänzte gerade Terminal-Zubringer nicht zurückkehren. Bereits gespeicherte Abschnitte mit solchen Zubringern ausdrücklich neu ermitteln und speichern; betroffene Angebotsfassungen bewusst aktualisieren.

## Intermodal-Bahn-Router (optional, standardmäßig aus)

Keine Migration. `intermodal_rail_router_url` ist ab Werk **leer**: der öffentliche Dienst `signal.eu.org` ist unzuverlässig erreichbar, daher wird der Streckenverlauf über das OpenStreetMap-/OpenRailwayMap-Schienennetz (Bahnnetz-Suche) ermittelt und über das Overlay geprüft. Ohne konfigurierten Router entfällt die Schaltfläche „Verlauf über Bahn-Router laden“; „Strecke automatisch ermitteln“ und die Netzsuche funktionieren normal. Wird ein zweites Verfahren gewünscht, in `offer_settings` `intermodal_rail_router_url` (und optional `intermodal_rail_router_profile`) auf eine **eigene** OSRM-Rail-/OpenRailRouting-Instanz setzen; dann muss ausgehendes HTTPS/cURL dorthin erreichbar sein. Test: `php tests/intermodal_rail_router_test.php`.

Die Ermittlung besitzt ein gemeinsames Budget von höchstens 10 Sekunden für externe Abfragen und Netzberechnung, im Browser 13 Sekunden mit Abbrechen-Funktion. HTTP-Antworten sind auf 8 MiB begrenzt, bei knappem PHP-Speicher weiter reduziert. Graph-Caps bleiben höchstens 40.000 Ways / 60.000 Knoten / 500.000 Suchschritte; verfügbare Speicherkapazität und verbleibende Zeit begrenzen sie zusätzlich. PHP-Speicher- und Laufzeitlimits werden nicht angehoben. Gespeicherte passende Abschnitte, physisch anschließende Ketten und vollständige Vorlagen benötigen keine externe Anfrage. Bei fehlenden Netzdaten oder nicht erreichbarem Dienst wird keine Ersatzgerade erzeugt. Für Strecken außerhalb dieser lokalen Daten hängt der erste neue Verlauf weiterhin von der Verfügbarkeit des konfigurierten Kartendienstes ab.

## Intermodal-Abschnittsstatus (Migration 316)

`316_intermodal_segment_status.sql` nach 314 und 315 ausführen, bevor die neuen Statusmasken bereitgestellt werden. Bisher geprüfte Abschnitte werden „Geprüft“, alle anderen „Ungeprüft“. „Funktional“ wird ausdrücklich im Abschnitt gewählt und erlaubt bereits die Verwendung in Angeboten. Wiederholtes Ausführen der Migration erhält zwischenzeitliche Entscheidungen. Die Anwendung benötigt die neue Spalte `status`; `is_verified` wird nur für bestehende Rückwärtsleser mitgeschrieben. Bei Code-Rollback bleiben funktionale Abschnitte im alten Code ungeprüft und für neue Angebote gesperrt. Tabellen und Angebots-Snapshots nicht zurücksetzen. Das Frontend-Asset ist `intermodal-settings.js?v=5`.

## Wiencont-Korrektur und Vorschlagssuche (Migration 315)

Nach Migration 314 die Datei `315_intermodal_wiencont_position.sql` ausführen. Sie korrigiert nur `aut_wiencont` mit dem bekannten falschen Koordinatenpaar 48.1331812 / 16.3681598 und Land AT. Neue Position laut Betreiber: 48.181337 / 16.467182. Betroffene Abschnitte verlieren ihre Freigabe; deren Revision steigt. Andere Terminals und bereits manuell korrigierte Positionen bleiben unverändert. PHP-Änderungen, `intermodal-rail-lines.json`, `intermodal-wels-wien.sources.json` und `intermodal-settings.js?v=3` gemeinsam ausliefern. Danach Wels–Wien und weitere betroffene Abschnitte neu prüfen; vorhandene Angebotsfassungen bei Bedarf ausdrücklich aktualisieren. Keine automatische Freigabe der OSM-Vorlage. Bei Code-Rollback die sachlich korrigierte Terminalposition beibehalten.

## Grundregel

Deployment besteht aus Code, Composer-Abhängigkeiten, Datenbankmigrationen, beschreibbaren Dateien und Konfiguration. Nur Dateien zu kopieren ist kein vollständiges Update.

## Empfohlener Ablauf

1. Releaseumfang und dieses Handbuch prüfen.
2. Erfolgreiches Backup erstellen und Wiederherstellungsweg kennen.
3. Wartungsfenster festlegen, wenn DDL oder große Datenmigrationen anstehen.
4. Code atomar oder über ein versioniertes Releaseverzeichnis deployen; `.env`, `.backup.env`, `storage/`, Importarchive und `rclone.conf` erhalten.
5. Composer anhand des Lockfiles installieren:

   ```bash
   composer install --no-dev --prefer-dist --optimize-autoloader
   ```

6. Migrationstatus und Dry Run:

   ```bash
   php tools/migrate.php status
   php tools/migrate.php migrate --dry-run
   php tools/migrate.php migrate
   php tools/migrate.php status --check
   ```

7. Syntax-/Regressionstests ausführen.
8. PHP-FPM/OPcache kontrolliert neu laden, wenn das Hosting alte Dateien cached.
9. Smoke-Tests durchführen.
10. Cronjobs, Mail, Microsoft-Verbindungen, öffentliche Links und Backupbericht beobachten.
11. Nach Migration `276_newsletter_system.sql` den minütlichen Newsletter-Queue-Cron einrichten und Stundenlimit unter `/admin/settings/newsletters` prüfen.
12. Nach Migration `277_newsletter_image_library.sql` einen Bild-Upload und den externen Abruf über `/newsletter/image?token=...` prüfen; `storage/newsletters/images/` muss für PHP beschreibbar sein.
13. Migration `278_newsletter_signature_block.sql` ausführen und anschließend die drei Absenderarten sowie den festen Signaturbaustein mit einer Testmail prüfen.
14. Migration `279_newsletter_scheduled_delivery.sql` ausführen. Danach eine Kampagne mit zukünftigem Termin einreihen und prüfen, dass der minütliche Queue-Cron sie erst ab diesem Zeitpunkt verarbeitet.
15. Migration `280_offer_company_signatures.sql` ausführen. Anschließend unter `/admin/settings/company-contact/` je anbietendem Unternehmen die Signaturdaten pflegen und eine Angebotsmail mit Firmenlogo, Website und Anschrift prüfen.
16. Migration `281_offer_company_legal_contact_data.sql` ausführen. Danach je Unternehmen allgemeine Telefonnummer, UID, Firmenbuchdaten, rechtliche Angaben und Zertifizierungen erfassen und die zugehörigen `{company.*}`-Variablen in einer Testmail prüfen.
17. Migration `282_newsletter_excel_custom_fields.sql` ausführen. Danach bestehende Excel-Empfängerlisten neu importieren und je eine Variable aus einer seltenen Quellspalte in Betreff, Textblock, Link, Vorschau, Testmail und Queue-Versand prüfen.
18. Migration `283_newsletter_excel_list_management.sql` ausführen. Danach eine Excel-Liste umbenennen, mit einer neuen Datei ersetzen und eine unbenutzte Testliste löschen. Eine von einer Kampagne verwendete Testliste muss beim Entfernen lediglich aus Übersicht und Neuauswahl verschwinden; Kampagne, Empfänger, Zustellungen und Personalisierungswerte müssen unverändert bleiben.
19. Migration `284_newsletter_queue_cancellation.sql` ausführen. Danach eine zukünftig geplante Kampagne abbrechen und prüfen, dass Kampagne und offene Zustellungen als „Abgebrochen“ erscheinen und der Queue-Cron sie nicht mehr verarbeitet. Zusätzlich einen Abbruch während eines Testlaufs prüfen; bereits versendete Zustellungen müssen protokolliert bleiben.
20. Migration `285_newsletter_queue_status_mail.sql` ausführen. Unter `/admin/settings/newsletters` den Empfänger `weconnect@wenzel-logistics.com` prüfen. Anschließend je eine abgeschlossene und abgebrochene Testkampagne kontrollieren: Es darf je Kampagne genau eine Statusmail eintreffen; bei einem simulierten Mailfehler muss der nächste Cron-Lauf erneut versuchen.
21. Migration `301_system_mail_footer_website.sql` ausführen. Danach unter `/admin/settings/mail` die Fußzeile prüfen; ein unveränderter historischer WeConnect-Hinweis wird zu `wenzel-logistics.com`, individuell gepflegte Inhalte bleiben bestehen.
22. Für WeMail `wemail.wenzel-logistics.com` im DNS und TLS-Zertifikat ergänzen und auf dasselbe `public/`-Verzeichnis wie WeConnect zeigen lassen. Im neuen VHost nur die Root-Anfrage `/` auf `/mail` umleiten; Anwendungs-, Asset- und OAuth-Pfade müssen unverändert erreichbar bleiben. Anschließend Login, Session-Cookie, Microsoft-Redirect-URI, persönliche sowie Shared Mailboxes und den Rücksprung zu WeConnect prüfen. Bis zur Freischaltung des Hosts ist WeMail unter `https://weconnect.wenzel-logistics.com/mail` nutzbar.
23. Migration `306_customer_form_price_lists_and_load_items.sql` ausführen. Danach bei einem Kunden aus einem Angebot eine Preislistenversion erzeugen, prüfen und aktivieren. Einen Anfrage- sowie Bestellzugang mit „Leistungen aus Preisliste“ testen und kontrollieren, dass gewählte Leistungen und mehrere Ladungspositionen im erzeugten Lead als Snapshot erscheinen. Bestehende Zugänge müssen weiterhin standardmäßig Zeitfenster verwenden.
24. Migration `307_load_equipment_categories.sql` ausführen. Danach unter `/admin/settings/package-sizes` mindestens ein Lademittel mehreren Kategorien zuordnen und im Seefracht-Baustein prüfen, dass ausschließlich aktive Einträge der Kategorie „Seefracht“ angeboten werden. Ein bestehendes Angebot mit einem inzwischen deaktivierten Lademittel muss seine gespeicherte Bezeichnung weiterhin anzeigen.

## Außendienst-Zuordnungen (07.09.2026)

`310_sales_assignment_requests.sql` weiterhin über den regulären Migrationslauf ausführen, sofern noch nicht angewendet. Die Anforderungstabelle wird weiter benötigt. Die darin historisch registrierte Rollenberechtigung `sales.assignments.edit` wird für Zuordnungsrechte nicht mehr ausgewertet; bestehende Migrationsdateien bleiben unverändert. Für die Korrektur auf explizite Benutzer ist keine weitere SQL-Migration nötig. Neue Services, Views, Routentabelle, Navigation und den verkleinerten Benutzer-Handler gemeinsam ausliefern.

Als Superadmin/Sysadmin unter **Benutzerverwaltung → Benutzer bearbeiten → Außendienst-Zuordnungen** die gewünschten aktiven Benutzer berechtigen. Bei einem davon zusätzlich **Änderungsanforderungen an diesen Benutzer senden** aktivieren. Die bisherige Superadmin-Auswahl wird nicht automatisch übernommen. Der neue Einstellwert `sales_assignment_access` enthält Benutzerliste und Empfänger gemeinsam. Systemmailversand muss eingerichtet sein. Ohne gültigen Empfänger bleiben Anforderungen mit Versandfehler zur Bearbeitung sichtbar.

Prüfen: Ein nicht ausdrücklich ausgewählter Superadmin/Sysadmin kann konfigurieren, aber keine Zuordnung ändern oder Anforderung entscheiden. Ein ausgewählter normaler Benutzer kann zuordnen/entscheiden, aber keine Konfiguration ändern. Normale Benutzerverwalter dürfen auch per manipuliertem POST keine Rechte vergeben. Kundenstandards werden weiterhin auf neue Angebote, Kopien und Versionen übernommen. Benutzer sperren oder aus der Auswahl entfernen und den sofortigen Zugriffsentzug prüfen. Empfängerwechsel sowie Freigabe/Ablehnung mit kontrollierten Testdaten prüfen.

Die lokale Regression verwendet isolierte SQLite-Datenbanken und kontrollierte Mailadapter; Live-MySQL, echter Mailversand und Deployment wurden dabei nicht ausgeführt.

## Migrationen

SQL-Dateien unter `_database/migrations/` werden lexikografisch nach vollständigem Dateinamen ausgeführt. Bereits angewendete Dateien niemals ändern, löschen oder umbenennen. Für jede Änderung eine neue, eindeutig benannte Migration erstellen.

Der Runner:

- verwendet `schema_migrations` mit SHA-256-Checksummen
- sperrt parallele Läufe per MySQL Advisory Lock
- bricht beim ersten Fehler ab
- markiert nur vollständig erfolgreiche Dateien

MySQL-/MariaDB-DDL erzeugt oft implizite Commits. Nach einem Fehler kann ein Teil der Datei bereits angewendet sein. Nicht blind erneut starten: Schema prüfen, Ursache verstehen und fachlich sichere Reparaturmigration erstellen.

`baseline --yes` ist nur für die einmalige Übernahme einer nachweislich vollständig migrierten Altinstallation gedacht. Es führt kein SQL aus und darf nicht verwendet werden, um unbekannte Lücken zu überspringen.

Die aktuellen Mehrfirmenänderungen liegen in:

- `273_offer_companies.sql`
- `274_customer_document_companies.sql`

## Tests

Schnelle Grundprüfungen:

```bash
composer check
php -l public/index.php
php tests/monolith_growth_guard_test.php
php tests/system_compatibility_check_test.php
php tests/migration_runner_test.php
php tests/customer_document_tool_test.php
php tests/offer_companies_test.php
```

Weitere betroffene PHP-Tests direkt mit `php tests/<datei>.php` ausführen. Viele Tests prüfen Strukturinvarianten ohne separate Testdatenbank. Für Browserabläufe stehen Playwright-Tests zur Verfügung:

```bash
npm ci
npx playwright test
```

Node/Playwright ist Entwicklungs-/Abnahmeinfrastruktur, keine Produktionsabhängigkeit.

## Smoke-Test nach Deployment

- Login lokal und optional mit Microsoft
- Dashboard und Kundenliste
- Lead öffnen, Verantwortlichenfilter, Kalenderstatus
- Angebot öffnen/erstellen, PDF erzeugen, Testversand
- Firma und Briefpapier eines Angebots prüfen; Intermodal-Mischung muss blockiert werden
- Ausschreibungsliste und Kundenbezug
- Systembrief mit korrektem Absendeunternehmen als PDF erzeugen
- Dokument-/Angebotslisten nach Unternehmen filtern
- Upload und geschützter Download
- Umsatz-/Importstatus ohne Importzwang öffnen
- `/admin/system/compatibility`
- Cronstatus und Testmail

## Rollback

Code-Rollback und Datenbank-Rollback sind getrennt. SQL-Migrationen besitzen nicht automatisch Down-Migrationen. Vor einem Release mit Schemaänderung:

- vollständiges Backup sicherstellen
- Vorwärtskompatibilität des alten Codes prüfen
- bei destruktiven Änderungen expliziten Rückweg planen
- keine Rücksetzung mit `git reset --hard` auf produktiven, ungesicherten Dateien

Bei fehlgeschlagenem Deployment zuerst Schreibverkehr begrenzen, Fehler dokumentieren und entscheiden, ob Vorwärtsreparatur oder vollständige Wiederherstellung sicherer ist.

## Dokumentationspflicht bei Änderungen

Jeder betriebsrelevante Change aktualisiert im selben Commit/Arbeitspaket:

- betroffenes Kapitel in `_manual/`
- `_manual/CHANGELOG.md`
- bei neuen externen URLs zusätzlich `_docs/externe-quellen.md`
- bei Sicherheitsauswirkungen zusätzlich `_docs/security-risiken.md`
- bei neuen Cronjobs die Tabelle in `04-betrieb-und-backup.md`
- bei neuen `.env`-Schlüsseln `_manual/env.example`


Für die angebotsweite Ansprechpartner-PDF-Steuerung Migration `312_offer_contact_pdf_roles.sql` ausführen und `OfferContactPdfService`, Formular-/Kontaktbaustein-Views, Daten-/Speicherdienste, PDF-Auswahl sowie Klonservice gemeinsam ausliefern. Die Spalte `offers.contact_pdf_roles_json` ist nullable; bestehende Angebote bleiben bis zur ersten Speicherung in der bisherigen Ausgabelogik. Nach dem Deployment ein Altangebot öffnen, gespeicherte Schalter vergleichen, eine Rolle deaktivieren, speichern und PDF sowie eine neue Angebotsversion prüfen. Bei automatischer Schemaergänzung beim ersten Speichern sind ALTER-Rechte nötig.


### Angebotsbezogener Auftragsmail-Ersatztext (Migration 313)

`_database/migrations/313_offer_booking_fallback_text.sql` vor Veröffentlichung ausführen. Sie ergänzt wiederholbar die nullable TEXT-Spalte `offers.booking_fallback_text`; bestehende Angebote erhalten ohne Datenumschreibung den Standardtext. Alternativ kann der benannte Service die Spalte beim ersten Speichern ergänzen, wofür der Datenbankbenutzer ALTER-Rechte benötigt. Für den geregelten Betrieb Migration vorab ausführen. Service, Formular-/PDF-Views, Formulardaten-/Speicherintegration und Kopierdienst gemeinsam ausliefern. Kein Cronjob erforderlich.

### Feste Intermodal-Verbindungen (Migration 314)

1. `314_intermodal_fixed_connections.sql` ausführen; bestehende Angebotsdaten werden nicht geändert.
2. Intermodal-Controller/-Services/-Views und die Frontend-Assets gemeinsam bereitstellen.
3. Unter Einstellungen → Intermodal eine Strecke prüfen und eine Verbindung daraus anlegen. Ungeprüfte Netzvorschläge werden nicht automatisch freigegeben.
4. In einem Testangebot die Verbindung auswählen, Zwischenhalte und Kartenlinien prüfen. „Karte im PDF anzeigen“ aus- und wieder einschalten; Stationen müssen in beiden Fällen erhalten bleiben. Eine spätere Katalogänderung darf das gespeicherte Angebot erst nach ausdrücklichem Aktualisieren verändern.

Rollback: Die beiden zusätzlichen Katalogtabellen und gespeicherte JSON-Daten nicht löschen. Vorherigen Anwendungscode ausrollen; die neuen Katalogdaten bleiben für eine erneute Bereitstellung erhalten.

## Rollout Lead-Benachrichtigungen (Migration 329)

Vor Aktivierung des geänderten Codes `329_lead_notification_queue.sql` ausführen und den minütlichen Cron `public/cron/lead-notifications/index.php` mit System-Cron-Schlüssel einrichten (Details im Betriebshandbuch). Danach eine Lead-Änderung speichern, nach fünf Minuten Ruhe den Versand und das Lead-Mailprotokoll prüfen. Ein erneutes Speichern ohne Änderung darf keine Queue-Zeile anlegen oder deren `due_at` verschieben. Bei Rollback zuerst die Queue kontrolliert abarbeiten; die Tabelle nicht löschen, solange Einträge ausstehen.

## Rollout frei konfigurierbare UID-Prüfpläne (Migration 330)

`330_monthly_vat_country_scopes.sql` vor dem neuen Code ausführen. Bestehende Prüfläufe behalten mit NULL-Planfeldern ihren bisherigen Länderumfang und ihre bisherige Empfängerlogik. Vor dem nächsten Nachtlauf die neuen Prüfpläne unter `/admin/settings/monthly-vat-check` prüfen und speichern: Vorbelegt sind Österreich, Deutschland und Rest EU mit dem bisherigen Prüftag und den bisherigen Empfängern. Weitere Länderpläne (z. B. Italien) samt individuellen Empfängern ergänzen. Der bestehende UID-Cron und System-Cron-Schlüssel bleiben bestehen. Der Betrieb ist in `04-betrieb-und-backup.md` beschrieben.

Bei einem Rollback laufende neue Planprüfungen zuerst abschließen oder deren Hintergrundverarbeitung stoppen: Eine ältere Codeversion kennt deren Länderbegrenzung nicht. Plan-/Laufsnapshot-Spalten sowie die gespeicherten Prüfpläne nicht löschen. Nach Auslieferung Rest-EU-Länder, einen manuellen Planstart und die richtige Empfängerzuordnung kontrollieren; keine echte Massenprüfung allein zur Deploymentkontrolle starten.

### Verkaufschance: Kennzeichnung und Abschlusswahrscheinlichkeit

Migration `_database/migrations/334_lead_sales_opportunity.sql` nach Migration 321 und vor Bereitstellung der aktualisierten Verkaufschance-Views und des `LeadSalesPotentialService` ausführen. Sie ergänzt `is_sales_opportunity` (Standard 0) und `closing_probability` (nullable). Bestehende Leads bleiben unmarkiert und ohne Wahrscheinlichkeit. Der Bereich wird erst bei vollständigem Schema angeboten. Bereits geöffnete alte Formulare bewahren die neuen Werte. Die Kennzeichnung und Wahrscheinlichkeit werden unabhängig vom Umsatz gespeichert; es erfolgt keine automatische Gewichtung. Zum Entfernen Kennzeichnung abwählen bzw. „Nicht angegeben“ wählen. Bestehende Berechtigungen und Audit-Protokolle gelten weiterhin.

### Umsatzmodul: Fehler `RevenueRenderer::flash()` (21.09.2026)

Für die Korrektur `app/Views/RevenueRenderer.php`, `app/Http/Controller/RevenueController.php` und die angepassten Views unter `app/Views/revenue/` gemeinsam bereitstellen. Keine Datenbankmigration erforderlich. Danach `/admin/revenue` und die Zuordnungsansicht mit passenden Rechten prüfen; Speicher-/Fehlermeldungen sollen nur beim ersten Aufruf nach der Aktion erscheinen. Lokale Regressionen: `php tests/revenue_navigation_renderer_test.php` und `php tests/revenue_module_decomposition_test.php`.

### Mehrfach-Auftragsnummern (21.09.2026)

Migration `337_offer_external_order_numbers.sql` vor Freigabe der Mehrfacherfassung ausführen; sie ergänzt eine nullable LONGTEXT-Spalte und verändert keine vorhandenen Nummern. Service `OfferExternalOrderService`, Controlleränderung, Schutz in `OfferOperationalDataService`, View `offers/external-orders.php`, Einbindung in `offers/show.php` und `offer-external-orders.css` gemeinsam bereitstellen. Ohne Migration bleiben vorhandene Nummern sichtbar; Hinzufügen/Entfernen wird erst nach dem Update angeboten.

Abnahme: vorhandene Shipping.net-Nummer, zusätzliche Translogica-Nummer, gezieltes Entfernen, Leseberechtigung und gesperrtes Angebot prüfen. Die vollständige Liste liegt nur in der neuen JSON-Spalte; bei Rückkehr zum alten Programmstand ist lediglich die erste Shipping.net-Nummer im bisherigen Feld sichtbar. Die neue Spalte beim Rollback erhalten. Tests: `offer_external_orders_test.php`, `offer_external_orders_mariadb_test.php`, `offer_external_orders_browser_test.js` und `offer_operational_data_test.php` unter `tests/`.

### Ausschreibungs-Umsatzplanung (22.09.2026)

Migrationen `338_tender_sales_potential.sql` und `339_tender_sales_potential_permission.sql` ausführen. 338 ergänzt `expected_revenue` (DECIMAL(15,2), nullable), `expected_revenue_period` (Standard `year`) und `closing_probability` (nullable) an `tenders`. 339 ergänzt das gesonderte Planungsrecht, die Zusatzrolle und deren Zuordnung wie in Handbuch 27 beschrieben. Bestandsausschreibungen erhalten keine geschätzten Werte. Ohne Spaltenmigration bleiben Planungsfelder ausgeblendet; normale Ausschreibungsformulare ohne Planungsmarker funktionieren weiter.

Gemeinsam bereitstellen: `SalesPotentialValues`, Anpassung in `OfferSalesPotentialService`, neuer `TenderSalesPotentialService` und Controller, deklarative Routen, Ausschreibungs-Schreib-/Seitendienste, Renderer und Views unter `tenders/`. Die neue gemeinsame Werteklasse wird auch von Angeboten benötigt. Nach Deployment Berechtigungen mit einem lesenden und einem schreibenden Benutzer, Anlage/Bearbeitung, separate Planung bei Status „Gewonnen“ und Live-Suche prüfen. Regressionen: `tender_sales_potential_test.php`, `tender_sales_potential_browser_test.js`, `tender_list_browser_test.js`, `offer_sales_potential_test.php`, `offer_sales_potential_locked_test.php`. Beim Programmrollback die neuen Spalten zur Erhaltung der Planungsdaten belassen.


## Submenüs in Seitenbreite (22.09.2026)

Gemeinsam bereitstellen: `app/Admin/Layout.php`, `app/Http/routes.php`, `RecentNavigationController`, `RecentNavigationService`, `RecentNavigationRenderer` sowie `public/assets/admin/navigation-panel.css` und `.js`. Der Verlauf verwendet den vorhandenen `WorkspaceEntityService` mit dessen Benutzer-/Mandantenfiltern. Die Asset-Versionierung erfolgt automatisch über die Änderungszeit. Keine Migration und keine neuen Konfigurationswerte erforderlich.

Die Breite wird am aktuellen `main.w-container` einschließlich dessen Innenabständen gemessen; ohne Hauptcontainer dient der Headercontainer als Bezug. Größenänderungen, Scrollen und Öffnen eines Menüs aktualisieren die Position. Lange Menüs scrollen vertikal innerhalb der verfügbaren Bildschirmhöhe. Das mobile Seitenmenü bleibt erhalten.

„Zuletzt verwendet“ bedeutet hier: in dieser Anmeldung aufgerufene Unternehmensansicht/-bearbeitung, Ansprechpartnerbearbeitung oder direkt geöffneter Ansprechpartner im Kundenakt. Je Kategorie werden drei unterschiedliche IDs gespeichert. Die PHP-Sitzung hält maximal zwölf Benutzer-/Mandantenbereiche; Namen und Kontaktdaten werden nicht im Verlauf gespeichert. Nach Sitzungsende startet der Verlauf leer. Berechtigungen und aktuelle Mandantenzuordnung werden bei jeder Abfrage erneut geprüft. Ein anderer Mandant erhält seine eigene Liste; veraltete offene Tabs erhalten eine Aufforderung zum Neuladen. Bei Ausfall des Verlaufs bleiben die fachlichen Menülinks benutzbar.

Prüfen: Hauptmenüs bei breiter und begrenzter Seitenbreite öffnen, Fenster verkleinern, mobile Navigation verwenden; vier Unternehmen nacheinander und eines erneut öffnen, anschließend drei Ansprechpartner. Der letzte Aufruf steht oben, Doppelungen entfallen. Nach Rechteentzug oder Archivierung darf kein betroffener Verlaufseintrag mehr erscheinen. Tests: `php tests/recent_navigation_test.php`, `php tests/recent_navigation_controller_test.php`, `node tests/navigation_panel_browser_test.js` und bestehende Submenü-/Zugriffsfiltertests. Die Browsertests verwenden synthetische Daten und lokale Assets.


### Leads: Import und aktuelle Einträge (22.09.2026)

Das Leads-Submenü verwendet drei Spalten: direkte Navigation, Dokumente und Importlinks ohne eigene Zwischenüberschrift, „Aktuelle Leads“ ohne erklärenden Untertext. Die rechte Spalte zeigt maximal drei offene Leads, sortiert nach `updated_at DESC, id DESC`, im erlaubten Benutzer-/Mandantenumfang. Sie wird beim Öffnen über `GET /admin/navigation/leads` geladen. Der Endpunkt erfordert `customers.view` und einen aktuellen Arbeitsbereich; abgeschlossene, stornierte oder gelöschte Leads sowie individuell geschlossene Statuswerte werden ausgeschlossen. Ein leerer Bestand und Ladefehler erscheinen als Text, ohne die Menülinks zu blockieren. Dies ist eine aktuelle Liste und kein persönlicher Aufrufverlauf.

Zusätzlich zu Layout, Routen, Navigationsrenderer/-controller und beiden Navigation-Assets den erweiterten `WorkspaceEntityService` gemeinsam bereitstellen. Dessen übrige Such-/Schreibtischabfragen behalten ihre bisherige Auswahl. Keine Migration. Tests: `navigation_panel_browser_test.js`, `submenu_navigation_test.php`, `recent_navigation_controller_test.php`, `router_declarative_permissions_test.php` und `workspace_mariadb_test.php`.


### Schnellsuche nach Art und Ausrichtung des Schreibtischs (22.09.2026)

`app/Views/workspace/shell.php`, `public/assets/admin/workspace.css`, `.js` und `WorkspaceController` gemeinsam ausliefern. Die Filter Alle/Kunden/Kontakte/Leads/Angebote/Ausschreibungen begrenzen die serverseitige Suche auf die gewählte Art. Der optionale Suchparameter `type` erlaubt ausschließlich `all`, `customer`, `contact`, `lead`, `offer`, `tender`. Ohne Parameter bleibt die bisherige Gesamtsuche erhalten. Rechte und Mandantenkontext werden unverändert geprüft. Der Filter bleibt beim Schließen und erneuten Öffnen auf derselben Seite bestehen.

Die Schnellsuche ist oben im Viewport verankert. Eine lange Ergebnisliste scrollt innerhalb des Fensters, während Suchfeld und Filter ihre Position behalten. Der Schreibtisch folgt initial der Oberkante des Seitenheaders; beim Scrollen wird seine Oberkante auf den sichtbaren Bereich unterhalb der Hauptnavigation begrenzt. Die Position wird nach Größenänderungen aktualisiert. Keine Migration. Browserprüfung auf 1920, 1440 und 390 Pixel Breite sowie bestehende Schreibtischtests ausführen.


### Einheitliche Kopfzeilen für Kunden, Leads und Tools (22.09.2026)

`app/Admin/Layout.php` und `public/assets/admin/navigation-panel.css` gemeinsam bereitstellen. Kunden, Leads und Tools besitzen eine eigene Titelzeile über die volle Breite; ihre Inhalte beginnen darunter. Tools verteilt die berechtigten Menüeinträge in bisheriger Reihenfolge auf drei Spalten. MSSQL-Firmenkontrolle ist aus Desktop- und Mobilnavigation entfernt; Zugriff und Implementierung der bestehenden Fachroute wurden nicht geändert. Keine Migration. `submenu_navigation_test.php` und `navigation_panel_browser_test.js` prüfen Anordnung, Berechtigungen und Menübreite.


## Globaler Accordionstandard

Seit 28.09.2026 gilt der vorhandene `wc-accordion`-Stil mit hinterlegtem Kopf, fachlichem Icon und Chevron verbindlich für neue und beauftragt überarbeitete Inhaltsbereiche. Referenz: `/system/settings/design-system#akkordeon`; Regeln: `_docs/grafik-und-designregeln.md`, Abschnitt „Akkordeons“. Die Darstellung kommt zentral aus `public/assets/design-system/wc-design-system.css`. Es gibt dafür keinen zusätzlichen Administrationsschalter und keine Datenmigration. Bestehende Seiten werden bei Überarbeitungen angepasst; Öffnungszustände, Sprungziele und fachliche Bedienabläufe bleiben erhalten. Tag-Picker und andere Auswahlelemente sind keine Inhaltsakkordeons.

Die präzisierte Katalogvorgabe wird mit `app/Views/settings/design-system.php` ausgeliefert. Bei künftigen Übernahmen Desktop-/Mobilansicht, Maus-/Tastaturbedienung, Sprungziele und gegebenenfalls Formularvalidierung prüfen. Die Ansprechpartnerseite dient als Anwendungsreferenz; `tests/contact_settings_accordion_browser_test.js` prüft dort die gemeinsame Komponente.

## Mehrere Abteilungen für Disposition und Innendienst (Migration 352)

Vor der Bereitstellung die reguläre Datenbanksicherung erstellen und `352_contact_department_roles.sql` über den bestehenden Migrationsablauf ausführen. Sie legt `wenzel_contact_department_roles` an und ergänzt `offer_contact_assignments.department_id`. Bestehende Angebotszuordnungen für Disposition und Innendienst übernehmen ihre bisherige Stammabteilung; bereits gespeicherte Angebotsabteilungen werden bei erneuter Ausführung nicht überschrieben. Zusätzliche Zuständigkeiten werden nicht automatisch geraten. Keine neuen Secrets, externen Dienste oder Cronjobs.

Unter **Einstellungen → Ansprechpartner → Ansprechpartner bearbeiten** bleibt die bisherige Abteilung als **Hauptabteilung** erhalten. Im Abschnitt **Weitere Abteilungen für Disposition & Innendienst** lassen sich zusätzliche Abteilungen getrennt je Rolle markieren. Die Rolle selbst wird weiterhin über das Rollenfeld bzw. das Innendienst-Kennzeichen vergeben; eine Abteilungszuordnung erteilt keine Rolle. Bereichsleitungen werden weiterhin unter **Verantwortlichkeiten** gepflegt. Dort zeigt die Übersicht auch die zusätzlichen Disponenten- und Innendienstzuordnungen an.

In den Angebotsgrunddaten wird bei Disposition und Innendienst die **Abteilung im Angebot** ausgewählt. Eine einzelne zulässige Abteilung wird vorausgewählt; bei mehreren ist eine Auswahl erforderlich. Bestehende Angebote behalten ihre gespeicherte Abteilung, auch wenn sich die Hauptabteilung oder zusätzliche Zuständigkeiten später ändern. Neu gewählte Abteilungen müssen aktuell zur Person und Rolle gehören. Bereichsleitung und Auftragsmail folgen ausschließlich der gewählten Disponentenabteilung. Die Innendienstabteilung steuert die zugehörige Kontaktdarstellung, nicht die Bereichsleitung. Eine zusätzliche Abteilung ohne Bereichszuordnung übernimmt keinen fremden Stamm-Bereich.

Alle beteiligten Services, Kontakt-Views, `offers/contact/internal-choices.php`, `offers/contact/department-choice.php` und `public/assets/admin/offer-contact-departments.js` gemeinsam bereitstellen. Der mandantenbezogene PDF-Stand erfasst die gewählte Abteilung getrennt je Kontaktrolle; bestehende Mandantenberechtigungen und Empfängerprüfungen bleiben verbindlich. Ohne Migration bleiben die bisherigen Kontaktzuordnungen verwendbar, die zusätzlichen Abteilungsfelder sind nicht verfügbar. Ein Code-Rollback auf eine ältere Version würde die gespeicherte Angebotsabteilung nicht berücksichtigen; nach produktiver Nutzung daher gemeinsam mit der Datenbank bewerten.

Regressionen: `php tests/contact_department_assignments_test.php`, `php tests/contact_department_migration_mariadb_test.php` (eigene wegwerfbare Datenbank in der markierten lokalen synthetischen MariaDB-Instanz), `node tests/contact_departments_browser_test.js` (abgefangene lokale Seiten, Desktop/Mobil), sowie die bestehenden Angebotskontakt-, Verantwortlichkeits- und PDF-Tests. Keine produktive Bereitstellung durch diese Änderung.

## Cache der mobilen Angebotsdarstellung

Die Angebotsview versieht `mobile-entity-lists.css` mit den ersten 16 Zeichen des SHA-256-Dateihashes als Versionsparameter. Geänderte Dateiinhalte erzeugen dadurch eine neue URL, auch wenn beim Upload Dateizeitstempel erhalten bleiben. View und Stylesheet gemeinsam bereitstellen, das Stylesheet möglichst zuerst. Der Inhaltshash verhindert die Wiederverwendung alter Cloudflare- und Browsercache-Einträge unter einer festen Versionsnummer.

Am 28.09.2026 lieferte die bisherige URL mit `?v=15` einen alten Cloudflare-Cachetreffer (`max-age=14400`), während dieselbe Datei mit einem zusätzlichen Prüfparameter exakt dem aktuellen lokalen Inhalt entsprach. Ein erfolgreicher Upload allein invalidiert solche vorhandenen Cache-Einträge nicht. Die Paginierung aus `wc-design-system.css` war zu diesem Zeitpunkt bereits live korrekt.

## Historische Angebots-Frachtstände prüfen und übernehmen

Mit dem Code gemeinsam `app/Services/OfferFreightSnapshotRecoveryService.php`, `app/Services/OfferFreightMatrixService.php`, `app/Tenancy/TenantOfferPdfLegacyContent.php`, `app/Http/Controller/OfferFreightSnapshotRecoveryController.php`, `app/Views/system/offer-freight-snapshot-recovery.php`, die deklarative Route und `tools/recover-offer-freight-snapshots.php` bereitstellen. Es gibt keine neue Migration und keinen automatischen Datenlauf.

Vor jeder Änderung eine konsistente Datenbanksicherung erstellen. Danach zuerst ausschließlich prüfen:

```bash
php tools/recover-offer-freight-snapshots.php --json
php tools/recover-offer-freight-snapshots.php --offer=123 --json
```

Für die über `tools/local-test/web.sh` bereitgestellte synthetische lokale Webdatenbank verwendet der normale `.env`-Zugang nicht den absichtlich separaten MariaDB-Socket. Dafür ausdrücklich ausführen:

```bash
php tools/recover-offer-freight-snapshots.php --local-test --json
```

`--local-test` akzeptiert ausschließlich die eigentümergeprüften Laufzeitverzeichnisse mit beiden Synthetic-only-Markierungen, gleicht Datenbank und Benutzer mit `ready.json` ab und verifiziert Socketbetrieb, Datenverzeichnis sowie deaktivierten Event-Scheduler. Der Modus kann nicht mit `--remote` kombiniert werden.

Wenn auf dem Produktivhost kein PHP-CLI installiert ist, als Sysadmin die bereitgestellte Seite `/system/system/offer-freight-snapshot-check` öffnen. Die Seite verwendet die Produktivverbindung der laufenden Anwendung. **Prüfung starten** ohne Angebots-ID entspricht dem lesenden Gesamtlauf; mit Angebots-ID wird nur dieses Angebot geprüft. Die Route akzeptiert ausschließlich GET, führt intern immer `run(false, ...)` aus und bietet keine Reparaturfunktion. Sie zeigt höchstens die ersten 500 Einzelbefunde, während die Summen den vollständigen Lauf wiedergeben. Browserausgaben enthalten keine Kundenbezeichnungen, Preise oder Angebotsinhalte. Für einen späteren Schreiblauf bleibt eine gesicherte PHP-CLI-Umgebung mit ausdrücklicher Bestätigung erforderlich; die Browserseite darf dafür nicht erweitert oder umgangen werden.

Sysadmins finden die Seite zusätzlich unter **Einstellungen → System → Angebots-Frachtprüfung**. Der Eintrag stammt aus dem gemeinsamen Einstellungs-Navigationskatalog und erscheint deshalb übereinstimmend in Übersicht, Desktop-Menü und Mobilmenü. Die Prüfseite wird ausdrücklich als Einstellungsdetail behandelt und zeigt den gemeinsamen Rückweg **Zurück zu den Einstellungen**. `app/Admin/SettingsNavigationCatalog.php` und `app/Admin/SettingsNavigation.php` gemeinsam mit der Prüfseite bereitstellen. Für Benutzer ohne Sysadmin-Recht wird der Eintrag ausgefiltert; die Zielseite prüft den Sysadmin-Zugriff unabhängig davon erneut.

Der Prüflauf verwendet eine `REPEATABLE READ, READ ONLY`-Transaktion. Er gibt keine Kundenbezeichnungen oder Preise aus, sondern Zählwerte, Angebots-/Baustein-/Matrix-/Zeilen-IDs und Fehlercodes. Exitcode `0` bedeutet, dass kein manueller Prüfpunkt verbleibt; `2` bedeutet fachlich zu prüfende Fälle; `1` bezeichnet einen technischen Fehler. Insbesondere `missing_block_assignment`, `missing_saved_zone`, `saved_price_mismatch`, `ambiguous_matrix_row` und `foreign_matrix_tenant` nicht automatisch korrigieren.

Die Matrixprüfung klassifiziert Angebotsbausteine zusammen mit ihrer verknüpften Katalogkonfiguration. Ein manueller LTL/FTL- beziehungsweise `freight_spot`-Editor besitzt bewusst keinen Tarif-/Zonenmatrixstand und darf keinen Befund `missing_matrix_snapshot` erzeugen. Beim Bereitstellen dieser Korrektur `app/Services/OfferFreightSnapshotRecoveryService.php` mit ausliefern; es ist keine Migration und keine Datenbereinigung erforderlich.

Nach fachlicher Prüfung den exakten Lauf bewusst starten:

```bash
php tools/recover-offer-freight-snapshots.php --apply --confirm=RECOVER_SAVED_OFFER_SNAPSHOTS --json
```

Der Schreiblauf setzt nur fehlende Matrix-Mandanten aus `offers.tenant_id`, verbindet preisgleiche vorhandene Zellen oder legt aus gespeicherten Angebotswerten eindeutig ableitbare Matrixzeilen/-zellen an. Er liest keine `freight_tariff_*`-Stammtabellen und überschreibt keine Preise. Danach denselben Prüflauf erneut ausführen und das JSON-Ergebnis zur Bereitstellungsdokumentation ablegen. Der Lauf ist idempotent; bereits vollständige Zeilen werden nur gezählt.

Für einen Rückbau die Datenbanksicherung verwenden. Eine pauschale Gegenabfrage ist nicht vorgesehen, weil vorher vorhandene und neu ergänzte Matrixzeilen fachlich nicht allein anhand ihrer Zeitstempel sicher unterschieden werden dürfen. Produktivzugriff über getrennte Remote-Variablen ist mit `--remote` möglich; Zugangsdaten gehören ausschließlich in die bestehende geschützte Umgebungskonfiguration.

## Angebots-Mandantenzuordnung vor der Frachtstand-Prüfung (Migration 355)

Die Produktivprüfung vom 28.09.2026 hat 584 Angebote und 65 gespeicherte Frachtmatrizen ergeben. Alle Matrizen verweisen auf vorhandene Angebote, keine ID beziehungsweise Angebots-ID ist kleiner oder gleich null, und der primäre Mandant `wenzel` ist genau einmal mit ID 1 vorhanden. `offers.tenant_id` fehlt; deshalb beendet der Frachtstand-Prüflauf jetzt vor Transaktionsbeginn mit einem Hinweis auf `355_offer_tenant_ownership.sql`. Es werden dabei keine Daten geändert.

Migration `355_offer_tenant_ownership.sql` ergänzt die verpflichtende Angebotszuordnung, ordnet den vorhandenen Bestand Wenzel zu und übernimmt den Angebotsmandanten in die Frachtmatrizen. Unternehmen, Ansprechpartner, Adressen und ihre Beziehungen bleiben gemeinsame Stammdaten. Fremdschlüssel sichern den Angebotsmandanten sowie die identische Mandanten-/Angebotskombination jeder Matrix. Neue Legacy-Angebote werden bis zur vollständigen Umschaltung ausdrücklich Wenzel zugeordnet; Kopien und Versionen übernehmen den Mandanten ihres Ursprungsangebots.

Vor dem Lauf eine vollständige Datenbanksicherung erstellen und Anwendungscode sowie Migration gemeinsam bereitstellen. Die produktive `schema_migrations`-Tabelle enthält im geprüften Stand nur vier historische Einträge. Deshalb weder `php tools/migrate.php migrate` noch `baseline --yes` verwenden: Beide Vorgänge würden den ungeklärten historischen Migrationsbestand einbeziehen. Ausschließlich den Inhalt von `_database/migrations/355_offer_tenant_ownership.sql` ausführen. DDL-Anweisungen führen in MariaDB implizite Commits aus; bei einem Abbruch ist die Migration nach Fehlerbehebung wiederholbar, ersetzt aber keinen Restore-Nachweis.

Nach der Migration müssen beide Abfragen `0` liefern:

```sql
SELECT COUNT(*) FROM offers WHERE tenant_id IS NULL;
SELECT COUNT(*)
FROM offer_freight_matrices m
JOIN offers o ON o.id=m.offer_id
WHERE m.tenant_id<>o.tenant_id;
```

Danach den exakten Dateinamen und SHA-256-Wert der ausgeführten Migration in `schema_migrations` erfassen, ohne andere historische Dateien zu baseline-buchen. Erst anschließend den schreibgeschützten Frachtstandlauf erneut starten:

```bash
php tools/recover-offer-freight-snapshots.php --json
```

Tests: `php tests/offer_tenant_ownership_migration_mariadb_test.php`, `php tests/offer_freight_snapshot_recovery_mariadb_test.php`, `php tests/offer_sales_potential_test.php`, `php tests/offer_clone_service_test.php` und `php tests/offer_freight_clone_service_test.php`. Der Migrationsnachweis prüft Wenzel-Backfill, gemeinsame Unternehmen, Pflichtzuordnung, Fremdmandantensperre der Matrix und einen zweiten idempotenten Lauf in der socketgebundenen synthetischen MariaDB-Instanz.

### Produktive Ausführung am 29.09.2026

Migration 355 wurde einzeln über phpMyAdmin ausgeführt. Ergebnis: 584 von 584 Angeboten und 65 von 65 Frachtmatrizen besitzen `tenant_id=1`; Angebote ohne Mandant und Matrix-/Angebotsabweichungen jeweils 0. `fk_offers_tenant` und `fk_offer_freight_matrices_tenant_offer` sowie beide verpflichtenden unsigned-Mandantenspalten wurden live bestätigt. Der erwartete Hinweis auf eine bereits vorhandene Spalte `offer_freight_matrices.tenant_id` war durch `ADD COLUMN IF NOT EXISTS` unschädlich. Der Protokolleintrag lautet `355_offer_tenant_ownership.sql`, SHA-256 `494abfd3bd45e93fe81d24a797a89b75ae1c1ec2e20129df3b1146ed734a6cdb`, Batch 2, Datenbankzeit `2026-09-29 04:53:29`. Der globale Migrationslauf und eine Baseline wurden nicht ausgeführt.

Der fachliche schreibgeschützte Gesamtlauf wurde am 29.09.2026 über die Sysadmin-Seite ausgeführt. Er prüfte 584 Angebote, 54 aktive Frachtblöcke und 3.767 Frachtpositionen. 75 Positionen sind vollständig, 1.922 inaktiv-historisch und 1.770 fachlich zu prüfen. Es bestehen 0 exakt reparierbare Positionen und 0 fehlende Matrix-Mandantenzuordnungen. Die technischen Befunde lauten `ambiguous_saved_zone` 346, `conflicting_line_link` 237, `missing_matrix_snapshot` 24, `missing_saved_zone` 1.132 und `tariff_snapshot_mismatch` 55. Wegen 0 exakt reparierbarer Positionen wurde kein `--apply`-Lauf gestartet.

Für die Fachprüfung gruppiert die Seite Befunde nach Angebot und technischem Code. Der Einstieg „Einzelprüfung“ begrenzt denselben read-only Dienst auf eine Angebots-ID und zeigt sämtliche Befunde dieses Angebots; die Begrenzung der technischen Gesamtliste auf 500 Einträge gilt dort nicht. „Angebot“ öffnet die zugehörige Angebotsansicht. Beide Wege enthalten keine Übernahme- oder Reparaturaktion.

Produktiv bereitgestellt wurden `app/Services/OfferFreightSnapshotRecoveryService.php` und `app/Views/system/offer-freight-snapshot-recovery.php`. Die Übertragung erfolgte mit vorheriger Sicherung der bestehenden Dateien, temporärem Upload, anschließendem Austausch und SHA-256-Rückprüfung. Die Gesamtseite bestätigte 36 Angebote mit Prüfbedarf in 43 Gruppen; die kontrollierte Einzelprüfung lieferte 226 vollständige technische Zeilen ohne Ausblendung. Die temporären Serverkopien wurden erst nach erfolgreicher Browser- und Prüfsummenkontrolle entfernt; die vorherigen Dateien liegen in der lokalen Deployment-Sicherung. Keine Datenbankänderung.

Für die fachlich lesbare Zuordnung wurden `app/Services/OfferFreightSnapshotReviewDisplayService.php`, `app/Http/Controller/OfferFreightSnapshotRecoveryController.php` und `app/Views/system/offer-freight-snapshot-recovery.php` gemeinsam produktiv bereitgestellt. Der neue Dienst lädt Angebotsnummer, Unternehmen und Titel nur für die im Recovery-Bericht bereits enthaltenen Angebots-IDs. CLI-Ausgabe und Recovery-Fachlogik bleiben technisch und unverändert. Die produktive Browserprüfung bestätigte die Angaben und den sicheren Angebotsbutton in allen 43 Gruppen; die drei Serverdateien wurden per SHA-256 rückgeprüft. Keine Migration oder Konfigurationsänderung. Regressionen: `php tests/offer_freight_snapshot_review_display_service_test.php` und `php tests/offer_freight_snapshot_recovery_page_test.php`.

Die View enthält außerdem feste Fachhinweise je Befundcode sowie einen sicheren neuen-Tab-Link zum betroffenen Frachtblock. Der Link verwendet ausschließlich die technischen IDs aus dem read-only Bericht; die Zielseite prüft ihre bestehenden Angebots- und Aktionsrechte selbst. Die Ergänzung ist produktiv bereitgestellt, im Gesamtbericht geprüft und per SHA-256 rückverifiziert. Keine zusätzliche Route und keine Schreibaktion.

`OfferFreightSnapshotReviewDisplayService` und die Prüfview wurden für Status und Angebotsdatum gemeinsam produktiv ausgeliefert. Es werden nur zwei bereits vorhandene Angebotsspalten gelesen; Statusbeschriftung und -darstellung verwenden `OfferStatusService` und `OfferStatusRenderer`. Die produktive Prüfung bestätigte Statusbadge und formatiertes Datum in allen 43 Gruppen; beide Dateien wurden per SHA-256 rückverifiziert. Keine Migration oder Konfigurationsänderung.

Nach Anschluss der Bausteinkatalog-Konfiguration an die Prüfung wurde `OfferFreightSnapshotRecoveryService` am 29.09.2026 produktiv aktualisiert und per SHA-256 rückgeprüft. Ein vollständiger manueller LTL/FTL-Baustein (`freight.tl` mit Editor `freight_spot`) benötigt keine Tarifmatrix. Die Einzelprüfung für Angebot 585 liefert daher korrekt 0 Matrixbausteine und 0 Befunde. Der wiederholte lesende Gesamtlauf enthält bei 588 Angeboten noch 24 betroffene Angebote in 25 Gruppen. Von 5 verbleibenden `missing_matrix_snapshot`-Befunden sind 4 als tatsächliche, noch offene Frachtkosten-Tabellen sichtbar; ein historischer gesperrter Baustein bleibt zur Einzelprüfung stehen. Es wurden keine Angebots- oder Matrixdaten geändert.

### Eindeutig falsch gespeicherte Matrixzeilen-Verknüpfung

Die Einzelprüfung für Angebot 567 weist 60 Frachtpositionen in zwei Matrixblöcken aus. Angebot, archivierter PDF-Stand, gespeicherte Angebotspositionen, Zonen und Preise sind vollständig. Jede Matrixzelle ist eindeutig mit ihrer Angebotsposition verbunden, ihre `offer_matrix_row_id` bezeichnet aber keine Zeile des eigenen Matrixstands. Im selben Matrixstand ist über den gespeicherten `source_price_row_id` jeweils genau eine passende Zielzeile vorhanden. Damit ist keine fachliche Auswahl erforderlich.

Der Leselauf klassifiziert diesen Fall als `lines_repairable` und nicht als manuellen Befund. Ein Schreiblauf ändert ausschließlich die Zeilen-ID der bereits verknüpften Zelle und verwendet Angebots-, Matrix-, Zell-, Positions- und alte Zeilen-ID als optimistische Bedingung. Zone, Preis und sonstige Angebotsdaten werden nicht geändert. Ist die Zielkombination aus Matrixzeile und Zone bereits durch eine andere Zelle belegt, bleibt der Fall zur manuellen Prüfung stehen. Der gesamte Lauf bleibt transaktional und ist idempotent. Service, Sysadmin-Ansicht und CLI wurden produktiv bereitgestellt und per SHA-256 gegen den lokalen Stand geprüft.

Vor einem produktiven Schreiblauf erneut lesend prüfen:

```bash
/opt/plesk/php/8.5/bin/php tools/recover-offer-freight-snapshots.php --offer=567 --json
```

Erwartet werden 60 exakt reparierbare und 0 manuell zu prüfende Positionen. Der ausdrücklich bestätigte Lauf lautet:

```bash
/opt/plesk/php/8.5/bin/php tools/recover-offer-freight-snapshots.php --offer=567 --apply --confirm=RECOVER_SAVED_OFFER_SNAPSHOTS --json
```

Das System verlangt laut Composer-Plattformprüfung PHP 8.5 oder neuer. `/usr/bin/php8.3` ist deshalb für diesen Lauf ungeeignet und beendet sich vor jedem Datenbankzugriff. Danach denselben Leselauf mit dem Plesk-PHP wiederholen. Erwartet werden 60 vollständige, 0 reparierbare und 0 manuell zu prüfende Positionen. Der Browserweg bleibt ausschließlich lesend und bietet absichtlich keine Schreibaktion.

Der produktive Schreiblauf für Angebot 567 wurde am 29.09.2026 ausgeführt. Die unmittelbar danach über die Sysadmin-Seite wiederholte Nur-Lese-Prüfung bestätigt: 1 Angebot, 2 aktive Frachtblöcke, 60 geprüfte und vollständige Frachtpositionen, 0 reparierbare Positionen, 0 manuell zu prüfende Positionen und 0 fehlende Matrix-Mandantenzuordnungen. Es bestehen keine Befundcodes oder Prüfgruppen mehr.

Der alternative reine Prüflauf auf dem Produktivhost lautet weiterhin:

```bash
cd ~/httpdocs
/usr/bin/php8.3 tools/recover-offer-freight-snapshots.php --json
```
