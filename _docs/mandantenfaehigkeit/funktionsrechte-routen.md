# Funktionskatalog für die Rechtevergabe – vollständiges Routenregister

Stand: 2026-09-21 · [Fachliche Festlegungen und Angebotsbeispiel](funktionsrechte.md) · [Formular-Unteraktionen](funktionsrechte-formularaktionen.md).

**689 Routenregistrierungen, 476 unterschiedliche Controller-Funktionen.** GET/POST und Aliasse sind je Handler zusammengefasst; dadurch werden Anzeige und Ausführung nicht als zufällige Doppelrechte angelegt. Enthält ein Handler mehrere Fachaktionen, sind diese zusätzlich im Unteraktionsregister aufzuführen und bei der Umsetzung zu trennen.

Die Bezeichnungen beschreiben den aus Handler, Routen und Oberfläche erkennbaren Zweck. Bei „verwalten“ oder „Formularaktionen“ ist dies ausdrücklich ein Sammel-Endpunkt und **kein fertiges einzelnes Vergaberecht**. Die Tabellen sind das vollständige technische Gegenprüfregister, keine pauschal zu aktivierenden Rechte. Such-/Vorschau-/Hilfsrouten gehören zu den jeweils berechtigten Vorgängen.

**Ist-Zugriff** nennt ausschließlich die Routerregel. Zusätzliche Service-, Objekt-, Token-, Freigabe-, Postfach- und Statusprüfungen bleiben bestehen und sind bei Anschluss jedes Aktionsrechts nachzuweisen. `@public` bedeutet keine zentrale Loginpflicht, nicht ungeschützten Zugriff. **Alle `action.*`-Kennungen sind Vorschläge, keine bereits wirksamen Rechte.**

## Adresskarten

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Kunden auswählen<br>`action.address_map.customers` | `GET /admin/tools/address-map/customers` (main): `customers.view` | [AddressMapController.customers](../../app/Http/Controller/AddressMapController.php#L25)<br>Benutzeraktion / Funktion |
| Löschen<br>`action.address_map.delete` | `POST /admin/tools/address-map/delete` (main): `customers.edit` | [AddressMapController.delete](../../app/Http/Controller/AddressMapController.php#L76)<br>Benutzeraktion / Funktion |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.address_map.index` | `GET /admin/tools/address-map` (main): `customers.view` | [AddressMapController.index](../../app/Http/Controller/AddressMapController.php#L19)<br>Benutzeraktion / Funktion |
| Adresse lokalisieren<br>`action.address_map.locate` | `POST /admin/tools/address-map/locate` (main): `customers.view` | [AddressMapController.locate](../../app/Http/Controller/AddressMapController.php#L39)<br>Benutzeraktion / Funktion |
| PDF öffnen / erzeugen<br>`action.address_map.pdf` | `POST /admin/tools/address-map/pdf` (main): `customers.view` | [AddressMapController.pdf](../../app/Http/Controller/AddressMapController.php#L91)<br>Benutzeraktion / Funktion |
| Erstellung vorbereiten<br>`action.address_map.prepare` | `POST /admin/tools/address-map/prepare` (main): `customers.view` | [AddressMapController.prepare](../../app/Http/Controller/AddressMapController.php#L30)<br>Benutzeraktion / Funktion |
| Speichern<br>`action.address_map.save` | `POST /admin/tools/address-map/save` (main): `customers.edit` | [AddressMapController.save](../../app/Http/Controller/AddressMapController.php#L67)<br>Benutzeraktion / Funktion |
| Gespeicherte Einträge anzeigen<br>`action.address_map.saved` | `GET /admin/tools/address-map/saved` (main): `customers.view` | [AddressMapController.saved](../../app/Http/Controller/AddressMapController.php#L58)<br>Benutzeraktion / Funktion |

## Angebote

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Adressen suchen<br>`action.offer.address_search` | `GET /admin/offers/address-search` (main): `offers.edit` | [OfferController.addressSearch](../../app/Http/Controller/OfferController.php#L317)<br>Benutzeraktion / Funktion |
| Freigabeübersicht öffnen<br>`action.offers.approval.view` | `GET /admin/offers/approval` (main): `offers.edit` | [OfferController.approval](../../app/Http/Controller/OfferController.php#L147)<br>Benutzeraktion / Funktion |
| Angebot freigeben<br>`action.offers.approval.approve` | `POST /admin/offers/approval/approve` (main): `offers.edit` | [OfferController.approvalApprove](../../app/Http/Controller/OfferController.php#L349)<br>Benutzeraktion / Funktion |
| Angebotsfreigabe ablehnen<br>`action.offers.approval.reject` | `POST /admin/offers/approval/reject` (main): `offers.edit` | [OfferController.approvalReject](../../app/Http/Controller/OfferController.php#L350)<br>Benutzeraktion / Funktion |
| Angebotsfreigabe anfordern<br>`action.offers.approval.request` | `POST /admin/offers/approval/request` (main): `offers.edit` | [OfferController.approvalRequest](../../app/Http/Controller/OfferController.php#L348)<br>Benutzeraktion / Funktion |
| Fehlende Außendienstzuordnungen gesammelt übernehmen<br>`action.offers.sales_defaults.apply` | `POST /admin/offers/assign-default-sales` (main): `offers.edit` | [OfferController.assignDefaultSalesContacts](../../app/Http/Controller/OfferController.php#L42)<br>Benutzeraktion / Funktion |
| Angebotsbaustein bearbeiten<br>`action.offer.block_edit` | `GET/POST /admin/offers/block-edit` (main): `offers.edit` | [OfferController.blockEdit](../../app/Http/Controller/OfferController.php#L632)<br>Benutzeraktion / Funktion |
| Alle Bausteine abschließen<br>`action.offer.blocks_finish_all` | `POST /admin/offers/blocks-finish-all` (main): `offers.edit` | [OfferController.blocksFinishAll](../../app/Http/Controller/OfferController.php#L266)<br>Benutzeraktion / Funktion |
| Alle Angebotsbausteine entfernen<br>`action.offer.clear_blocks` | `POST /admin/offers/clear-blocks` (main): `offers.edit` | [OfferController.clearBlocks](../../app/Http/Controller/OfferController.php#L414)<br>Benutzeraktion / Funktion |
| Ansprechpartner-Datei abrufen<br>`action.offer.contact_asset` | `GET /admin/offers/contact-asset` (main): `offers.view` | [OfferController.contactAsset](../../app/Http/Controller/OfferController.php#L239)<br>Benutzeraktion / Funktion |
| Kontakte suchen<br>`action.offer.contact_search` | `GET /admin/offers/contact-search` (main): `offers.edit` | [OfferController.contactSearch](../../app/Http/Controller/OfferController.php#L316)<br>Benutzeraktion / Funktion |
| Kooperationsvereinbarung erstellen<br>`action.offers.cooperation.create` | `GET/POST /admin/offers/cooperation-create` (main): `offers.edit` | [OfferController.cooperationCreate](../../app/Http/Controller/OfferController.php#L458)<br>Benutzeraktion / Funktion |
| Kooperationsvereinbarung löschen<br>`action.offers.cooperation.delete` | `POST /admin/offers/cooperation-delete` (main): `offers.edit` | [OfferController.cooperationDelete](../../app/Http/Controller/OfferController.php#L531)<br>Benutzeraktion / Funktion |
| Kooperationsvereinbarung als PDF öffnen<br>`action.offers.cooperation.open` | `GET /admin/offers/cooperation-pdf` (main): `offers.view` | [OfferController.cooperationPdf](../../app/Http/Controller/OfferController.php#L510)<br>Benutzeraktion / Funktion |
| Kooperationsvereinbarungen anzeigen<br>`action.offer.cooperations` | `GET /admin/offers/cooperations` (main): `offers.view` | [OfferController.cooperations](../../app/Http/Controller/OfferController.php#L1075)<br>Benutzeraktion / Funktion |
| Neu anlegen<br>`action.offers.create` | `GET/POST /admin/offers/create` (main): `offers.edit` | [OfferController.create](../../app/Http/Controller/OfferController.php#L581)<br>Benutzeraktion / Funktion |
| Neue Angebotsversion anlegen<br>`action.offers.version.create` | `GET/POST /admin/offers/create-version` (main): `offers.edit` | [OfferController.createVersion](../../app/Http/Controller/OfferController.php#L352)<br>Benutzeraktion / Funktion |
| Kundenkontakt aus Angebot anlegen<br>`action.offer.customer_contact_create` | `GET/POST /admin/offers/customer-contact/create` (main): `offers.edit` | [OfferController.customerContactCreate](../../app/Http/Controller/OfferController.php#L547)<br>Benutzeraktion / Funktion |
| Interne Kundennotiz abrufen<br>`action.offers.customer_note.view` | `GET /admin/offers/customer-internal-note` (main): `customers.view` | [OfferController.customerInternalNote](../../app/Http/Controller/OfferController.php#L281)<br>Benutzeraktion / Funktion |
| Kunden suchen<br>`action.offer.customer_search` | `GET /admin/offers/customer-search` (main): `offers.edit` | [OfferController.customerSearch](../../app/Http/Controller/OfferController.php#L315)<br>Benutzeraktion / Funktion |
| Angebotsdokumente anzeigen<br>`action.offers.documents.view` | `GET /admin/offers/documents` (main): `offers.view` | [OfferController.documents](../../app/Http/Controller/OfferController.php#L214)<br>Benutzeraktion / Funktion |
| Download-Protokoll einsehen<br>`action.offers.download_log.view` | `GET /admin/offers/download-log` (main): `offers.view` | [OfferController.downloadLog](../../app/Http/Controller/OfferController.php#L203)<br>Benutzeraktion / Funktion |
| Angebot duplizieren<br>`action.offers.duplicate` | `GET/POST /admin/offers/duplicate` (main): `offers.edit` | [OfferController.duplicate](../../app/Http/Controller/OfferController.php#L351)<br>Benutzeraktion / Funktion |
| Bearbeiten<br>`action.offers.edit` | `GET/POST /admin/offers/edit` (main): `offers.edit` | [OfferController.edit](../../app/Http/Controller/OfferController.php#L586)<br>Benutzeraktion / Funktion |
| Standardbausteine ergänzen<br>`action.offer.ensure_default_blocks` | `GET /admin/offers/ensure-default-blocks` (main): `offers.edit` | [OfferController.ensureDefaultBlocks](../../app/Http/Controller/OfferController.php#L412)<br>Benutzeraktion / Funktion |
| Fracht-PDF prüfen / Baustein aktivieren<br>`action.offer.freight_pdf_check` | `GET/POST /admin/offers/freight-pdf-check` (main): `offers.view` | [OfferController.freightPdfCheck](../../app/Http/Controller/OfferController.php#L229)<br>Benutzeraktion / Funktion |
| Verknüpftes Lead-Dokument herunterladen<br>`action.offers.documents.download` | `GET /admin/offers/lead-document-download` (main): `offers.view` | [OfferController.leadDocumentDownload](../../app/Http/Controller/OfferController.php#L420)<br>Benutzeraktion / Funktion |
| Baustein hinzufügen<br>`action.offer.load_block` | `GET/POST /admin/offers/load-block` (main): `offers.edit` | [OfferController.loadBlock](../../app/Http/Controller/OfferController.php#L411)<br>Benutzeraktion / Funktion |
| Bausteinübernahme prüfen<br>`action.offer.load_block_check` | `GET /admin/offers/load-block-check` (main): `offers.edit` | [OfferController.loadBlockCheck](../../app/Http/Controller/OfferController.php#L234)<br>Benutzeraktion / Funktion |
| Bausteingruppe übernehmen<br>`action.offer.load_block_group` | `POST /admin/offers/load-block-group` (main): `offers.edit` | [OfferController.loadBlockGroup](../../app/Http/Controller/OfferController.php#L410)<br>Benutzeraktion / Funktion |
| Bausteinvorlage übernehmen<br>`action.offer.load_block_template` | `POST /admin/offers/load-block-template` (main): `offers.edit` | [OfferController.loadBlockTemplate](../../app/Http/Controller/OfferController.php#L417)<br>Benutzeraktion / Funktion |
| Baustein verschieben<br>`action.offer.move_block` | `GET/POST /admin/offers/move-block` (main): `offers.edit` | [OfferController.moveBlock](../../app/Http/Controller/OfferController.php#L416)<br>Benutzeraktion / Funktion |
| Interne Notiz erstellen<br>`action.offers.notes.create` | `POST /admin/offers/note-create` (main): `offers.edit` | [OfferController.noteCreate](../../app/Http/Controller/OfferController.php#L409)<br>Benutzeraktion / Funktion |
| Operative Angebotsdaten ändern<br>`action.offers.operational_data.edit` | `POST /admin/offers/operational-data` (main): `offers.edit` | [OfferController.operationalDataUpdate](../../app/Http/Controller/OfferController.php#L328)<br>Benutzeraktion / Funktion |
| PDF öffnen / erzeugen<br>`action.offers.pdf.open` | `GET /admin/offers/pdf` (main): `offers.view` | [OfferController.pdf](../../app/Http/Controller/OfferController.php#L157)<br>Benutzeraktion / Funktion |
| Archivierten PDF-Stand herunterladen<br>`action.offers.archives.download` | `GET /admin/offers/pdf-archive-download` (main): `offers.view` | [OfferController.pdfArchiveDownload](../../app/Http/Controller/OfferController.php#L438)<br>Benutzeraktion / Funktion |
| Archivierte PDF-Stände anzeigen<br>`action.offers.archives.view` | `GET /admin/offers/pdf-archives` (main): `offers.view` | [OfferController.pdfArchives](../../app/Http/Controller/OfferController.php#L162)<br>Benutzeraktion / Funktion |
| PDF herunterladen<br>`action.offers.pdf.download` | `GET /admin/offers/pdf-download` (main): `offers.view` | [OfferController.pdfDownload](../../app/Http/Controller/OfferController.php#L422)<br>Benutzeraktion / Funktion |
| Preisanfrage in Tagespreisbaustein übernehmen<br>`action.offer.price_request_apply_to_spot_block` | `POST /admin/offers/price-requests/apply-to-spot-block` (main): `offers.edit` | [OfferController.priceRequestApplyToSpotBlock](../../app/Http/Controller/OfferController.php#L456)<br>Benutzeraktion / Funktion |
| Preisanfrage anlegen (Formular)<br>`action.offer.price_request_create` | `GET /admin/offers/price-requests/create` (main): `offers.edit` | [OfferController.priceRequestCreate](../../app/Http/Controller/OfferController.php#L1040)<br>Benutzeraktion / Funktion |
| Neue Preisanfrage speichern<br>`action.offer.price_request_create_save` | `POST /admin/offers/price-requests/create-save` (main): `offers.edit` | [OfferController.priceRequestCreateSave](../../app/Http/Controller/OfferController.php#L451)<br>Benutzeraktion / Funktion |
| Kundenadresse zur Preisanfrage abrufen<br>`action.offer.price_request_customer_master_address` | `GET /admin/offers/price-requests/customer-master-address` (main): `offers.view` | [OfferController.priceRequestCustomerMasterAddress](../../app/Http/Controller/OfferController.php#L452)<br>Benutzeraktion / Funktion |
| Preisanfrage löschen<br>`action.offer.price_request_delete` | `POST /admin/offers/price-requests/delete` (main): `offers.edit` | [OfferController.priceRequestDelete](../../app/Http/Controller/OfferController.php#L455)<br>Benutzeraktion / Funktion |
| Preisanfrage bearbeiten (Formular)<br>`action.offer.price_request_edit` | `GET /admin/offers/price-requests/edit` (main): `offers.edit` | [OfferController.priceRequestEdit](../../app/Http/Controller/OfferController.php#L1045)<br>Benutzeraktion / Funktion |
| Preisanfrage ablehnen<br>`action.offer.price_request_reject` | `GET/POST /admin/offers/price-requests/reject` (main): `offers.edit` | [OfferController.priceRequestReject](../../app/Http/Controller/OfferController.php#L1055)<br>Benutzeraktion / Funktion |
| Preisanfrage beantworten<br>`action.offer.price_request_respond` | `POST /admin/offers/price-requests/respond` (main): `offers.edit` | [OfferController.priceRequestRespond](../../app/Http/Controller/OfferController.php#L454)<br>Benutzeraktion / Funktion |
| Preisanfrage für Tagespreis suchen<br>`action.offer.price_request_search_for_spot` | `GET /admin/offers/price-requests/search-for-spot` (main): `offers.edit` | [OfferController.priceRequestSearchForSpot](../../app/Http/Controller/OfferController.php#L1060)<br>Benutzeraktion / Funktion |
| Preisanfrage ansehen<br>`action.offer.price_request_show` | `GET /admin/offers/price-requests/show` (main): `offers.view` | [OfferController.priceRequestShow](../../app/Http/Controller/OfferController.php#L1050)<br>Benutzeraktion / Funktion |
| Preisanfrage entsperren<br>`action.offer.price_request_unlock` | `POST /admin/offers/price-requests/unlock` (main): `offers.edit` | [OfferController.priceRequestUnlock](../../app/Http/Controller/OfferController.php#L306)<br>Benutzeraktion / Funktion |
| Preisanfrage ändern<br>`action.offer.price_request_update` | `POST /admin/offers/price-requests/update` (main): `offers.edit` | [OfferController.priceRequestUpdate](../../app/Http/Controller/OfferController.php#L453)<br>Benutzeraktion / Funktion |
| Preisanfragen anzeigen<br>`action.offer.price_requests` | `GET /admin/offers/price-requests` (main): `offers.view` | [OfferController.priceRequests](../../app/Http/Controller/OfferController.php#L994)<br>Benutzeraktion / Funktion |
| Verknüpftes Dokument entfernen<br>`action.offers.documents.remove` | `POST /admin/offers/related-document-delete` (main): `offers.edit` | [OfferController.relatedDocumentDelete](../../app/Http/Controller/OfferController.php#L421)<br>Benutzeraktion / Funktion |
| Baustein entfernen<br>`action.offer.remove_block` | `GET /admin/offers/remove-block` (main): `offers.edit` | [OfferController.removeBlock](../../app/Http/Controller/OfferController.php#L413)<br>Benutzeraktion / Funktion |
| Bausteine neu nummerieren<br>`action.offer.renumber_blocks` | `GET/POST /admin/offers/renumber-blocks` (main): `offers.edit` | [OfferController.renumberBlocks](../../app/Http/Controller/OfferController.php#L415)<br>Benutzeraktion / Funktion |
| Logistikdaten übernehmen<br>`action.offers.logistics.reuse` | `GET/POST /admin/offers/reuse-logistics` (main): `offers.edit` | [OfferController.reuseLogistics](../../app/Http/Controller/OfferController.php#L353)<br>Benutzeraktion / Funktion |
| Zielangebote für Logistikübernahme suchen<br>`action.offer.reuse_logistics_targets` | `GET /admin/offers/reuse-logistics-targets` (main): `offers.edit` | [OfferController.reuseLogisticsTargets](../../app/Http/Controller/OfferController.php#L386)<br>Benutzeraktion / Funktion |
| Intern senden<br>`action.offers.internal.send` | `GET/POST /system/offers/send-internal-mail` (main): `offers.mail`; zusätzlich aktueller Mandanten-/Objektzugriff. Empfänger benötigt aktive Mitgliedschaft und `action.offers.pdf.open` für das Angebot. | [TenantOfferInternalDeliveryController](../../app/Http/Controller/TenantOfferInternalDeliveryController.php), [TenantOfferInternalDelivery](../../app/Tenancy/TenantOfferInternalDelivery.php)<br>Benutzeraktion / Funktion |
| Ungewissen internen Versand klären<br>`offers.delivery.reconcile` Stufe 3 | `POST /system/offers/send-internal-mail/reconcile`: `offers.mail`; zusätzlich `action.offers.internal.send`, Angebotsumfang und Mandanten-Scope | [TenantOfferInternalDeliveryController](../../app/Http/Controller/TenantOfferInternalDeliveryController.php), [TenantOfferInternalDelivery](../../app/Tenancy/TenantOfferInternalDelivery.php)<br>Administrative Nachweisfunktion ohne weiteren Transport |
| Kundenlink anlegen / senden / widerrufen<br>`action.offers.link.send` | `GET/POST /system/offers/send-link-mail`, `POST …/deliver` (main): `offers.mail`, zusätzlich wirksames Mandanten-/Objektrecht | [TenantOfferPublicLinkController](../../app/Http/Controller/TenantOfferPublicLinkController.php), [TenantOfferPublicLinkDelivery](../../app/Tenancy/TenantOfferPublicLinkDelivery.php)<br>Benutzeraktion / Funktion |
| Ungewissen Kundenlink-Versand klären<br>`offers.delivery.reconcile` Stufe 3 | `POST /system/offers/send-link-mail/reconcile`: `offers.mail`; zusätzlich `action.offers.link.send`, Angebotsumfang und Mandanten-Scope | [TenantOfferPublicLinkController](../../app/Http/Controller/TenantOfferPublicLinkController.php), [TenantOfferPublicLinkDelivery](../../app/Tenancy/TenantOfferPublicLinkDelivery.php)<br>Administrative Nachweisfunktion ohne automatische Freigabe |
| PDF per E-Mail senden<br>`action.offers.pdf.send` | `GET/POST /system/offers/send-mail` (main): `offers.mail`; Mandantenpilot | [TenantOfferOperationController](../../app/Http/Controller/TenantOfferOperationController.php)<br>Benutzeraktion / Funktion |
| Ungewissen PDF-Versand klären<br>`offers.delivery.reconcile` Stufe 3 | `POST /system/offers/send-mail/reconcile` (main): `offers.mail`; zusätzlich `action.offers.pdf.send`, Angebotsumfang und Mandanten-Scope | [TenantOfferOperationController](../../app/Http/Controller/TenantOfferOperationController.php), [TenantOfferDelivery](../../app/Tenancy/TenantOfferDelivery.php)<br>Administrative Nachweisfunktion ohne automatische Freigabe |
| Ursprungsmail zuordnen<br>`action.offers.source_mail.attach` | `GET /admin/offers/source-mail-attach` (main): `offers.edit` | [OfferController.sourceMailAttach](../../app/Http/Controller/OfferController.php#L418)<br>Benutzeraktion / Funktion |
| Ursprungsmail herunterladen<br>`action.offers.documents.download` | `GET /admin/offers/source-mail-download` (main): `offers.view` | [OfferController.sourceMailDownload](../../app/Http/Controller/OfferController.php#L419)<br>Benutzeraktion / Funktion |

## Angebots- und Ausschreibungsauswertungen

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Ausschreibungskategorien auswerten / exportieren<br>`action.commercial_status_analysis.export_tender_categories` | `GET /admin/tenders/analysis/kategorien.xlsx` (main): `tenders.view, tenders.analytics` | [CommercialStatusAnalysisController.exportTenderCategories](../../app/Http/Controller/CommercialStatusAnalysisController.php#L17)<br>Benutzeraktion / Funktion |
| Ausschreibungskunden exportieren<br>`action.commercial_status_analysis.export_tender_customers` | `GET /admin/tenders/analysis/kunden.xlsx` (main): `tenders.view, tenders.analytics` | [CommercialStatusAnalysisController.exportTenderCustomers](../../app/Http/Controller/CommercialStatusAnalysisController.php#L16)<br>Benutzeraktion / Funktion |
| Angebotsauswertung anzeigen<br>`action.commercial_status_analysis.offers` | `GET /admin/offers/analysis` (main): `offers.view, offers.analytics` | [CommercialStatusAnalysisController.offers](../../app/Http/Controller/CommercialStatusAnalysisController.php#L13)<br>Benutzeraktion / Funktion |
| Ausschreibungsauswertung anzeigen<br>`action.commercial_status_analysis.tenders` | `GET /admin/tenders/analysis` (main): `tenders.view, tenders.analytics` | [CommercialStatusAnalysisController.tenders](../../app/Http/Controller/CommercialStatusAnalysisController.php#L14)<br>Benutzeraktion / Funktion |

## Angebots-, Tarif- und Kalkulationseinstellungen

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Bausteingruppen verwalten<br>`action.offer_settings.block_groups` | `GET/POST /admin/settings/block-groups` (main): `offers.blocks`<br>`GET/POST /admin/offers/block-groups` (main): `offers.blocks` | [OfferSettingsController.blockGroups](../../app/Http/Controller/OfferSettingsController.php#L727)<br>Benutzeraktion / Funktion |
| Bausteinkatalog verwalten<br>`action.offer_settings.blocks` | `GET/POST /admin/settings/blocks` (main): `offers.blocks`<br>`GET/POST /admin/offers/blocks` (main): `offers.blocks` | [OfferSettingsController.blocks](../../app/Http/Controller/OfferSettingsController.php#L730)<br>Benutzeraktion / Funktion |
| Länderregionen verwalten<br>`action.offer_settings.country_regions` | `GET/POST /admin/settings/country-regions` (main): `offers.tariffs` | [OfferSettingsController.countryRegions](../../app/Http/Controller/OfferSettingsController.php#L119)<br>Benutzeraktion / Funktion |
| Frachtmatrix bearbeiten<br>`action.offer_settings.freight` | `GET/POST /admin/offers/freight` (main): `offers.edit` | [OfferSettingsController.freight](../../app/Http/Controller/OfferSettingsController.php#L425)<br>Benutzeraktion / Funktion |
| Frachtvorlage herunterladen<br>`action.offer_settings.freight_template` | `GET /admin/offers/freight-template` (main): `offers.edit` | [OfferSettingsController.freightTemplate](../../app/Http/Controller/OfferSettingsController.php#L372)<br>Benutzeraktion / Funktion |
| Globale Variablen verwalten<br>`action.offer_settings.global_variables` | `GET/POST /admin/settings/global-variables` (main): `offers.templates` | [OfferSettingsController.globalVariables](../../app/Http/Controller/OfferSettingsController.php#L128)<br>Benutzeraktion / Funktion |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.offer_settings.index` | `GET /admin/settings/offers` (main): `offers.templates` | [OfferSettingsController.index](../../app/Http/Controller/OfferSettingsController.php#L28)<br>Benutzeraktion / Funktion |
| Intermodal-Terminals verwalten<br>`action.offer_settings.intermodal_terminals` | `GET/POST /admin/settings/intermodal-terminals` (main): `offers.templates` | [OfferSettingsController.intermodalTerminals](../../app/Http/Controller/OfferSettingsController.php#L300)<br>Benutzeraktion / Funktion |
| Leistungskatalog öffnen (Altpfad)<br>`action.offer_settings.legacy_services` | `GET/POST /admin/offers/services` (main): `offers.services` | [OfferSettingsController.legacyServices](../../app/Http/Controller/OfferSettingsController.php#L729)<br>Benutzeraktion / Funktion |
| Angebotsnummerierung / Firmen verwalten<br>`action.offer_settings.numbering` | `GET/POST /admin/settings/offer-numbering` (main): `offers.templates`<br>`GET/POST /admin/offers/settings` (main): `offers.templates` | [OfferSettingsController.numbering](../../app/Http/Controller/OfferSettingsController.php#L711)<br>Benutzeraktion / Funktion |
| Hinweis auf angebotsbezogene Frachtpflege anzeigen<br>`action.offer_settings.offer_scoped_freight_notice` | `GET/POST /admin/settings/tariff-matrix` (main): `offers.tariffs`<br>`GET/POST /admin/offers/tariff-matrix` (main): `offers.tariffs`<br>`GET/POST /admin/settings/matrix-admin` (main): `offers.tariffs`<br>`GET/POST /admin/offers/matrix-admin` (main): `offers.tariffs`<br>`GET/POST /admin/settings/freight-import` (main): `offers.tariffs`<br>`GET/POST /admin/settings/tariffs` (main): `offers.tariffs`<br>`GET/POST /admin/settings/freight-costs` (main): `offers.tariffs` | [OfferSettingsController.offerScopedFreightNotice](../../app/Http/Controller/OfferSettingsController.php#L264)<br>Benutzeraktion / Funktion |
| Angebotsstatus verwalten<br>`action.offer_settings.offer_statuses` | `GET/POST /admin/settings/offer-statuses` (main): `offers.templates` | [OfferSettingsController.offerStatuses](../../app/Http/Controller/OfferSettingsController.php#L245)<br>Benutzeraktion / Funktion |
| Angebotsstruktur verwalten<br>`action.offer_settings.offer_structure` | `GET /admin/settings/offer-structure` (main): `settings.view`<br>`POST /admin/settings/offer-structure` (main): `settings.edit` | [OfferSettingsController.offerStructure](../../app/Http/Controller/OfferSettingsController.php#L315)<br>Benutzeraktion / Funktion |
| Angebotsprüfungen konfigurieren<br>`action.offer_settings.offer_validation` | `GET /admin/settings/offer-validation` (main): `settings.view`<br>`POST /admin/settings/offer-validation` (main): `settings.edit` | [OfferSettingsController.offerValidation](../../app/Http/Controller/OfferSettingsController.php#L160)<br>Benutzeraktion / Funktion |
| Lademittel / Paketgrößen verwalten<br>`action.offer_settings.package_sizes` | `GET/POST /admin/settings/package-sizes` (main): `offers.tariffs` | [OfferSettingsController.packageSizes](../../app/Http/Controller/OfferSettingsController.php#L178)<br>Benutzeraktion / Funktion |
| Preisanpassungen verwalten<br>`action.offer_settings.price_adjustments` | `GET/POST /admin/settings/price-adjustments` (main): `offers.price_adjustments`<br>`GET/POST /admin/offers/price-adjustments` (main): `offers.price_adjustments` | [OfferSettingsController.priceAdjustments](../../app/Http/Controller/OfferSettingsController.php#L1223)<br>Benutzeraktion / Funktion |
| Sparten verwalten<br>`action.offer_settings.sectors` | `GET/POST /admin/settings/sectors` (main): `offers.blocks` | [OfferSettingsController.sectors](../../app/Http/Controller/OfferSettingsController.php#L198)<br>Benutzeraktion / Funktion |
| Leistungskategorien verwalten<br>`action.offer_settings.service_categories` | `GET/POST /admin/settings/service-categories` (main): `offers.services` | [OfferSettingsController.serviceCategories](../../app/Http/Controller/OfferSettingsController.php#L219)<br>Benutzeraktion / Funktion |
| Leistungen verwalten<br>`action.offer_settings.services` | `GET/POST /admin/settings/services` (main): `offers.services` | [OfferSettingsController.services](../../app/Http/Controller/OfferSettingsController.php#L728)<br>Benutzeraktion / Funktion |
| Zuschläge verwalten<br>`action.offer_settings.surcharges` | `GET/POST /admin/settings/fuel-surcharges` (main): `offers.blocks`<br>`GET/POST /admin/offers/surcharges` (main): `offers.blocks` | [OfferSettingsController.surcharges](../../app/Http/Controller/OfferSettingsController.php#L765)<br>Benutzeraktion / Funktion |
| SVS-Versicherung verwalten<br>`action.offer_settings.svs_insurance` | `GET/POST /admin/offers/svs-insurance` (main): `offers.blocks` | [OfferSettingsController.svsInsurance](../../app/Http/Controller/OfferSettingsController.php#L764)<br>Benutzeraktion / Funktion |
| Tarifländer verwalten<br>`action.offer_settings.tariff_countries` | `GET/POST /admin/settings/tariff-countries` (main): `offers.tariffs`<br>`GET/POST /admin/offers/tariff-countries` (main): `offers.tariffs` | [OfferSettingsController.tariffCountries](../../app/Http/Controller/OfferSettingsController.php#L778)<br>Benutzeraktion / Funktion |
| Textvorlagen verwalten<br>`action.offer_settings.text_templates` | `GET/POST /admin/settings/text-templates` (main): `offers.templates` | [OfferSettingsController.textTemplates](../../app/Http/Controller/OfferSettingsController.php#L272)<br>Benutzeraktion / Funktion |
| Lagerlogistik konfigurieren<br>`action.offer_settings.warehouse_logistics` | `GET/POST /admin/settings/warehouse-logistics` (main): `settings.manage` | [OfferSettingsController.warehouseLogistics](../../app/Http/Controller/OfferSettingsController.php#L148)<br>Benutzeraktion / Funktion |
| Gewichtsklassen verwalten<br>`action.offer_settings.weight_classes` | `GET/POST /admin/settings/weight-classes` (main): `offers.tariffs` | [OfferSettingsController.weightClasses](../../app/Http/Controller/OfferSettingsController.php#L102)<br>Benutzeraktion / Funktion |
| Zonenmodell importieren<br>`action.offer_settings.zone_model_import` | `GET/POST /admin/settings/zone-model-import` (main): `offers.tariffs` | [OfferSettingsController.zoneModelImport](../../app/Http/Controller/OfferSettingsController.php#L352)<br>Benutzeraktion / Funktion |
| Zonenmodelle verwalten<br>`action.offer_settings.zone_models` | `GET/POST /admin/settings/zone-models` (main): `offers.tariffs` | [OfferSettingsController.zoneModels](../../app/Http/Controller/OfferSettingsController.php#L334)<br>Benutzeraktion / Funktion |

## Angebots-Adresskarten

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Adresskarte zuordnen / entfernen<br>`action.offer_address_map.assign` | `POST /admin/offers/address-map` (main): `offers.edit` | [OfferAddressMapController.assign](../../app/Http/Controller/OfferAddressMapController.php#L14)<br>Benutzeraktion / Funktion |

## Angebotsbaustein-Vorlagen

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.offer_block_template.index` | `GET/POST /admin/settings/block-templates` (main): `offers.edit`<br>`GET/POST /admin/offers/block-templates` (main): `offers.edit` | [OfferBlockTemplateController.index](../../app/Http/Controller/OfferBlockTemplateController.php#L14)<br>Benutzeraktion / Funktion |

## Angebotsstatistik

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Kundenauswertung exportieren<br>`action.offer_type_statistics.export_customers` | `GET /admin/offers/statistik/kunden.xlsx` (main): `offers.view, offers.analytics` | [OfferTypeStatisticsController.exportCustomers](../../app/Http/Controller/OfferTypeStatisticsController.php#L68)<br>Benutzeraktion / Funktion |
| Angebotsauswertung exportieren<br>`action.offer_type_statistics.export_offers` | `GET /admin/offers/statistik/angebote.xlsx` (main): `offers.view, offers.analytics` | [OfferTypeStatisticsController.exportOffers](../../app/Http/Controller/OfferTypeStatisticsController.php#L69)<br>Benutzeraktion / Funktion |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.offer_type_statistics.index` | `GET /admin/offers/statistik` (main): `offers.view, offers.analytics` | [OfferTypeStatisticsController.index](../../app/Http/Controller/OfferTypeStatisticsController.php#L15)<br>Benutzeraktion / Funktion |
| Angebotsauswertung anzeigen<br>`action.offer_type_statistics.offers` | `GET /admin/offers/statistik/angebote` (main): `offers.view, offers.analytics` | [OfferTypeStatisticsController.offers](../../app/Http/Controller/OfferTypeStatisticsController.php#L44)<br>Benutzeraktion / Funktion |

## Angebotsübersicht und lesende Detailansicht

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.offer_read.index` | `GET /admin/offers` (main): `@login` | [OfferReadController.index](../../app/Http/Controller/OfferReadController.php#L20)<br>Benutzeraktion / Funktion |
| Detailansicht öffnen<br>`action.offer_read.show` | `GET /admin/offers/show` (main): `@login` | [OfferReadController.show](../../app/Http/Controller/OfferReadController.php#L48)<br>Benutzeraktion / Funktion |

## Anmeldung und Geräte

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Gerät koppeln<br>`action.authentication.device_pairing` | `GET/POST /admin/device-pairing` (main): `@public` | [AuthenticationController.devicePairing](../../app/Http/Controller/AuthenticationController.php#L41)<br>Öffentlich/Authentifizierung |
| Einladungsanmeldung durchführen<br>`action.authentication.invite_login` | `GET/POST /admin/login/invite` (main): `@public` | [AuthenticationController.inviteLogin](../../app/Http/Controller/AuthenticationController.php#L33)<br>Öffentlich/Authentifizierung |
| Abmelden<br>`action.authentication.logout` | `GET /admin/logout` (main): `@login` | [AuthenticationController.logout](../../app/Http/Controller/AuthenticationController.php#L27)<br>Benutzeraktion / Funktion |
| Microsoft-Anmeldung zurücknehmen<br>`action.authentication.microsoft_callback` | `GET /admin/login/microsoft/callback` (main): `@public` | [AuthenticationController.microsoftCallback](../../app/Http/Controller/AuthenticationController.php#L19)<br>Öffentlich/Authentifizierung |
| Microsoft-Anmeldung starten<br>`action.authentication.microsoft_start` | `GET /admin/login/microsoft/start` (main): `@public` | [AuthenticationController.microsoftStart](../../app/Http/Controller/AuthenticationController.php#L15)<br>Öffentlich/Authentifizierung |
| Zweiten Anmeldefaktor prüfen<br>`action.authentication.two_factor` | `GET /admin/2fa` (main): `@public` | [AuthenticationController.twoFactor](../../app/Http/Controller/AuthenticationController.php#L26)<br>Öffentlich/Authentifizierung |

## Arbeitsmandant und Mandantenwechsel

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.tenant_workspace.index` | `GET /admin/tenant-home` (main): `@login`<br>`POST /admin/tenant-switch` (main): `@login` | [TenantWorkspaceController.index](../../app/Http/Controller/TenantWorkspaceController.php#L11)<br>Benutzeraktion / Funktion |

## Ausschreibungen

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Freigabeübersicht öffnen<br>`action.tender.approval` | `GET /admin/tenders/approval` (main): `tenders.view` | [TenderController.approval](../../app/Http/Controller/TenderController.php#L254)<br>Benutzeraktion / Funktion |
| Neu anlegen<br>`action.tender.create` | `GET/POST /admin/tenders/create` (main): `tenders.edit` | [TenderController.create](../../app/Http/Controller/TenderController.php#L125)<br>Benutzeraktion / Funktion |
| Zugangsdaten offenlegen<br>`action.tender.credentials` | `POST /admin/tenders/credentials` (main): `tenders.view, tenders.credentials.reveal` | [TenderController.credentials](../../app/Http/Controller/TenderController.php#L205)<br>Benutzeraktion / Funktion |
| Löschen<br>`action.tender.delete` | `POST /admin/tenders/delete` (main): `@superadmin, tenders.edit` | [TenderController.delete](../../app/Http/Controller/TenderController.php#L231)<br>Benutzeraktion / Funktion |
| Dokument löschen<br>`action.tender.document_delete` | `POST /admin/tenders/document-delete` (main): `tenders.edit` | [TenderController.documentDelete](../../app/Http/Controller/TenderController.php#L615)<br>Benutzeraktion / Funktion |
| Dokument herunterladen<br>`action.tender.document_download` | `GET /admin/tenders/document-download` (main): `tenders.view` | [TenderController.documentDownload](../../app/Http/Controller/TenderController.php#L935)<br>Benutzeraktion / Funktion |
| Dokumentgruppe gesammelt herunterladen<br>`action.tender.document_group_download` | `GET /admin/tenders/document-group-download` (main): `tenders.view` | [TenderController.documentGroupDownload](../../app/Http/Controller/TenderController.php#L942)<br>Benutzeraktion / Funktion |
| Dokument ins Portal hochladen<br>`action.tender.document_portal_upload` | `POST /admin/tenders/document-portal-upload` (main): `tenders.edit` | [TenderController.documentPortalUpload](../../app/Http/Controller/TenderController.php#L315)<br>Benutzeraktion / Funktion |
| Dokument hochladen<br>`action.tender.document_upload` | `POST /admin/tenders/document-upload` (main): `tenders.edit` | [TenderController.documentUpload](../../app/Http/Controller/TenderController.php#L327)<br>Benutzeraktion / Funktion |
| Bearbeiten<br>`action.tender.edit` | `GET/POST /admin/tenders/edit` (main): `tenders.edit` | [TenderController.edit](../../app/Http/Controller/TenderController.php#L164)<br>Benutzeraktion / Funktion |
| Ergebnisdokument-Versand vorbereiten<br>`action.tender.final_documents_mail` | `GET /admin/tenders/final-documents-mail` (main): `tenders.view` | [TenderController.finalDocumentsMail](../../app/Http/Controller/TenderController.php#L269)<br>Benutzeraktion / Funktion |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.tender.index` | `GET /admin/tenders` (main): `tenders.view` | [TenderController.index](../../app/Http/Controller/TenderController.php#L13)<br>Benutzeraktion / Funktion |
| Nachrichtenanhang herunterladen<br>`action.tender.message_attachment_download` | `GET /admin/tenders/message-attachment-download` (main): `tenders.view` | [TenderController.messageAttachmentDownload](../../app/Http/Controller/TenderController.php#L1001)<br>Benutzeraktion / Funktion |
| Interne Notiz erstellen<br>`action.tender.note_create` | `POST /admin/tenders/note-create` (main): `tenders.edit` | [TenderController.noteCreate](../../app/Http/Controller/TenderController.php#L343)<br>Benutzeraktion / Funktion |
| Notiz löschen<br>`action.tender.note_delete` | `POST /admin/tenders/note-delete` (main): `tenders.edit` | [TenderController.noteDelete](../../app/Http/Controller/TenderController.php#L496)<br>Benutzeraktion / Funktion |
| Notizbearbeitung öffnen<br>`action.tender.note_edit` | `GET /admin/tenders/note-edit` (main): `tenders.edit` | [TenderController.noteEdit](../../app/Http/Controller/TenderController.php#L337)<br>Benutzeraktion / Funktion |
| Notizbild anzeigen<br>`action.tender.note_image` | `GET /admin/tenders/note-image` (main): `tenders.view` | [TenderController.noteImage](../../app/Http/Controller/TenderController.php#L591)<br>Benutzeraktion / Funktion |
| Notizbild hochladen<br>`action.tender.note_image_upload` | `POST /admin/tenders/note-image-upload` (main): `tenders.edit` | [TenderController.noteImageUpload](../../app/Http/Controller/TenderController.php#L539)<br>Benutzeraktion / Funktion |
| Notiz ändern<br>`action.tender.note_update` | `POST /admin/tenders/note-update` (main): `tenders.edit` | [TenderController.noteUpdate](../../app/Http/Controller/TenderController.php#L400)<br>Benutzeraktion / Funktion |
| Ergebnisdokument über öffentlichen Link herunterladen<br>`action.tender.public_final_document` | `GET /tender/final-document` (main): `@public`<br>`GET /ausschreibung/ergebnisdokument` (main): `@public` | [TenderController.publicFinalDocument](../../app/Http/Controller/TenderController.php#L1070)<br>Öffentlich/Authentifizierung |
| Ergebnisdokumente im öffentlichen Portal anzeigen<br>`action.tender.public_final_documents` | `GET /tender/final-documents` (main): `@public`<br>`GET /ausschreibung/ergebnisdokumente` (main): `@public` | [TenderController.publicFinalDocuments](../../app/Http/Controller/TenderController.php#L1061)<br>Öffentlich/Authentifizierung |
| Informationsdokument über öffentlichen Link öffnen<br>`action.tender.public_info_document` | `GET /tender/info-document` (main): `@public`<br>`GET /ausschreibung/info-dokument` (main): `@public` | [TenderController.publicInfoDocument](../../app/Http/Controller/TenderController.php#L1036)<br>Öffentlich/Authentifizierung |
| Öffentliche Ausschreibungsanfrage öffnen / beantworten<br>`action.tender.public_request` | `GET/POST /tender/request` (main): `@public`<br>`GET/POST /ausschreibung/anfrage` (main): `@public` | [TenderController.publicRequest](../../app/Http/Controller/TenderController.php#L1012)<br>Öffentlich/Authentifizierung |
| Öffentlichen Anfrageanhang herunterladen<br>`action.tender.public_request_attachment` | `GET /tender/request-attachment` (main): `@public`<br>`GET /ausschreibung/anhang` (main): `@public` | [TenderController.publicRequestAttachment](../../app/Http/Controller/TenderController.php#L1050)<br>Öffentlich/Authentifizierung |
| Öffentliches Anfragedokument herunterladen<br>`action.tender.public_request_document` | `GET /tender/request-document` (main): `@public`<br>`GET /ausschreibung/dokument` (main): `@public` | [TenderController.publicRequestDocument](../../app/Http/Controller/TenderController.php#L1025)<br>Öffentlich/Authentifizierung |
| Erinnerung löschen<br>`action.tender.reminder_delete` | `POST /admin/tenders/reminder-delete` (main): `tenders.edit` | [TenderController.reminderDelete](../../app/Http/Controller/TenderController.php#L921)<br>Benutzeraktion / Funktion |
| Erinnerung speichern<br>`action.tender.reminder_save` | `POST /admin/tenders/reminder-save` (main): `tenders.edit` | [TenderController.reminderSave](../../app/Http/Controller/TenderController.php#L882)<br>Benutzeraktion / Funktion |
| Erinnerungen automatisch verarbeiten<br>`action.tender.reminders_cron` | `GET /cron/tender-reminders` (main): `@public` | [TenderController.remindersCron](../../app/Http/Controller/TenderController.php#L1077)<br>Dienst/Job |
| Ausschreibungsanfrage erstellen<br>`action.tender.request_create` | `POST /admin/tenders/request-create` (main): `tenders.edit` | [TenderController.requestCreate](../../app/Http/Controller/TenderController.php#L650)<br>Benutzeraktion / Funktion |
| Ausschreibungsanfrage löschen<br>`action.tender.request_delete` | `POST /admin/tenders/request-delete` (main): `tenders.edit` | [TenderController.requestDelete](../../app/Http/Controller/TenderController.php#L722)<br>Benutzeraktion / Funktion |
| Anfragedokumente ändern<br>`action.tender.request_documents_update` | `POST /admin/tenders/request-documents-update` (main): `tenders.edit` | [TenderController.requestDocumentsUpdate](../../app/Http/Controller/TenderController.php#L832)<br>Benutzeraktion / Funktion |
| Nachricht zur Ausschreibungsanfrage senden<br>`action.tender.request_message` | `POST /admin/tenders/request-message` (main): `tenders.edit` | [TenderController.requestMessage](../../app/Http/Controller/TenderController.php#L846)<br>Benutzeraktion / Funktion |
| Ausschreibungsanfrage erneut senden<br>`action.tender.request_resend` | `POST /admin/tenders/request-resend` (main): `tenders.edit` | [TenderController.requestResend](../../app/Http/Controller/TenderController.php#L707)<br>Benutzeraktion / Funktion |
| Anfrageergebnis erfassen<br>`action.tender.request_result` | `POST /admin/tenders/request-result` (main): `tenders.edit` | [TenderController.requestResult](../../app/Http/Controller/TenderController.php#L866)<br>Benutzeraktion / Funktion |
| Ausschreibungsanfrage ändern<br>`action.tender.request_update` | `POST /admin/tenders/request-update` (main): `tenders.edit` | [TenderController.requestUpdate](../../app/Http/Controller/TenderController.php#L794)<br>Benutzeraktion / Funktion |
| Freigabe versenden<br>`action.tender.send_approval` | `POST /admin/tenders/send-approval` (main): `tenders.edit` | [TenderController.sendApproval](../../app/Http/Controller/TenderController.php#L260)<br>Benutzeraktion / Funktion |
| Ergebnisdokumente versenden<br>`action.tender.send_final_documents` | `POST /admin/tenders/send-final-documents` (main): `tenders.edit` | [TenderController.sendFinalDocuments](../../app/Http/Controller/TenderController.php#L291)<br>Benutzeraktion / Funktion |
| Kundenlinks zum genehmigten Paket ansehen und verwalten<br>`tenders.public_link` | `GET/POST /system/tenders/public-links` (main): `tenders.view`; Anlage/Widerruf zusätzlich global `tenders.edit`, Ausschreibungs-Schreibrecht, Dokumentleserecht und Scope Stufe 3 | [TenantTenderPublicLinkController](../../app/Http/Controller/TenantTenderPublicLinkController.php)<br>Konfigurierbare Mandantenfunktion ohne automatische Rollenvergabe |
| Genehmigtes Paket über Bearer-Link öffnen/herunterladen | `GET /tender/package`, `POST /tender/package-access` und `GET /tender/package-download` (main): `@public`; Token im URL-Fragment, POST-Austausch gegen kurze Sessionfreigabe, zusätzlich Link-ID, Mandantendomain, Ablauf und Widerruf | [TenantTenderPublicLinkController](../../app/Http/Controller/TenantTenderPublicLinkController.php)<br>Öffentliche Freigabegrenze, kein Mitarbeiterrecht |
| Detailansicht öffnen<br>`action.tender.show` | `GET /admin/tenders/show` (main): `tenders.view` | [TenderController.show](../../app/Http/Controller/TenderController.php#L111)<br>Benutzeraktion / Funktion |
| Statuskatalog verwalten<br>`action.tender.status_settings` | `GET /admin/settings/tender-statuses` (main): `tenders.view, offers.templates`<br>`POST /admin/settings/tender-statuses` (main): `tenders.view, tenders.edit, offers.templates` | [TenderController.statusSettings](../../app/Http/Controller/TenderController.php#L1083)<br>Benutzeraktion / Funktion |

## Ausschreibungskategorien

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.tender_category_settings.index` | `GET /admin/settings/tender-categories` (main): `tenders.view, offers.templates`<br>`POST /admin/settings/tender-categories` (main): `tenders.view, tenders.edit, offers.templates` | [TenderCategorySettingsController.index](../../app/Http/Controller/TenderCategorySettingsController.php#L12)<br>Benutzeraktion / Funktion |

## Ausschreibungsportale und Zugangsdaten

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Zugangsdaten offenlegen<br>`action.tender_portal.credentials` | `POST /admin/tenders/portals/credentials` (main): `tenders.view, tenders.credentials.reveal` | [TenderPortalController.credentials](../../app/Http/Controller/TenderPortalController.php#L63)<br>Benutzeraktion / Funktion |
| Kunden auswählen<br>`action.tender_portal.customers` | `GET /admin/tenders/portals/customers` (main): `tenders.view` | [TenderPortalController.customers](../../app/Http/Controller/TenderPortalController.php#L45)<br>Benutzeraktion / Funktion |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.tender_portal.index` | `GET /admin/tenders/portals` (main): `tenders.view`<br>`POST /admin/tenders/portals` (main): `tenders.view, tenders.edit` | [TenderPortalController.index](../../app/Http/Controller/TenderPortalController.php#L14)<br>Benutzeraktion / Funktion |
| Portal-Anmeldung öffnen<br>`action.tender_portal.login` | `POST /admin/tenders/portals/login` (main): `tenders.view, tenders.edit` | [TenderPortalController.login](../../app/Http/Controller/TenderPortalController.php#L52)<br>Benutzeraktion / Funktion |

## Automatische Kalenderintegration

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Automatischen Verarbeitungslauf ausführen<br>`action.lead_calendar_integration.cron` | `GET /cron/lead-calendar-sync` (main): `@public`<br>`GET /cron/lead-calendar-sync/index.php` (main): `@public`<br>`GET /public/cron/lead-calendar-sync/index.php` (main): `@public` | [LeadCalendarIntegrationController.cron](../../app/Http/Controller/LeadCalendarIntegrationController.php#L31)<br>Öffentlich/Authentifizierung |
| Externe Ereignismeldung empfangen<br>`action.lead_calendar_integration.webhook` | `GET/POST /webhooks/microsoft/lead-calendar` (main): `@public` | [LeadCalendarIntegrationController.webhook](../../app/Http/Controller/LeadCalendarIntegrationController.php#L13)<br>Dienst/Job |

## Außendienst-Zuordnungen und Anträge

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Zuordnungsänderung beantragen<br>`action.sales_assignment.request` | `GET/POST /admin/sales-assignment-requests/create` (main): `@login` | [SalesAssignmentController.request](../../app/Http/Controller/SalesAssignmentController.php#L12)<br>Benutzeraktion / Funktion |
| Prüfung anzeigen / Entscheidung treffen<br>`action.sales_assignment.review` | `GET/POST /admin/sales-assignment-requests` (main): `@login` | [SalesAssignmentController.review](../../app/Http/Controller/SalesAssignmentController.php#L65)<br>Benutzeraktion / Funktion |
| Einstellungen verwalten<br>`action.sales_assignment.settings` | `GET/POST /admin/settings/sales-assignments` (main): `@superadmin` | [SalesAssignmentController.settings](../../app/Http/Controller/SalesAssignmentController.php#L48)<br>Benutzeraktion / Funktion |
| Benutzerspezifische Zuordnungsrechte ändern<br>`action.sales_assignment.user_settings` | `POST /admin/users/sales-assignment-access` (main): `@superadmin, users.manage` | [SalesAssignmentController.userSettings](../../app/Http/Controller/SalesAssignmentController.php#L33)<br>Benutzeraktion / Funktion |

## Backup-Berichte

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Versenden<br>`action.backup_report.send` | `GET /cron/backup-report` (main): `@public` | [BackupReportController.send](../../app/Http/Controller/BackupReportController.php#L15)<br>Dienst/Job |

## Backup-Einstellungen

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.backup_settings.index` | `GET/POST /admin/settings/backups` (main): `@superadmin` | [BackupSettingsController.index](../../app/Http/Controller/BackupSettingsController.php#L13)<br>Benutzeraktion / Funktion |

## Backup-Historie

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.backup_history.index` | `GET /admin/settings/backups/logs` (main): `@superadmin` | [BackupHistoryController.index](../../app/Http/Controller/BackupHistoryController.php#L12)<br>Benutzeraktion / Funktion |

## Benachrichtigungsrechte

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Speichern<br>`action.user_notification_settings.save` | `POST /admin/users/notification-preferences` (main): `users.manage` | [UserNotificationSettingsController.save](../../app/Http/Controller/UserNotificationSettingsController.php#L10)<br>Benutzeraktion / Funktion |

## Benutzer und Rollen

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Bearbeiten<br>`action.user_administration.edit` | `GET/POST /admin/users/edit` (main): `users.manage` | [UserAdministrationController.edit](../../app/Http/Controller/UserAdministrationController.php#L48)<br>Benutzeraktion / Funktion |
| Globale Rolle und Berechtigungen bearbeiten<br>`action.user_administration.edit_role` | `GET/POST /admin/roles/edit` (main): `users.manage` | [UserAdministrationController.editRole](../../app/Http/Controller/UserAdministrationController.php#L59)<br>Benutzeraktion / Funktion |
| Benutzer einladen<br>`action.user_administration.invite` | `GET/POST /admin/users/invite` (main): `users.manage` | [UserAdministrationController.invite](../../app/Http/Controller/UserAdministrationController.php#L72)<br>Benutzeraktion / Funktion |
| Microsoft-Profilfoto anzeigen<br>`action.user_administration.microsoft_photo` | `GET /admin/profile/microsoft-photo` (main): `@login` | [UserAdministrationController.microsoftPhoto](../../app/Http/Controller/UserAdministrationController.php#L78)<br>Benutzeraktion / Funktion |
| Eigenes Profil anzeigen / bearbeiten<br>`action.user_administration.profile` | `GET/POST /admin/profile` (main): `@login` | [UserAdministrationController.profile](../../app/Http/Controller/UserAdministrationController.php#L37)<br>Benutzeraktion / Funktion |
| Vorgänge einem anderen Benutzer zuordnen<br>`action.user_administration.reassign_records` | `GET/POST /admin/users/reassign-records` (main): `users.manage` | [UserAdministrationController.reassignRecords](../../app/Http/Controller/UserAdministrationController.php#L66)<br>Benutzeraktion / Funktion |

## Benutzerzuordnung je Mandant

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.tenant_membership.index` | `GET/POST /admin/settings/tenant-memberships` (main): `@login` | [TenantMembershipController.index](../../app/Http/Controller/TenantMembershipController.php#L11)<br>Benutzeraktion / Funktion |

## Dashboard

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.dashboard.index` | `GET /` (main): `@login`<br>`GET /admin` (main): `@login` | [DashboardController.index](../../app/Http/Controller/DashboardController.php#L13)<br>Benutzeraktion / Funktion |

## Dashboard-Begrüßung und Textgenerierung

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.dashboard_greeting.index` | `GET/POST /admin/settings/dashboard-greetings` (main): `settings.dashboard` | [DashboardGreetingController.index](../../app/Http/Controller/DashboardGreetingController.php#L13)<br>Benutzeraktion / Funktion |

## Datenpflege und Importschnittstellen

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Address0/BMD-Import ausführen<br>`action.data_maintenance.address0_bmd_import` | `POST /admin/system/address0-bmd-import-process` (main): `@superadmin` | [DataMaintenanceController.address0BmdImport](../../app/Http/Controller/DataMaintenanceController.php#L22)<br>Benutzeraktion / Funktion |
| Kundendatenvergleich öffnen<br>`action.data_maintenance.customer_data_compare` | `GET /admin/tools/customer-data-compare` (main): `@superadmin` | [DataMaintenanceController.customerDataCompare](../../app/Http/Controller/DataMaintenanceController.php#L46)<br>Benutzeraktion / Funktion |
| Monatlichen UID-Prüfbericht öffnen<br>`action.data_maintenance.monthly_vat_report` | `GET /admin/settings/monthly-vat-check/report` (main): `@superadmin`<br>`GET /admin/vat-checks/report` (main): `@superadmin` | [DataMaintenanceController.monthlyVatReport](../../app/Http/Controller/DataMaintenanceController.php#L14)<br>Benutzeraktion / Funktion |
| MSSQL-Adresswarteschlange verarbeiten<br>`action.data_maintenance.mssql_queue_worker` | `POST /admin/system/mssql-contacts/queue-worker` (main): `settings.view` | [DataMaintenanceController.mssqlQueueWorker](../../app/Http/Controller/DataMaintenanceController.php#L63)<br>Benutzeraktion / Funktion |

## Designmuster

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Detailansicht öffnen<br>`action.design_pattern.show` | `GET /admin/settings/design-patterns` (main): `settings.design` | [DesignPatternController.show](../../app/Http/Controller/DesignPatternController.php#L10)<br>Benutzeraktion / Funktion |

## Designsystem und Abstände

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Globale Abstände speichern<br>`action.design_system.save_spacing` | `POST /admin/settings/design-system/spacing` (main): `settings.design` | [DesignSystemController.saveSpacing](../../app/Http/Controller/DesignSystemController.php#L26)<br>Benutzeraktion / Funktion |
| Detailansicht öffnen<br>`action.design_system.show` | `GET /admin/settings/design-system` (main): `settings.design` | [DesignSystemController.show](../../app/Http/Controller/DesignSystemController.php#L14)<br>Benutzeraktion / Funktion |

## Diagnose und Benutzeransicht

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Build prüfen / Opcode-Cache zurücksetzen<br>`action.system_runtime.build_check` | `GET/POST /admin/system/build-check` (main): `@login` | [SystemRuntimeController.buildCheck](../../app/Http/Controller/SystemRuntimeController.php#L27)<br>Benutzeraktion / Funktion |
| Debug-Modus umschalten<br>`action.system_runtime.debug_mode` | `POST /admin/system/debug-mode` (main): `@login` | [SystemRuntimeController.debugMode](../../app/Http/Controller/SystemRuntimeController.php#L10)<br>Benutzeraktion / Funktion |
| Benutzeransicht übernehmen<br>`action.system_runtime.impersonate` | `GET/POST /admin/system/impersonate` (main): `@superadmin` | [SystemRuntimeController.impersonate](../../app/Http/Controller/SystemRuntimeController.php#L39)<br>Benutzeraktion / Funktion |
| Benutzeransicht beenden<br>`action.system_runtime.stop_impersonation` | `GET /admin/system/impersonate/stop` (main): `@login` | [SystemRuntimeController.stopImpersonation](../../app/Http/Controller/SystemRuntimeController.php#L51)<br>Benutzeraktion / Funktion |

## E-Mail-Import in Leads

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Importieren<br>`action.lead_email_import.import` | `POST /admin/leads/email-import` (main): `customers.edit` | [LeadEmailImportController.import](../../app/Http/Controller/LeadEmailImportController.php#L15)<br>Benutzeraktion / Funktion |
| Detailansicht öffnen<br>`action.lead_email_import.show` | `GET /admin/leads/email-import` (main): `customers.edit` | [LeadEmailImportController.show](../../app/Http/Controller/LeadEmailImportController.php#L14)<br>Benutzeraktion / Funktion |

## Eigene Signatur

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.user_signature.index` | `GET/POST /admin/signature` (main): `@login` | [UserSignatureController.index](../../app/Http/Controller/UserSignatureController.php#L11)<br>Benutzeraktion / Funktion |

## Externer Lead-Versand

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Versenden<br>`action.lead_external_mail.send` | `POST /admin/leads/send-external` (main): `offers.mail` | [LeadExternalMailController.send](../../app/Http/Controller/LeadExternalMailController.php#L11)<br>Benutzeraktion / Funktion |
| Detailansicht öffnen<br>`action.lead_external_mail.show` | `GET /admin/leads/send-external` (main): `offers.mail` | [LeadExternalMailController.show](../../app/Http/Controller/LeadExternalMailController.php#L10)<br>Benutzeraktion / Funktion |

## Firmenkontaktdaten

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.company_contact_settings.index` | `GET/POST /admin/settings/company-contact` (main): `offers.templates` | [CompanyContactSettingsController.index](../../app/Http/Controller/CompanyContactSettingsController.php#L11)<br>Benutzeraktion / Funktion |

## Gestaltung und Aktionsfarben

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Zur Dokumentgestaltung wechseln<br>`action.design_settings.documents_redirect` | `GET/POST /admin/settings/documents` (main): `settings.design` | [DesignSettingsController.documentsRedirect](../../app/Http/Controller/DesignSettingsController.php#L137)<br>Benutzeraktion / Funktion |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.design_settings.index` | `GET/POST /admin/settings/design` (main): `settings.design` | [DesignSettingsController.index](../../app/Http/Controller/DesignSettingsController.php#L87)<br>Benutzeraktion / Funktion |
| Aktionsfarben verwalten<br>`action.design_settings.project_colors` | `GET/POST /admin/settings/project-colors` (main): `offers.templates` | [DesignSettingsController.projectColors](../../app/Http/Controller/DesignSettingsController.php#L144)<br>Benutzeraktion / Funktion |

## Hilfe

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Hilfeartikel öffnen<br>`action.help.article` | `GET /admin/help/article` (main): `@login` | [HelpController.article](../../app/Http/Controller/HelpController.php#L32)<br>Benutzeraktion / Funktion |
| Hilfedatei abrufen<br>`action.help.asset` | `GET /admin/help/asset` (main): `@login` | [HelpController.asset](../../app/Http/Controller/HelpController.php#L20)<br>Benutzeraktion / Funktion |
| Kontextbezogene Hilfe öffnen<br>`action.help.context` | `GET /admin/help/context` (main): `@login` | [HelpController.context](../../app/Http/Controller/HelpController.php#L11)<br>Benutzeraktion / Funktion |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.help.index` | `GET /admin/help` (main): `@login` | [HelpController.index](../../app/Http/Controller/HelpController.php#L40)<br>Benutzeraktion / Funktion |

## Hintergrundjobs

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Address0/BMD-Import ausführen<br>`action.system_cron.address0_bmd_import` | `GET /cron/address0-bmd-import` (main): `@public`<br>`GET /cron/address0-bmd-import/index.php` (main): `@public`<br>`GET /public/cron/address0-bmd-import/index.php` (main): `@public` | [SystemCronController.address0BmdImport](../../app/Http/Controller/SystemCronController.php#L19)<br>Öffentlich/Authentifizierung |
| Kontaktdaten-Vervollständigung ausführen / konfigurieren<br>`action.system_cron.contact_data_completion` | `GET /cron/contact-data-completion` (main): `@public`<br>`GET /cron/contact-data-completion/index.php` (main): `@public`<br>`GET /public/cron/contact-data-completion/index.php` (main): `@public` | [SystemCronController.contactDataCompletion](../../app/Http/Controller/SystemCronController.php#L20)<br>Öffentlich/Authentifizierung |
| Lead-Benachrichtigungen verarbeiten<br>`action.system_cron.lead_notifications` | `GET /cron/lead-notifications` (main): `@public`<br>`GET /cron/lead-notifications/index.php` (main): `@public`<br>`GET /public/cron/lead-notifications/index.php` (main): `@public` | [SystemCronController.leadNotifications](../../app/Http/Controller/SystemCronController.php#L30)<br>Öffentlich/Authentifizierung |
| Monatliche UID-Prüfung konfigurieren<br>`action.system_cron.monthly_vat_check` | `GET /cron/monthly-vat-check` (main): `@public`<br>`GET /cron/monthly-vat-check/index.php` (main): `@public`<br>`GET /public/cron/monthly-vat-check/index.php` (main): `@public` | [SystemCronController.monthlyVatCheck](../../app/Http/Controller/SystemCronController.php#L17)<br>Öffentlich/Authentifizierung |
| UID-Prüfungsfortschritt verarbeiten<br>`action.system_cron.monthly_vat_progress` | `GET /admin/dashboard/monthly-vat-progress` (main): `@superadmin` | [SystemCronController.monthlyVatProgress](../../app/Http/Controller/SystemCronController.php#L41)<br>Benutzeraktion / Funktion |
| MSSQL-Adressjobs ausführen<br>`action.system_cron.mssql_address_jobs` | `GET /cron/mssql-address-jobs` (main): `@public`<br>`GET /cron/mssql-address-jobs/index.php` (main): `@public`<br>`GET /public/cron/mssql-address-jobs/index.php` (main): `@public` | [SystemCronController.mssqlAddressJobs](../../app/Http/Controller/SystemCronController.php#L18)<br>Öffentlich/Authentifizierung |
| Vertriebs-Erinnerungen verarbeiten<br>`action.system_cron.sales_reminders` | `GET /cron/sales-reminders` (main): `@public`<br>`GET /cron/sales-reminders/index.php` (main): `@public`<br>`GET /public/cron/sales-reminders/index.php` (main): `@public` | [SystemCronController.salesReminders](../../app/Http/Controller/SystemCronController.php#L39)<br>Öffentlich/Authentifizierung |
| Shipping.net-Firmenabgleich starten<br>`action.system_cron.shippingnet_companies` | `GET /cron/shippingnet-companies` (main): `@public`<br>`GET /cron/shippingnet-companies/index.php` (main): `@public`<br>`GET /public/cron/shippingnet-companies/index.php` (main): `@public` | [SystemCronController.shippingnetCompanies](../../app/Http/Controller/SystemCronController.php#L15)<br>Öffentlich/Authentifizierung |
| Shipping.net-Warteschlange verarbeiten<br>`action.system_cron.shippingnet_companies_worker` | `GET /cron/shippingnet-companies-worker` (main): `@public`<br>`GET /cron/shippingnet-companies-worker/index.php` (main): `@public`<br>`GET /public/cron/shippingnet-companies-worker/index.php` (main): `@public` | [SystemCronController.shippingnetCompaniesWorker](../../app/Http/Controller/SystemCronController.php#L16)<br>Öffentlich/Authentifizierung |
| Portal-Erinnerungen verarbeiten<br>`action.system_cron.tender_portal_reminders` | `GET /cron/tender-portal-reminders` (main): `@public` | [SystemCronController.tenderPortalReminders](../../app/Http/Controller/SystemCronController.php#L21)<br>Dienst/Job |

## Intermodal-Einstellungen

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.intermodal_settings.index` | `GET/POST /admin/settings/intermodal` (main): `offers.templates` | [IntermodalSettingsController.index](../../app/Http/Controller/IntermodalSettingsController.php#L40)<br>Benutzeraktion / Funktion |
| Intermodal-Vorschlag abrufen<br>`action.intermodal_settings.proposal` | `GET /admin/settings/intermodal/proposal` (main): `offers.templates` | [IntermodalSettingsController.proposal](../../app/Http/Controller/IntermodalSettingsController.php#L26)<br>Benutzeraktion / Funktion |
| Intermodal-Vorlage abrufen<br>`action.intermodal_settings.template` | `GET /admin/settings/intermodal/template` (main): `offers.templates` | [IntermodalSettingsController.template](../../app/Http/Controller/IntermodalSettingsController.php#L16)<br>Benutzeraktion / Funktion |

## Intermodal-Suche und Karten

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Geokoordinaten ermitteln<br>`action.intermodal.geocode` | `GET /admin/intermodal/geocode` (main): `offers.edit` | [IntermodalController.geocode](../../app/Http/Controller/IntermodalController.php#L39)<br>Benutzeraktion / Funktion |
| PDF-Kartendiagnose ausführen<br>`action.intermodal.pdf_map_diagnostics` | `GET /admin/intermodal/pdf-map-diagnostics` (main): `offers.edit` | [IntermodalController.pdfMapDiagnostics](../../app/Http/Controller/IntermodalController.php#L53)<br>Benutzeraktion / Funktion |
| Orte suchen<br>`action.intermodal.place_search` | `GET /admin/intermodal/place-search` (main): `offers.edit` | [IntermodalController.placeSearch](../../app/Http/Controller/IntermodalController.php#L10)<br>Benutzeraktion / Funktion |
| Straßenroute berechnen<br>`action.intermodal.road_route` | `GET /admin/intermodal/road-route` (main): `offers.edit` | [IntermodalController.roadRoute](../../app/Http/Controller/IntermodalController.php#L24)<br>Benutzeraktion / Funktion |

## Interne Transportanfragen

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Neu anlegen<br>`action.internal_transport_request.create` | `GET/POST /admin/transport-requests/create` (main): `customers.view, customers.edit, offers.mail` | [InternalTransportRequestController.create](../../app/Http/Controller/InternalTransportRequestController.php#L31)<br>Benutzeraktion / Funktion |
| Kunden auswählen<br>`action.internal_transport_request.customers` | `GET /admin/transport-requests/customers` (main): `customers.view, customers.edit, offers.mail` | [InternalTransportRequestController.customers](../../app/Http/Controller/InternalTransportRequestController.php#L18)<br>Benutzeraktion / Funktion |

## Interner Lead-Versand

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Versenden<br>`action.lead_internal_mail.send` | `POST /admin/leads/send-internal` (main): `offers.mail` | [LeadInternalMailController.send](../../app/Http/Controller/LeadInternalMailController.php#L11)<br>Benutzeraktion / Funktion |
| Detailansicht öffnen<br>`action.lead_internal_mail.show` | `GET /admin/leads/send-internal` (main): `offers.mail` | [LeadInternalMailController.show](../../app/Http/Controller/LeadInternalMailController.php#L10)<br>Benutzeraktion / Funktion |

## Kommunikation und Kundenportal-Einstellungen

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Kontaktdaten-Vervollständigung ausführen / konfigurieren<br>`action.communication_settings.contact_data_completion` | `GET/POST /admin/settings/contact-data-completion` (main): `@superadmin` | [CommunicationSettingsController.contactDataCompletion](../../app/Http/Controller/CommunicationSettingsController.php#L44)<br>Benutzeraktion / Funktion |
| Kundenportal konfigurieren<br>`action.communication_settings.customer_portal` | `GET/POST /admin/settings/customer-portal` (main): `offers.templates` | [CommunicationSettingsController.customerPortal](../../app/Http/Controller/CommunicationSettingsController.php#L14)<br>Benutzeraktion / Funktion |
| Vervollständigungsbericht öffnen<br>`action.communication_settings.report_contact_data_completion` | `POST /admin/settings/contact-data-completion/report-to-me` (main): `@superadmin` | [CommunicationSettingsController.reportContactDataCompletion](../../app/Http/Controller/CommunicationSettingsController.php#L109)<br>Benutzeraktion / Funktion |
| Vervollständigungslauf starten<br>`action.communication_settings.run_contact_data_completion` | `POST /admin/settings/contact-data-completion/run` (main): `@superadmin` | [CommunicationSettingsController.runContactDataCompletion](../../app/Http/Controller/CommunicationSettingsController.php#L91)<br>Benutzeraktion / Funktion |
| Vervollständigung testen<br>`action.communication_settings.test_contact_data_completion` | `POST /admin/settings/contact-data-completion/test` (main): `@superadmin` | [CommunicationSettingsController.testContactDataCompletion](../../app/Http/Controller/CommunicationSettingsController.php#L100)<br>Benutzeraktion / Funktion |

## Kunden-Tags

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.customer_tag.index` | `GET/POST /admin/settings/customer-tags` (main): `customer_tags.manage` | [CustomerTagController.index](../../app/Http/Controller/CustomerTagController.php#L15)<br>Benutzeraktion / Funktion |

## Kundenabgleich und Datenimporte

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Daten analysieren<br>`action.customer_reconciliation.analyze` | `POST /admin/tools/customer-reconciliation/analyze` (main): `customer_reconciliation.run` | [CustomerReconciliationController.analyze](../../app/Http/Controller/CustomerReconciliationController.php#L62)<br>Benutzeraktion / Funktion |
| Geprüfte Änderungen übernehmen<br>`action.customer_reconciliation.apply` | `POST /admin/tools/customer-reconciliation/apply` (main): `customer_reconciliation.run` | [CustomerReconciliationController.apply](../../app/Http/Controller/CustomerReconciliationController.php#L131)<br>Benutzeraktion / Funktion |
| Datei herunterladen<br>`action.customer_reconciliation.download` | `GET /admin/tools/customer-reconciliation/download` (main): `customer_reconciliation.view` | [CustomerReconciliationController.download](../../app/Http/Controller/CustomerReconciliationController.php#L154)<br>Benutzeraktion / Funktion |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.customer_reconciliation.index` | `GET /admin/tools/customer-reconciliation` (main): `customer_reconciliation.view` | [CustomerReconciliationController.index](../../app/Http/Controller/CustomerReconciliationController.php#L20)<br>Benutzeraktion / Funktion |
| Feldzuordnung bearbeiten<br>`action.customer_reconciliation.map` | `GET /admin/tools/customer-reconciliation/map` (main): `customer_reconciliation.run` | [CustomerReconciliationController.map](../../app/Http/Controller/CustomerReconciliationController.php#L50)<br>Benutzeraktion / Funktion |
| Verarbeitung ausführen<br>`action.customer_reconciliation.process` | `POST /admin/tools/customer-reconciliation/process` (main): `customer_reconciliation.run` | [CustomerReconciliationController.process](../../app/Http/Controller/CustomerReconciliationController.php#L95)<br>Benutzeraktion / Funktion |
| Verarbeitungsfortschritt abrufen<br>`action.customer_reconciliation.progress` | `GET /admin/tools/customer-reconciliation/progress` (main): `customer_reconciliation.view` | [CustomerReconciliationController.progress](../../app/Http/Controller/CustomerReconciliationController.php#L81)<br>Benutzeraktion / Funktion |
| Prüfung anzeigen / Entscheidung treffen<br>`action.customer_reconciliation.review` | `GET /admin/tools/customer-reconciliation/review` (main): `customer_reconciliation.view` | [CustomerReconciliationController.review](../../app/Http/Controller/CustomerReconciliationController.php#L114)<br>Benutzeraktion / Funktion |
| Datei hochladen<br>`action.customer_reconciliation.upload` | `POST /admin/tools/customer-reconciliation/upload` (main): `customer_reconciliation.run` | [CustomerReconciliationController.upload](../../app/Http/Controller/CustomerReconciliationController.php#L36)<br>Benutzeraktion / Funktion |

## Kundenadressen

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Löschen<br>`action.customer_address.delete` | `POST /admin/customer-address/delete` (main): `customers.edit` | [CustomerAddressController.delete](../../app/Http/Controller/CustomerAddressController.php#L13)<br>Benutzeraktion / Funktion |
| Bearbeiten<br>`action.customer_address.edit` | `GET/POST /admin/customer-address/edit` (main): `customers.edit` | [CustomerAddressController.edit](../../app/Http/Controller/CustomerAddressController.php#L35)<br>Benutzeraktion / Funktion |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.customer_address.index` | `GET /admin/customer-addresses` (main): `customers.view` | [CustomerAddressController.index](../../app/Http/Controller/CustomerAddressController.php#L40)<br>Benutzeraktion / Funktion |
| Suchen / Datensatz auswählen<br>`action.customer_address.search` | `GET /admin/customer-addresses/search` (main): `customers.view` | [CustomerAddressController.search](../../app/Http/Controller/CustomerAddressController.php#L81)<br>Benutzeraktion / Funktion |

## Kundenanlage-Protokoll

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.customer_creation_log.index` | `GET /admin/customers/creation-log` (main): `@superadmin` | [CustomerCreationLogController.index](../../app/Http/Controller/CustomerCreationLogController.php#L12)<br>Benutzeraktion / Funktion |

## Kundendokumente und Freigabeportal

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Dokumentaktion ausführen (Freigabe / Widerruf / Prüfung / interner Versand)<br>`action.customer_document.action` | `POST /admin/documents/action` (main): `customers.edit` | [CustomerDocumentController.action](../../app/Http/Controller/CustomerDocumentController.php#L396)<br>Benutzeraktion / Funktion |
| Datei herunterladen<br>`action.customer_document.download` | `GET /admin/documents/download` (main): `customers.view` | [CustomerDocumentController.download](../../app/Http/Controller/CustomerDocumentController.php#L373)<br>Benutzeraktion / Funktion |
| Bearbeiten<br>`action.customer_document.edit` | `GET/POST /admin/documents/edit` (main): `customers.edit` | [CustomerDocumentController.edit](../../app/Http/Controller/CustomerDocumentController.php#L115)<br>Benutzeraktion / Funktion |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.customer_document.index` | `GET /admin/documents` (main): `customers.view` | [CustomerDocumentController.index](../../app/Http/Controller/CustomerDocumentController.php#L17)<br>Benutzeraktion / Funktion |
| Angebote suchen<br>`action.customer_document.offer_search` | `GET /admin/documents/offer-search` (main): `customers.view` | [CustomerDocumentController.offerSearch](../../app/Http/Controller/CustomerDocumentController.php#L69)<br>Benutzeraktion / Funktion |
| PDF öffnen / erzeugen<br>`action.customer_document.pdf` | `GET /admin/documents/pdf` (main): `customers.view` | [CustomerDocumentController.pdf](../../app/Http/Controller/CustomerDocumentController.php#L389)<br>Benutzeraktion / Funktion |
| Datei über öffentlichen Freigabelink herunterladen<br>`action.customer_document.public_download` | `GET /dokument/download` (main): `@public` | [CustomerDocumentController.publicDownload](../../app/Http/Controller/CustomerDocumentController.php#L582)<br>Öffentlich/Authentifizierung |
| Öffentliches Dokumentportal öffnen<br>`action.customer_document.public_portal` | `GET /dokument` (main): `@public` | [CustomerDocumentController.publicPortal](../../app/Http/Controller/CustomerDocumentController.php#L575)<br>Öffentlich/Authentifizierung |
| Detailansicht öffnen<br>`action.customer_document.show` | `GET /admin/documents/show` (main): `customers.view` | [CustomerDocumentController.show](../../app/Http/Controller/CustomerDocumentController.php#L275)<br>Benutzeraktion / Funktion |
| Datei hochladen<br>`action.customer_document.upload` | `POST /admin/documents/upload` (main): `customers.edit` | [CustomerDocumentController.upload](../../app/Http/Controller/CustomerDocumentController.php#L301)<br>Benutzeraktion / Funktion |

## Kundenkontakte und Adressbuch

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Adressbuch-Abgleich anzeigen<br>`action.customer_contact.address_book` | `GET /admin/address-book-sync` (main): `customers.view` | [CustomerContactController.addressBook](../../app/Http/Controller/CustomerContactController.php#L21)<br>Benutzeraktion / Funktion |
| Adressbuch-Warteschlange automatisch verarbeiten<br>`action.customer_contact.address_book_queue_cron` | `GET /cron/customer-contact-address-book-sync` (main): `@public`<br>`GET /cron/customer-contact-address-book-sync/index.php` (main): `@public`<br>`GET /public/cron/customer-contact-address-book-sync/index.php` (main): `@public` | [CustomerContactController.addressBookQueueCron](../../app/Http/Controller/CustomerContactController.php#L57)<br>Öffentlich/Authentifizierung |
| Löschen<br>`action.customer_contact.delete` | `POST /admin/customer-contact/delete` (main): `customers.edit` | [CustomerContactController.delete](../../app/Http/Controller/CustomerContactController.php#L405)<br>Benutzeraktion / Funktion |
| Bearbeiten<br>`action.customer_contact.edit` | `GET/POST /admin/customer-contact/edit` (main): `customers.edit` | [CustomerContactController.edit](../../app/Http/Controller/CustomerContactController.php#L172)<br>Benutzeraktion / Funktion |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.customer_contact.index` | `GET /admin/customer-contacts` (main): `customers.view`<br>`POST /admin/customer-contacts` (main): `customers.edit` | [CustomerContactController.index](../../app/Http/Controller/CustomerContactController.php#L110)<br>Benutzeraktion / Funktion |
| Kontaktvorstellung anzeigen / senden<br>`action.customer_contact.introduction` | `GET /admin/customer-contact/introduction` (main): `customers.view`<br>`POST /admin/customer-contact/introduction` (main): `customers.edit` | [CustomerContactController.introduction](../../app/Http/Controller/CustomerContactController.php#L16)<br>Benutzeraktion / Funktion |
| Adressbuch-Warteschlange manuell verarbeiten<br>`action.customer_contact.process_address_book_queue` | `POST /admin/customer-contacts/address-book-process-queue` (main): `customers.view` | [CustomerContactController.processAddressBookQueue](../../app/Http/Controller/CustomerContactController.php#L381)<br>Benutzeraktion / Funktion |
| Suchen / Datensatz auswählen<br>`action.customer_contact.search` | `GET /admin/customer-contacts/search` (main): `customers.view` | [CustomerContactController.search](../../app/Http/Controller/CustomerContactController.php#L467)<br>Benutzeraktion / Funktion |
| Kontakt ins Adressbuch synchronisieren<br>`action.customer_contact.sync_address_book` | `POST /admin/customer-contact/address-book-sync` (main): `customers.view` | [CustomerContactController.syncAddressBook](../../app/Http/Controller/CustomerContactController.php#L332)<br>Benutzeraktion / Funktion |
| Kontakte gesammelt ins Adressbuch synchronisieren<br>`action.customer_contact.sync_all_address_book` | `POST /admin/customer-contacts/address-book-sync-all` (main): `customers.view` | [CustomerContactController.syncAllAddressBook](../../app/Http/Controller/CustomerContactController.php#L358)<br>Benutzeraktion / Funktion |

## Kundenstamm und Kundenzugänge

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Preisliste aktivieren<br>`action.customer.activate_price_list` | `POST /admin/customers/price-lists/activate` (main): `customers.edit` | [CustomerController.activatePriceList](../../app/Http/Controller/CustomerController.php#L165)<br>Benutzeraktion / Funktion |
| Doppelte Adressen bearbeiten<br>`action.customer.address_duplicates` | `POST /admin/customers/address-duplicates` (main): `customers.edit` | [CustomerController.addressDuplicates](../../app/Http/Controller/CustomerController.php#L102)<br>Benutzeraktion / Funktion |
| UID / Umsatzsteuer-ID prüfen<br>`action.customer.check_vat` | `POST /admin/customers/check-vat` (main): `customers.edit` | [CustomerController.checkVat](../../app/Http/Controller/CustomerController.php#L93)<br>Benutzeraktion / Funktion |
| Formular-Preisliste konfigurieren<br>`action.customer.configure_form_price_list` | `POST /admin/customers/price-lists/configure-access` (main): `customers.edit` | [CustomerController.configureFormPriceList](../../app/Http/Controller/CustomerController.php#L170)<br>Benutzeraktion / Funktion |
| Neu anlegen<br>`action.customer.create` | `GET/POST /admin/customers/create` (main): `customers.edit` | [CustomerController.create](../../app/Http/Controller/CustomerController.php#L66)<br>Benutzeraktion / Funktion |
| Bearbeiten<br>`action.customer.edit` | `GET/POST /admin/customers/edit` (main): `customers.edit` | [CustomerController.edit](../../app/Http/Controller/CustomerController.php#L58)<br>Benutzeraktion / Funktion |
| Exportieren<br>`action.customer.export` | `GET /admin/customers/export` (main): `customers.view` | [CustomerController.export](../../app/Http/Controller/CustomerController.php#L214)<br>Benutzeraktion / Funktion |
| Kundenpreisliste erzeugen<br>`action.customer.generate_price_list` | `POST /admin/customers/price-lists/generate` (main): `customers.edit` | [CustomerController.generatePriceList](../../app/Http/Controller/CustomerController.php#L160)<br>Benutzeraktion / Funktion |
| Kundenzugang erstellen<br>`action.customer.generate_request_access` | `POST /admin/customers/request-access/generate` (main): `customers.edit` | [CustomerController.generateRequestAccess](../../app/Http/Controller/CustomerController.php#L130)<br>Benutzeraktion / Funktion |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.customer.index` | `GET /admin/customers` (main): `customers.view` | [CustomerController.index](../../app/Http/Controller/CustomerController.php#L205)<br>Benutzeraktion / Funktion |
| Ladungssicherungsbild abrufen<br>`action.customer.load_securing_image` | `GET /admin/load-securing/image` (main): `@login` | [CustomerController.loadSecuringImage](../../app/Http/Controller/CustomerController.php#L190)<br>Benutzeraktion / Funktion |
| Kundenlogo abrufen<br>`action.customer.logo` | `GET /admin/customers/logo` (main): `customers.view` | [CustomerController.logo](../../app/Http/Controller/CustomerController.php#L185)<br>Benutzeraktion / Funktion |
| Kundenbezogene Angebotsauswertung öffnen<br>`action.customer.offer_analysis` | `GET /admin/customers/offer-analysis` (main): `offers.analytics` | [CustomerController.offerAnalysis](../../app/Http/Controller/CustomerController.php#L49)<br>Benutzeraktion / Funktion |
| Kunde anhand Telefonnummer öffnen<br>`action.customer.open_by_phone` | `GET /admin/customers/open-by-phone` (main): `customers.view` | [CustomerController.openByPhone](../../app/Http/Controller/CustomerController.php#L175)<br>Benutzeraktion / Funktion |
| Standard-Ansprechpartner für Angebote speichern<br>`action.customer.save_default_offer_contacts` | `POST /admin/customers/default-offer-contacts` (main): `customers.edit` | [CustomerController.saveDefaultOfferContacts](../../app/Http/Controller/CustomerController.php#L116)<br>Benutzeraktion / Funktion |
| Suchen / Datensatz auswählen<br>`action.customer.search` | `GET /admin/customers/search` (main): `customers.view` | [CustomerController.search](../../app/Http/Controller/CustomerController.php#L180)<br>Benutzeraktion / Funktion |
| Detailansicht öffnen<br>`action.customer.show` | `GET /admin/customers/show` (main): `customers.view` | [CustomerController.show](../../app/Http/Controller/CustomerController.php#L17)<br>Benutzeraktion / Funktion |
| Kundenzugang ändern<br>`action.customer.update_request_access` | `POST /admin/customers/request-access/update` (main): `customers.edit` | [CustomerController.updateRequestAccess](../../app/Http/Controller/CustomerController.php#L145)<br>Benutzeraktion / Funktion |

## Laderaumplanung

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.trailer_loading.index` | `GET/POST /admin/tools/trailer-loading` (main): `@login` | [TrailerLoadingController.index](../../app/Http/Controller/TrailerLoadingController.php#L15)<br>Benutzeraktion / Funktion |

## Lead-Adresskarten

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Adresskarte zuordnen / entfernen<br>`action.lead_address_map.assign` | `POST /admin/leads/address-map` (main): `customers.edit` | [LeadAddressMapController.assign](../../app/Http/Controller/LeadAddressMapController.php#L27)<br>Benutzeraktion / Funktion |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.lead_address_map.index` | `GET /admin/tools/address-map/lead` (main): `customers.edit` | [LeadAddressMapController.index](../../app/Http/Controller/LeadAddressMapController.php#L14)<br>Benutzeraktion / Funktion |

## Lead-Dokumente

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Löschen<br>`action.lead_document.delete` | `POST /admin/leads/document-delete` (main): `customers.edit` | [LeadDocumentController.delete](../../app/Http/Controller/LeadDocumentController.php#L75)<br>Benutzeraktion / Funktion |
| Datei herunterladen<br>`action.lead_document.download` | `GET /admin/leads/document-download` (main): `customers.view` | [LeadDocumentController.download](../../app/Http/Controller/LeadDocumentController.php#L35)<br>Benutzeraktion / Funktion |
| PDF öffnen / erzeugen<br>`action.lead_document.pdf` | `GET /admin/leads/pdf` (main): `customers.view` | [LeadDocumentController.pdf](../../app/Http/Controller/LeadDocumentController.php#L85)<br>Benutzeraktion / Funktion |
| PDF einschließlich Dokumenten öffnen<br>`action.lead_document.pdf_with_documents` | `GET /admin/leads/pdf-with-documents` (main): `customers.view` | [LeadDocumentController.pdfWithDocuments](../../app/Http/Controller/LeadDocumentController.php#L96)<br>Benutzeraktion / Funktion |
| Datei hochladen<br>`action.lead_document.upload` | `POST /admin/leads/document-upload` (main): `customers.edit` | [LeadDocumentController.upload](../../app/Http/Controller/LeadDocumentController.php#L15)<br>Benutzeraktion / Funktion |

## Lead-Kalenderabgleich

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Terminänderungen aus Outlook übernehmen<br>`action.lead_calendar_action.pull` | `GET /admin/leads/pull` (main): `customers.edit` | [LeadCalendarActionController.pull](../../app/Http/Controller/LeadCalendarActionController.php#L26)<br>Benutzeraktion / Funktion |
| Terminänderungen gesammelt aus Outlook übernehmen<br>`action.lead_calendar_action.pull_all` | `POST /admin/leads/calendar/pull-all` (main): `customers.edit` | [LeadCalendarActionController.pullAll](../../app/Http/Controller/LeadCalendarActionController.php#L16)<br>Benutzeraktion / Funktion |
| Outlook-Termin neu erstellen<br>`action.lead_calendar_action.recreate_outlook` | `POST /admin/leads/recreate-outlook` (main): `customers.edit` | [LeadCalendarActionController.recreateOutlook](../../app/Http/Controller/LeadCalendarActionController.php#L76)<br>Benutzeraktion / Funktion |
| Termine erneut abgleichen<br>`action.lead_calendar_action.resync_appointments` | `POST /admin/leads/calendar/resync-appointments` (main): `customers.edit` | [LeadCalendarActionController.resyncAppointments](../../app/Http/Controller/LeadCalendarActionController.php#L50)<br>Benutzeraktion / Funktion |
| Termin nach Outlook synchronisieren<br>`action.lead_calendar_action.sync` | `GET /admin/leads/sync` (main): `customers.edit` | [LeadCalendarActionController.sync](../../app/Http/Controller/LeadCalendarActionController.php#L63)<br>Benutzeraktion / Funktion |
| Termine gesammelt nach Outlook synchronisieren<br>`action.lead_calendar_action.sync_all` | `POST /admin/leads/calendar/sync-all` (main): `customers.edit` | [LeadCalendarActionController.syncAll](../../app/Http/Controller/LeadCalendarActionController.php#L39)<br>Benutzeraktion / Funktion |

## Lead-Kunden- und Kontaktsuche

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Kontakte suchen<br>`action.lead_lookup.contact_search` | `GET /admin/leads/contact-search` (main): `customers.view` | [LeadLookupController.contactSearch](../../app/Http/Controller/LeadLookupController.php#L72)<br>Benutzeraktion / Funktion |
| Kundenkontext nachschlagen<br>`action.lead_lookup.customer_context` | `GET /admin/leads/customer-context` (main): `customers.view` | [LeadLookupController.customerContext](../../app/Http/Controller/LeadLookupController.php#L178)<br>Benutzeraktion / Funktion |
| Kunden suchen<br>`action.lead_lookup.customer_search` | `GET /admin/leads/customer-search` (main): `customers.view` | [LeadLookupController.customerSearch](../../app/Http/Controller/LeadLookupController.php#L12)<br>Benutzeraktion / Funktion |

## Lead-Statuskatalog

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.lead_status.index` | `GET/POST /admin/settings/lead-statuses` (main): `offers.templates` | [LeadStatusController.index](../../app/Http/Controller/LeadStatusController.php#L13)<br>Benutzeraktion / Funktion |

## Leads und Aktivitäten

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Kalender anzeigen<br>`action.lead.calendar` | `GET /admin/leads/calendar` (main): `customers.view` | [LeadController.calendar](../../app/Http/Controller/LeadController.php#L24)<br>Benutzeraktion / Funktion |
| Löschen<br>`action.lead.delete` | `POST /admin/leads/delete` (main): `customers.edit` | [LeadController.delete](../../app/Http/Controller/LeadController.php#L49)<br>Benutzeraktion / Funktion |
| Aktivität / Verlaufseintrag anlegen<br>`action.lead.entry_create` | `POST /admin/leads/entry-create` (main): `customers.edit` | [LeadController.entryCreate](../../app/Http/Controller/LeadController.php#L44)<br>Benutzeraktion / Funktion |

## Logos und Gestaltungsdateien

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Geschützte Gestaltungsdatei abrufen<br>`action.brand_asset.admin_asset` | `GET /admin/asset` (main): `@login` | [BrandAssetController.adminAsset](../../app/Http/Controller/BrandAssetController.php#L17)<br>Benutzeraktion / Funktion |
| Favicon abrufen<br>`action.brand_asset.favicon` | `GET /asset/favicon` (main): `@public`<br>`GET /favicon.ico` (main): `@public` | [BrandAssetController.favicon](../../app/Http/Controller/BrandAssetController.php#L15)<br>Öffentlich/Authentifizierung |
| Login-Hintergrund abrufen<br>`action.brand_asset.login_background` | `GET /asset/login-background` (main): `@public` | [BrandAssetController.loginBackground](../../app/Http/Controller/BrandAssetController.php#L16)<br>Öffentlich/Authentifizierung |
| Login-Logo abrufen<br>`action.brand_asset.login_logo` | `GET /signatur/logo` (main): `@public`<br>`GET /asset/login-logo` (main): `@public`<br>`GET /logo` (signature-contact): `@public` | [BrandAssetController.loginLogo](../../app/Http/Controller/BrandAssetController.php#L11)<br>Öffentlich/Authentifizierung |
| Portal-Logo abrufen<br>`action.brand_asset.portal_logo` | `GET /asset/portal-logo` (main): `@public` | [BrandAssetController.portalLogo](../../app/Http/Controller/BrandAssetController.php#L14)<br>Öffentlich/Authentifizierung |
| Öffentliches Logo abrufen<br>`action.brand_asset.public_logo` | `GET /asset/public-logo` (main): `@public` | [BrandAssetController.publicLogo](../../app/Http/Controller/BrandAssetController.php#L12)<br>Öffentlich/Authentifizierung |
| Öffentliches dunkles Logo abrufen<br>`action.brand_asset.public_logo_dark` | `GET /asset/public-logo-dark` (main): `@public` | [BrandAssetController.publicLogoDark](../../app/Http/Controller/BrandAssetController.php#L13)<br>Öffentlich/Authentifizierung |

## Lokale Angebotsrollen-Entwürfe

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.offer_role_draft.index` | `GET/POST /admin/tenant-role-actions` (main): `@login` | [OfferRoleDraftController.index](../../app/Http/Controller/OfferRoleDraftController.php#L11)<br>Benutzeraktion / Funktion |

## Lokale Außendienst-Zugriffseinstellungen

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.offer_scope_settings.index` | `GET/POST /admin/tenant-offer-settings` (main): `@login` | [OfferScopeSettingsController.index](../../app/Http/Controller/OfferScopeSettingsController.php#L11)<br>Benutzeraktion / Funktion |

## Lokale Mandantenrechte-Verwaltung

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.tenant_permission.index` | `GET/POST /admin/tenant-permissions` (main): `@login` | [TenantPermissionController.index](../../app/Http/Controller/TenantPermissionController.php#L11)<br>Benutzeraktion / Funktion |

## Lokale mandantenbezogene Angebotsprüfung

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.tenant_offer.index` | `GET /admin/tenant-offers` (main): `@login` | [TenantOfferController.index](../../app/Http/Controller/TenantOfferController.php#L13)<br>Benutzeraktion / Funktion |

## Mailversand und Nummernkreise je Mandant

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.tenant_operation_settings.index` | `GET/POST /admin/settings/tenant-operations` (main): `@login` | [TenantOperationSettingsController.index](../../app/Http/Controller/TenantOperationSettingsController.php#L12)<br>Benutzeraktion / Funktion |

## Mailvorlagen

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.mail_template_settings.index` | `GET/POST /admin/settings/mail-templates` (main): `settings.mail` | [MailTemplateSettingsController.index](../../app/Http/Controller/MailTemplateSettingsController.php#L13)<br>Benutzeraktion / Funktion |

## Mandanten- und Rechteverwaltung

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.tenant_administration.index` | `GET /admin/settings/tenant-rights` (main): `@login` | [TenantAdministrationController.index](../../app/Http/Controller/TenantAdministrationController.php#L10)<br>Benutzeraktion / Funktion |

## Mandantenbezogene Angebotskommentare

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Neu anlegen<br>`action.offers.comment.create` | `POST /admin/offers/comment-create` (main): `@login` | [TenantOfferCommentController.create](../../app/Http/Controller/TenantOfferCommentController.php#L11)<br>Benutzeraktion / Funktion |

## Mandantenbezogene Angebotsstatusänderung

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Änderungen speichern<br>`action.offers.status.change` | `POST /admin/offers/status-update` (main): `@login` | [TenantOfferStatusController.update](../../app/Http/Controller/TenantOfferStatusController.php#L11)<br>Benutzeraktion / Funktion |

## Mandantenbezogene Lead-Anlage und Bearbeitung

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Neu anlegen<br>`action.lead.create` | `GET/POST /admin/leads/create` (main): `customers.edit` | [TenantLeadFormController.create](../../app/Http/Controller/TenantLeadFormController.php#L13)<br>Benutzeraktion / Funktion |
| Kunden auswählen<br>`action.lead.customer_search` | `GET /admin/tenant-leads/customer-search` (main): `customers.edit` | [TenantLeadFormController.customers](../../app/Http/Controller/TenantLeadFormController.php#L29)<br>Benutzeraktion / Funktion |
| Bearbeiten<br>`action.lead.edit` | `GET/POST /admin/leads/edit` (main): `customers.edit` | [TenantLeadFormController.edit](../../app/Http/Controller/TenantLeadFormController.php#L14)<br>Benutzeraktion / Funktion |

## Mandantenbezogene Leads

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.lead.index` | `GET /admin/leads` (main): `customers.view` | [TenantLeadController.index](../../app/Http/Controller/TenantLeadController.php#L11)<br>Benutzeraktion / Funktion |
| Detailansicht öffnen<br>`action.lead.show` | `GET /admin/leads/show` (main): `customers.view`<br>`POST /admin/leads/show` (main): `customers.edit` | [TenantLeadController.show](../../app/Http/Controller/TenantLeadController.php#L32)<br>Benutzeraktion / Funktion |

## Mandantenbezogener Angebotspapierkorb

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| In den Papierkorb legen<br>`action.offers.trash.move` | `POST /admin/offers/hide` (main): `@login` | [TenantOfferTrashController.hide](../../app/Http/Controller/TenantOfferTrashController.php#L32)<br>Benutzeraktion / Funktion |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.offers.trash.view` | `GET /admin/offers/trash` (main): `@login` | [TenantOfferTrashController.index](../../app/Http/Controller/TenantOfferTrashController.php#L16)<br>Benutzeraktion / Funktion |
| Aus dem Papierkorb wiederherstellen<br>`action.offers.trash.restore` | `POST /admin/offers/restore` (main): `@login` | [TenantOfferTrashController.restore](../../app/Http/Controller/TenantOfferTrashController.php#L33)<br>Benutzeraktion / Funktion |

## Mandantendesign

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.tenant_design.index` | `GET/POST /admin/settings/tenant-design` (main): `@login` | [TenantDesignController.index](../../app/Http/Controller/TenantDesignController.php#L14)<br>Benutzeraktion / Funktion |

## Mandantenpflege

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.tenant_registry.index` | `GET/POST /admin/settings/tenants` (main): `@login` | [TenantRegistryController.index](../../app/Http/Controller/TenantRegistryController.php#L13)<br>Benutzeraktion / Funktion |

## Microsoft-Postfachverbindung

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| OAuth-Rückmeldung verarbeiten<br>`action.lead_microsoft_o_auth.callback` | `GET /admin/leads/microsoft/callback` (main): `@login` | [LeadMicrosoftOAuthController.callback](../../app/Http/Controller/LeadMicrosoftOAuthController.php#L36)<br>Benutzeraktion / Funktion |
| Verbindung herstellen<br>`action.lead_microsoft_o_auth.connect` | `GET /admin/leads/microsoft/connect` (main): `@login` | [LeadMicrosoftOAuthController.connect](../../app/Http/Controller/LeadMicrosoftOAuthController.php#L13)<br>Benutzeraktion / Funktion |
| Verbindung trennen<br>`action.lead_microsoft_o_auth.disconnect` | `POST /admin/leads/microsoft/disconnect` (main): `@login` | [LeadMicrosoftOAuthController.disconnect](../../app/Http/Controller/LeadMicrosoftOAuthController.php#L55)<br>Benutzeraktion / Funktion |

## Mitarbeiter, Abteilungen und Zuständigkeiten

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.contact_settings.index` | `GET/POST /admin/settings/contacts` (main): `offers.blocks`<br>`GET/POST /admin/offers/contacts` (main): `offers.blocks` | [ContactSettingsController.index](../../app/Http/Controller/ContactSettingsController.php#L13)<br>Benutzeraktion / Funktion |

## Newsletter und Kampagnen

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Kampagnenvorlage anwenden<br>`action.newsletter.apply_campaign_template` | `POST /admin/newsletters/campaigns/apply-template` (main): `newsletters.manage` | [NewsletterController.applyCampaignTemplate](../../app/Http/Controller/NewsletterController.php#L395)<br>Benutzeraktion / Funktion |
| Anhang archivieren<br>`action.newsletter.archive_attachment` | `POST /admin/newsletters/attachments/archive` (main): `newsletters.manage` | [NewsletterController.archiveAttachment](../../app/Http/Controller/NewsletterController.php#L95)<br>Benutzeraktion / Funktion |
| Anhangskategorie archivieren<br>`action.newsletter.archive_attachment_category` | `POST /admin/settings/newsletters/attachment-categories/archive` (main): `newsletters.manage` | [NewsletterController.archiveAttachmentCategory](../../app/Http/Controller/NewsletterController.php#L118)<br>Benutzeraktion / Funktion |
| Bild archivieren<br>`action.newsletter.archive_image` | `POST /admin/newsletters/images/archive` (main): `newsletters.manage` | [NewsletterController.archiveImage](../../app/Http/Controller/NewsletterController.php#L648)<br>Benutzeraktion / Funktion |
| Anhang herunterladen<br>`action.newsletter.attachment` | `GET /newsletter/attachment` (main): `@public` | [NewsletterController.attachment](../../app/Http/Controller/NewsletterController.php#L675)<br>Öffentlich/Authentifizierung |
| Anhangsvorschau anzeigen<br>`action.newsletter.attachment_image` | `GET /newsletter/attachment-image` (main): `@public` | [NewsletterController.attachmentImage](../../app/Http/Controller/NewsletterController.php#L690)<br>Öffentlich/Authentifizierung |
| Anhangsbibliothek anzeigen<br>`action.newsletter.attachments` | `GET /admin/newsletters/attachments` (main): `newsletters.manage` | [NewsletterController.attachments](../../app/Http/Controller/NewsletterController.php#L77)<br>Benutzeraktion / Funktion |
| Kampagnenfortschritt anzeigen<br>`action.newsletter.campaign_progress` | `GET /admin/newsletters/campaigns/progress` (main): `newsletters.manage` | [NewsletterController.campaignProgress](../../app/Http/Controller/NewsletterController.php#L476)<br>Benutzeraktion / Funktion |
| Kampagnenversand abbrechen<br>`action.newsletter.cancel_campaign_queue` | `POST /admin/newsletters/campaigns/cancel` (main): `newsletters.manage` | [NewsletterController.cancelCampaignQueue](../../app/Http/Controller/NewsletterController.php#L598)<br>Benutzeraktion / Funktion |
| Kampagnenvorlage erstellen<br>`action.newsletter.create_campaign_template` | `GET/POST /admin/newsletters/templates/create` (main): `newsletters.manage` | [NewsletterController.createCampaignTemplate](../../app/Http/Controller/NewsletterController.php#L32)<br>Benutzeraktion / Funktion |
| Empfängerliste erstellen<br>`action.newsletter.create_list` | `GET/POST /admin/newsletters/lists/create` (main): `newsletters.manage` | [NewsletterController.createList](../../app/Http/Controller/NewsletterController.php#L190)<br>Benutzeraktion / Funktion |
| Automatischen Verarbeitungslauf ausführen<br>`action.newsletter.cron` | `GET /cron/newsletters/process` (main): `@public` | [NewsletterController.cron](../../app/Http/Controller/NewsletterController.php#L703)<br>Dienst/Job |
| Kampagne löschen<br>`action.newsletter.delete_campaign` | `POST /admin/newsletters/campaigns/delete` (main): `newsletters.manage` | [NewsletterController.deleteCampaign](../../app/Http/Controller/NewsletterController.php#L539)<br>Benutzeraktion / Funktion |
| Kampagnenvorlage löschen<br>`action.newsletter.delete_campaign_template` | `POST /admin/newsletters/templates/delete` (main): `newsletters.manage` | [NewsletterController.deleteCampaignTemplate](../../app/Http/Controller/NewsletterController.php#L178)<br>Benutzeraktion / Funktion |
| Empfängerliste löschen<br>`action.newsletter.delete_list` | `POST /admin/newsletters/lists/delete` (main): `newsletters.manage` | [NewsletterController.deleteList](../../app/Http/Controller/NewsletterController.php#L243)<br>Benutzeraktion / Funktion |
| Abgebrochene Kampagne duplizieren<br>`action.newsletter.duplicate_cancelled_campaign` | `POST /admin/newsletters/campaigns/duplicate-cancelled` (main): `newsletters.manage` | [NewsletterController.duplicateCancelledCampaign](../../app/Http/Controller/NewsletterController.php#L552)<br>Benutzeraktion / Funktion |
| Kampagne bearbeiten<br>`action.newsletter.edit_campaign` | `GET/POST /admin/newsletters/campaigns/edit` (main): `newsletters.manage` | [NewsletterController.editCampaign](../../app/Http/Controller/NewsletterController.php#L262)<br>Benutzeraktion / Funktion |
| Kampagnenvorlage bearbeiten<br>`action.newsletter.edit_campaign_template` | `GET/POST /admin/newsletters/templates/edit` (main): `newsletters.manage` | [NewsletterController.editCampaignTemplate](../../app/Http/Controller/NewsletterController.php#L142)<br>Benutzeraktion / Funktion |
| Empfängerliste bearbeiten<br>`action.newsletter.edit_list` | `GET/POST /admin/newsletters/lists/edit` (main): `newsletters.manage` | [NewsletterController.editList](../../app/Http/Controller/NewsletterController.php#L220)<br>Benutzeraktion / Funktion |
| Bild anzeigen<br>`action.newsletter.image` | `GET /newsletter/image` (main): `@public` | [NewsletterController.image](../../app/Http/Controller/NewsletterController.php#L663)<br>Öffentlich/Authentifizierung |
| Bild aus Anhang importieren<br>`action.newsletter.import_attachment_image` | `POST /admin/newsletters/images/import-attachment` (main): `newsletters.manage` | [NewsletterController.importAttachmentImage](../../app/Http/Controller/NewsletterController.php#L633)<br>Benutzeraktion / Funktion |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.newsletter.index` | `GET /admin/newsletters` (main): `newsletters.manage` | [NewsletterController.index](../../app/Http/Controller/NewsletterController.php#L16)<br>Benutzeraktion / Funktion |
| Kundenanlage aus Rückmeldung vorbereiten<br>`action.newsletter.prepare_customer_from_feedback` | `POST /admin/newsletters/campaigns/feedback/customer` (main): `newsletters.manage` | [NewsletterController.prepareCustomerFromFeedback](../../app/Http/Controller/NewsletterController.php#L506)<br>Benutzeraktion / Funktion |
| Kundenpräsentation vorbereiten<br>`action.newsletter.prepare_customer_presentation` | `POST /admin/newsletters/company-presentation/customer` (main): `newsletters.manage` | [NewsletterController.prepareCustomerPresentation](../../app/Http/Controller/NewsletterController.php#L439)<br>Benutzeraktion / Funktion |
| Kampagne als Vorschau öffnen<br>`action.newsletter.preview_campaign` | `GET /admin/newsletters/campaigns/preview` (main): `newsletters.manage` | [NewsletterController.previewCampaign](../../app/Http/Controller/NewsletterController.php#L465)<br>Benutzeraktion / Funktion |
| Versandwarteschlange verarbeiten<br>`action.newsletter.process_queue` | `POST /admin/newsletters/process` (main): `newsletters.manage` | [NewsletterController.processQueue](../../app/Http/Controller/NewsletterController.php#L610)<br>Benutzeraktion / Funktion |
| Kampagnenversand einreihen<br>`action.newsletter.queue_campaign` | `POST /admin/newsletters/campaigns/queue` (main): `newsletters.manage` | [NewsletterController.queueCampaign](../../app/Http/Controller/NewsletterController.php#L582)<br>Benutzeraktion / Funktion |
| Kampagne erneut an Systemkontakt senden<br>`action.newsletter.resend_campaign_to_system_contact` | `POST /admin/newsletters/campaigns/resend-system-contact` (main): `newsletters.manage` | [NewsletterController.resendCampaignToSystemContact](../../app/Http/Controller/NewsletterController.php#L568)<br>Benutzeraktion / Funktion |
| Anhangskategorie wiederherstellen<br>`action.newsletter.restore_attachment_category` | `POST /admin/settings/newsletters/attachment-categories/restore` (main): `newsletters.manage` | [NewsletterController.restoreAttachmentCategory](../../app/Http/Controller/NewsletterController.php#L130)<br>Benutzeraktion / Funktion |
| Anhangskategorie speichern<br>`action.newsletter.save_attachment_category` | `POST /admin/settings/newsletters/attachment-categories/save` (main): `newsletters.manage` | [NewsletterController.saveAttachmentCategory](../../app/Http/Controller/NewsletterController.php#L107)<br>Benutzeraktion / Funktion |
| Kampagnenrückmeldung speichern<br>`action.newsletter.save_campaign_feedback` | `POST /admin/newsletters/campaigns/feedback` (main): `newsletters.manage` | [NewsletterController.saveCampaignFeedback](../../app/Http/Controller/NewsletterController.php#L492)<br>Benutzeraktion / Funktion |
| Kampagnenvorlage speichern<br>`action.newsletter.save_campaign_template` | `POST /admin/newsletters/templates/from-campaign` (main): `newsletters.manage` | [NewsletterController.saveCampaignTemplate](../../app/Http/Controller/NewsletterController.php#L166)<br>Benutzeraktion / Funktion |
| Einstellungen verwalten<br>`action.newsletter.settings` | `GET/POST /admin/settings/newsletters` (main): `newsletters.manage` | [NewsletterController.settings](../../app/Http/Controller/NewsletterController.php#L722)<br>Benutzeraktion / Funktion |
| Empfängerliste ansehen<br>`action.newsletter.show_list` | `GET /admin/newsletters/lists/show` (main): `newsletters.manage` | [NewsletterController.showList](../../app/Http/Controller/NewsletterController.php#L212)<br>Benutzeraktion / Funktion |
| Systemempfänger-Vorbelegung abrufen<br>`action.newsletter.system_recipient_preset` | `GET /admin/newsletters/system-recipient-preset` (main): `newsletters.manage` | [NewsletterController.systemRecipientPreset](../../app/Http/Controller/NewsletterController.php#L412)<br>Benutzeraktion / Funktion |
| Vorlagen anzeigen<br>`action.newsletter.templates` | `GET /admin/newsletters/templates` (main): `newsletters.manage` | [NewsletterController.templates](../../app/Http/Controller/NewsletterController.php#L26)<br>Benutzeraktion / Funktion |
| Testkampagne senden<br>`action.newsletter.test_campaign` | `POST /admin/newsletters/campaigns/test` (main): `newsletters.manage` | [NewsletterController.testCampaign](../../app/Http/Controller/NewsletterController.php#L527)<br>Benutzeraktion / Funktion |
| Newsletter abbestellen<br>`action.newsletter.unsubscribe` | `GET /newsletter/unsubscribe` (main): `@public` | [NewsletterController.unsubscribe](../../app/Http/Controller/NewsletterController.php#L738)<br>Öffentlich/Authentifizierung |
| Anhang hochladen<br>`action.newsletter.upload_attachment` | `POST /admin/newsletters/attachments/upload` (main): `newsletters.manage` | [NewsletterController.uploadAttachment](../../app/Http/Controller/NewsletterController.php#L84)<br>Benutzeraktion / Funktion |
| Bild hochladen<br>`action.newsletter.upload_image` | `POST /admin/newsletters/images/upload` (main): `newsletters.manage` | [NewsletterController.uploadImage](../../app/Http/Controller/NewsletterController.php#L619)<br>Benutzeraktion / Funktion |

## Outlook-Eingang

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Bearbeiten<br>`action.lead_outlook_inbox.edit` | `GET/POST /admin/leads/outlook-inbox/edit` (main): `customers.edit` | [LeadOutlookInboxController.edit](../../app/Http/Controller/LeadOutlookInboxController.php#L95)<br>Benutzeraktion / Funktion |
| Posteingangseintrag ignorieren<br>`action.lead_outlook_inbox.ignore` | `POST /admin/leads/outlook-inbox/ignore` (main): `customers.edit` | [LeadOutlookInboxController.ignore](../../app/Http/Controller/LeadOutlookInboxController.php#L86)<br>Benutzeraktion / Funktion |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.lead_outlook_inbox.index` | `GET /admin/leads/outlook-inbox` (main): `customers.edit` | [LeadOutlookInboxController.index](../../app/Http/Controller/LeadOutlookInboxController.php#L13)<br>Benutzeraktion / Funktion |
| Posteingang aktualisieren<br>`action.lead_outlook_inbox.refresh` | `POST /admin/leads/outlook-inbox/refresh` (main): `customers.edit` | [LeadOutlookInboxController.refresh](../../app/Http/Controller/LeadOutlookInboxController.php#L57)<br>Benutzeraktion / Funktion |

## Posteingang und WeMail

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Mailanhänge einem Vorgang zuordnen<br>`action.lead_mail_inbox.assign_attachments` | `GET/POST /mail/attachments/assign` (main): `customers.edit`<br>`GET/POST /mail/assign` (main): `customers.edit` | [LeadMailInboxController.assignAttachments](../../app/Http/Controller/LeadMailInboxController.php#L172)<br>Benutzeraktion / Funktion |
| Anhang herunterladen<br>`action.lead_mail_inbox.attachment` | `GET /mail/attachment` (main): `customers.edit` | [LeadMailInboxController.attachment](../../app/Http/Controller/LeadMailInboxController.php#L71)<br>Benutzeraktion / Funktion |
| E-Mail verfassen<br>`action.lead_mail_inbox.compose` | `GET/POST /mail/compose` (main): `customers.edit` | [LeadMailInboxController.compose](../../app/Http/Controller/LeadMailInboxController.php#L21)<br>Benutzeraktion / Funktion |
| Neu anlegen<br>`action.lead_mail_inbox.create` | `GET/POST /admin/leads/mail-inbox/create` (main): `customers.edit` | [LeadMailInboxController.create](../../app/Http/Controller/LeadMailInboxController.php#L250)<br>Benutzeraktion / Funktion |
| Löschen<br>`action.lead_mail_inbox.delete` | `POST /mail/delete` (main): `customers.edit` | [LeadMailInboxController.delete](../../app/Http/Controller/LeadMailInboxController.php#L138)<br>Benutzeraktion / Funktion |
| Erledigt-Ordner anlegen<br>`action.lead_mail_inbox.ensure_done_folder` | `POST /mail/folders/ensure-done` (main): `customers.edit` | [LeadMailInboxController.ensureDoneFolder](../../app/Http/Controller/LeadMailInboxController.php#L116)<br>Benutzeraktion / Funktion |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.lead_mail_inbox.index` | `GET /admin/leads/mail-inbox` (main): `customers.edit` | [LeadMailInboxController.index](../../app/Http/Controller/LeadMailInboxController.php#L209)<br>Benutzeraktion / Funktion |
| E-Mail verschieben<br>`action.lead_mail_inbox.move` | `POST /mail/move` (main): `customers.edit` | [LeadMailInboxController.move](../../app/Http/Controller/LeadMailInboxController.php#L98)<br>Benutzeraktion / Funktion |
| WeMail-Arbeitsoberfläche öffnen<br>`action.lead_mail_inbox.wemail` | `GET /mail` (main): `customers.edit`<br>`GET /admin/wemail` (main): `customers.edit` | [LeadMailInboxController.wemail](../../app/Http/Controller/LeadMailInboxController.php#L15)<br>Benutzeraktion / Funktion |

## Postfachverwaltung

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Postfach hinzufügen<br>`action.lead_mail_account.add_mailbox` | `POST /admin/leads/mail-accounts/add-mailbox` (main): `customers.edit` | [LeadMailAccountController.addMailbox](../../app/Http/Controller/LeadMailAccountController.php#L21)<br>Benutzeraktion / Funktion |
| Verbindung trennen<br>`action.lead_mail_account.disconnect` | `POST /admin/leads/mail-accounts/disconnect` (main): `customers.edit` | [LeadMailAccountController.disconnect](../../app/Http/Controller/LeadMailAccountController.php#L31)<br>Benutzeraktion / Funktion |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.lead_mail_account.index` | `GET /admin/leads/mail-accounts` (main): `customers.edit` | [LeadMailAccountController.index](../../app/Http/Controller/LeadMailAccountController.php#L14)<br>Benutzeraktion / Funktion |
| Postfach entfernen<br>`action.lead_mail_account.remove_mailbox` | `POST /admin/leads/mail-accounts/remove-mailbox` (main): `customers.edit` | [LeadMailAccountController.removeMailbox](../../app/Http/Controller/LeadMailAccountController.php#L25)<br>Benutzeraktion / Funktion |
| Standardpostfach festlegen<br>`action.lead_mail_account.set_default` | `POST /admin/leads/mail-accounts/set-default` (main): `customers.edit` | [LeadMailAccountController.setDefault](../../app/Http/Controller/LeadMailAccountController.php#L27)<br>Benutzeraktion / Funktion |
| Standardabsender festlegen<br>`action.lead_mail_account.set_default_sender` | `POST /admin/leads/mail-accounts/set-default-sender` (main): `customers.edit` | [LeadMailAccountController.setDefaultSender](../../app/Http/Controller/LeadMailAccountController.php#L29)<br>Benutzeraktion / Funktion |
| Postfachkonfiguration ändern<br>`action.lead_mail_account.update_mailbox` | `POST /admin/leads/mail-accounts/update-mailbox` (main): `customers.edit` | [LeadMailAccountController.updateMailbox](../../app/Http/Controller/LeadMailAccountController.php#L23)<br>Benutzeraktion / Funktion |

## Routen und Entfernungen

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Adressen suchen<br>`action.route_distance.address_search` | `GET /admin/tools/route-distance/address-search` (main): `customers.view` | [RouteDistanceController.addressSearch](../../app/Http/Controller/RouteDistanceController.php#L29)<br>Benutzeraktion / Funktion |
| Berechnung ausführen<br>`action.route_distance.calculate` | `POST /admin/tools/route-distance/calculate` (main): `customers.view` | [RouteDistanceController.calculate](../../app/Http/Controller/RouteDistanceController.php#L50)<br>Benutzeraktion / Funktion |
| Löschen<br>`action.route_distance.delete` | `POST /admin/tools/route-distance/delete` (main): `customers.edit` | [RouteDistanceController.delete](../../app/Http/Controller/RouteDistanceController.php#L103)<br>Benutzeraktion / Funktion |
| Speichern<br>`action.route_distance.save` | `POST /admin/tools/route-distance/save` (main): `customers.edit` | [RouteDistanceController.save](../../app/Http/Controller/RouteDistanceController.php#L69)<br>Benutzeraktion / Funktion |
| Detailansicht öffnen<br>`action.route_distance.show` | `GET /admin/tools/route-distance` (main): `customers.view` | [RouteDistanceController.show](../../app/Http/Controller/RouteDistanceController.php#L14)<br>Benutzeraktion / Funktion |

## Seefracht-Einstellungen

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.sea_freight_settings.index` | `GET/POST /admin/settings/sea-freight` (main): `offers.blocks` | [SeaFreightSettingsController.index](../../app/Http/Controller/SeaFreightSettingsController.php#L15)<br>Benutzeraktion / Funktion |

## Shipping.net-Adressabgleich

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Vergleichswert übernehmen<br>`action.shippingnet_address.adopt_field` | `POST /admin/settings/shippingnet-companies/adopt-field` (main): `@superadmin` | [ShippingnetAddressController.adoptField](../../app/Http/Controller/ShippingnetAddressController.php#L126)<br>Benutzeraktion / Funktion |
| Adressvergleich anzeigen<br>`action.shippingnet_address.comparison` | `GET /admin/settings/shippingnet-companies/comparison` (main): `@superadmin` | [ShippingnetAddressController.comparison](../../app/Http/Controller/ShippingnetAddressController.php#L106)<br>Benutzeraktion / Funktion |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.shippingnet_address.index` | `GET/POST /admin/settings/shippingnet-companies` (main): `@superadmin` | [ShippingnetAddressController.index](../../app/Http/Controller/ShippingnetAddressController.php#L17)<br>Benutzeraktion / Funktion |
| Suchen / Datensatz auswählen<br>`action.shippingnet_address.search` | `GET /admin/settings/shippingnet-companies/search` (main): `@superadmin` | [ShippingnetAddressController.search](../../app/Http/Controller/ShippingnetAddressController.php#L141)<br>Benutzeraktion / Funktion |
| Status abfragen<br>`action.shippingnet_address.status` | `GET /admin/settings/shippingnet-companies/status` (main): `@superadmin` | [ShippingnetAddressController.status](../../app/Http/Controller/ShippingnetAddressController.php#L98)<br>Benutzeraktion / Funktion |
| UID über VIES prüfen<br>`action.shippingnet_address.vies` | `POST /admin/settings/shippingnet-companies/vies` (main): `@superadmin` | [ShippingnetAddressController.vies](../../app/Http/Controller/ShippingnetAddressController.php#L114)<br>Benutzeraktion / Funktion |

## Shipping.net-Zuordnungsentscheidungen

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Zuordnungsentscheidung prüfen und anwenden<br>`action.shippingnet_decision.handle` | `POST /admin/settings/shippingnet-companies/decision` (main): `@superadmin` | [ShippingnetDecisionController.handle](../../app/Http/Controller/ShippingnetDecisionController.php#L13)<br>Benutzeraktion / Funktion |

## Signaturen und Werbeinhalte

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.signature_settings.index` | `GET/POST /admin/settings/signatures` (main): `settings.signatures` | [SignatureSettingsController.index](../../app/Http/Controller/SignatureSettingsController.php#L12)<br>Benutzeraktion / Funktion |

## Strukturprüfung

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Detailansicht öffnen<br>`action.structure_check.show` | `GET /admin/tools/structure-check` (main): `system.view` | [StructureCheckController.show](../../app/Http/Controller/StructureCheckController.php#L9)<br>Benutzeraktion / Funktion |

## System-Mail und OAuth

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.mail_settings.index` | `GET/POST /admin/settings/mail` (main): `settings.mail` | [MailSettingsController.index](../../app/Http/Controller/MailSettingsController.php#L95)<br>Benutzeraktion / Funktion |
| OAuth-Rückmeldung verarbeiten<br>`action.mail_settings.oauth_callback` | `GET /admin/settings/mail/oauth/callback` (main): `settings.mail` | [MailSettingsController.oauthCallback](../../app/Http/Controller/MailSettingsController.php#L41)<br>Benutzeraktion / Funktion |
| OAuth-Verbindung trennen<br>`action.mail_settings.oauth_disconnect` | `GET /admin/settings/mail/oauth/disconnect` (main): `settings.mail` | [MailSettingsController.oauthDisconnect](../../app/Http/Controller/MailSettingsController.php#L77)<br>Benutzeraktion / Funktion |
| OAuth-Verbindung herstellen<br>`action.mail_settings.oauth_start` | `GET /admin/settings/mail/oauth/start` (main): `settings.mail` | [MailSettingsController.oauthStart](../../app/Http/Controller/MailSettingsController.php#L19)<br>Benutzeraktion / Funktion |
| Vertriebs-Erinnerungen auslösen<br>`action.mail_settings.run_sales_reminders` | `GET /admin/settings/mail/run-sales-reminders` (main): `settings.mail, offers.mail` | [MailSettingsController.runSalesReminders](../../app/Http/Controller/MailSettingsController.php#L13)<br>Benutzeraktion / Funktion |

## Systemverwaltung

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Adressdatenqualität prüfen / pflegen<br>`action.system_administration.address_data_quality` | `GET /admin/settings/address-data-quality` (main): `@superadmin` | [SystemAdministrationController.addressDataQuality](../../app/Http/Controller/SystemAdministrationController.php#L300)<br>Benutzeraktion / Funktion |
| Bausteinkategorien verwalten<br>`action.system_administration.block_categories` | `GET /admin/settings/block-categories` (main): `offers.blocks` | [SystemAdministrationController.blockCategories](../../app/Http/Controller/SystemAdministrationController.php#L28)<br>Benutzeraktion / Funktion |
| Kompatibilität prüfen<br>`action.system_administration.compatibility` | `GET /admin/system/compatibility` (main): `@superadmin` | [SystemAdministrationController.compatibility](../../app/Http/Controller/SystemAdministrationController.php#L985)<br>Benutzeraktion / Funktion |
| Hintergrundjobs konfigurieren<br>`action.system_administration.cron_jobs` | `GET/POST /admin/system/cron-jobs` (main): `@superadmin` | [SystemAdministrationController.cronJobs](../../app/Http/Controller/SystemAdministrationController.php#L1015)<br>Benutzeraktion / Funktion |
| Kundenstandardwerte verwalten<br>`action.system_administration.customer_defaults` | `GET/POST /admin/settings/customer-defaults` (main): `settings.view` | [SystemAdministrationController.customerDefaults](../../app/Http/Controller/SystemAdministrationController.php#L1038)<br>Benutzeraktion / Funktion |
| Feiertage verwalten<br>`action.system_administration.european_holidays` | `GET /admin/settings/european-holidays` (main): `@login`<br>`GET /admin/tools/european-holidays` (main): `@login` | [SystemAdministrationController.europeanHolidays](../../app/Http/Controller/SystemAdministrationController.php#L29)<br>Benutzeraktion / Funktion |
| Hilfe verwalten<br>`action.system_administration.help` | `GET/POST /admin/settings/help` (main): `system.view` | [SystemAdministrationController.help](../../app/Http/Controller/SystemAdministrationController.php#L741)<br>Benutzeraktion / Funktion |
| Verbesserungsvorschlag bearbeiten / beantworten<br>`action.system_administration.improvement_suggestion_show` | `GET/POST /admin/settings/improvement-suggestions/show` (main): `settings.view` | [SystemAdministrationController.improvementSuggestionShow](../../app/Http/Controller/SystemAdministrationController.php#L1086)<br>Benutzeraktion / Funktion |
| Verbesserungsvorschläge anzeigen<br>`action.system_administration.improvement_suggestions` | `GET /admin/settings/improvement-suggestions` (main): `settings.view` | [SystemAdministrationController.improvementSuggestions](../../app/Http/Controller/SystemAdministrationController.php#L937)<br>Benutzeraktion / Funktion |
| Protokolle einsehen / Änderungen rückgängig machen<br>`action.system_administration.logging` | `GET/POST /admin/settings/logging` (main): `logging.view` | [SystemAdministrationController.logging](../../app/Http/Controller/SystemAdministrationController.php#L764)<br>Benutzeraktion / Funktion |
| Mail-CSS prüfen<br>`action.system_administration.mail_css_check` | `GET /admin/settings/mail-css-check` (main): `settings.mail` | [SystemAdministrationController.mailCssCheck](../../app/Http/Controller/SystemAdministrationController.php#L1074)<br>Benutzeraktion / Funktion |
| Mail-HTML prüfen<br>`action.system_administration.mail_html_check` | `GET /admin/settings/mail-html-check` (main): `settings.mail` | [SystemAdministrationController.mailHtmlCheck](../../app/Http/Controller/SystemAdministrationController.php#L1080)<br>Benutzeraktion / Funktion |
| Monatliche UID-Prüfung konfigurieren<br>`action.system_administration.monthly_vat_check` | `GET/POST /admin/settings/monthly-vat-check` (main): `@superadmin` | [SystemAdministrationController.monthlyVatCheck](../../app/Http/Controller/SystemAdministrationController.php#L376)<br>Benutzeraktion / Funktion |
| MSSQL-Kontaktabgleich verwalten<br>`action.system_administration.mssql_contacts` | `GET/POST /admin/system/mssql-contacts` (main): `settings.view` | [SystemAdministrationController.mssqlContacts](../../app/Http/Controller/SystemAdministrationController.php#L459)<br>Benutzeraktion / Funktion |
| MSSQL-Treiber prüfen<br>`action.system_administration.mssql_drivers` | `GET /admin/system/mssql-drivers` (main): `settings.view` | [SystemAdministrationController.mssqlDrivers](../../app/Http/Controller/SystemAdministrationController.php#L631)<br>Benutzeraktion / Funktion |
| Microsoft-Anmeldung konfigurieren<br>`action.system_administration.oauth_login` | `GET/POST /admin/system/oauth-login` (main): `system.view` | [SystemAdministrationController.oauthLogin](../../app/Http/Controller/SystemAdministrationController.php#L187)<br>Benutzeraktion / Funktion |
| Microsoft-Anmeldung konfigurieren (Alias)<br>`action.system_administration.oauth_login_alias` | `GET /admin/settings/m365-login` (main): `system.view`<br>`GET /admin/settings/microsoft-login` (main): `system.view`<br>`GET /admin/settings/oauth-login` (main): `system.view` | [SystemAdministrationController.oauthLoginAlias](../../app/Http/Controller/SystemAdministrationController.php#L49)<br>Benutzeraktion / Funktion |
| Rollenübersicht / Rollen löschen<br>`action.system_administration.roles` | `GET/POST /admin/roles` (main): `users.manage` | [SystemAdministrationController.roles](../../app/Http/Controller/SystemAdministrationController.php#L169)<br>Benutzeraktion / Funktion |
| Einstellungen verwalten<br>`action.system_administration.settings` | `GET /admin/settings` (main): `settings.view` | [SystemAdministrationController.settings](../../app/Http/Controller/SystemAdministrationController.php#L27)<br>Benutzeraktion / Funktion |
| Status abfragen<br>`action.system_administration.status` | `GET/POST /admin/system` (main): `system.view` | [SystemAdministrationController.status](../../app/Http/Controller/SystemAdministrationController.php#L945)<br>Benutzeraktion / Funktion |
| Fehlerdiagnose auslösen<br>`action.system_administration.test500` | `GET/POST /admin/system/test-500` (main): `system.view` | [SystemAdministrationController.test500](../../app/Http/Controller/SystemAdministrationController.php#L276)<br>Benutzeraktion / Funktion |
| Vertrauensnetze und Testzugänge verwalten<br>`action.system_administration.trusted_networks` | `GET/POST /admin/networks` (main): `networks.manage`<br>`GET/POST /admin/settings/trusted-networks` (main): `networks.manage` | [SystemAdministrationController.trustedNetworks](../../app/Http/Controller/SystemAdministrationController.php#L651)<br>Benutzeraktion / Funktion |
| Upload-/PDF-Diagnose anzeigen<br>`action.system_administration.upload_info` | `GET /admin/settings/upload-info` (main): `settings.design` | [SystemAdministrationController.uploadInfo](../../app/Http/Controller/SystemAdministrationController.php#L1068)<br>Benutzeraktion / Funktion |
| Benutzerübersicht / Benutzeraktionen<br>`action.system_administration.users` | `GET /admin/users` (main): `users.manage` | [SystemAdministrationController.users](../../app/Http/Controller/SystemAdministrationController.php#L50)<br>Benutzeraktion / Funktion |
| UID-Prüfungen anzeigen<br>`action.system_administration.vat_checks` | `GET /admin/vat-checks` (main): `@superadmin` | [SystemAdministrationController.vatChecks](../../app/Http/Controller/SystemAdministrationController.php#L447)<br>Benutzeraktion / Funktion |
| Ansicht als Rolle umschalten<br>`action.system_administration.view_as_role` | `GET/POST /admin/system/view-as-role` (main): `@superadmin` | [SystemAdministrationController.viewAsRole](../../app/Http/Controller/SystemAdministrationController.php#L245)<br>Benutzeraktion / Funktion |

## Transportfahrzeuge

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.transport_vehicle.index` | `GET/POST /admin/tools/transport-vehicles` (main): `transport.manage` | [TransportVehicleController.index](../../app/Http/Controller/TransportVehicleController.php#L14)<br>Benutzeraktion / Funktion |

## UID-Prüfläufe

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Prüflauf abbrechen<br>`action.monthly_vat_check_action.cancel` | `POST /admin/settings/monthly-vat-check/cancel` (main): `@superadmin` | [MonthlyVatCheckActionController.cancel](../../app/Http/Controller/MonthlyVatCheckActionController.php#L11)<br>Benutzeraktion / Funktion |
| Geprüfte Adresse korrigieren<br>`action.monthly_vat_check_action.correct_address` | `GET/POST /admin/vat-checks/address-correct` (main): `@superadmin` | [MonthlyVatCheckActionController.correctAddress](../../app/Http/Controller/MonthlyVatCheckActionController.php#L14)<br>Benutzeraktion / Funktion |
| Prüfbericht als CSV exportieren<br>`action.monthly_vat_check_action.csv` | `GET /admin/settings/monthly-vat-check/report.csv` (main): `@superadmin`<br>`GET /admin/vat-checks/report.csv` (main): `@superadmin` | [MonthlyVatCheckActionController.csv](../../app/Http/Controller/MonthlyVatCheckActionController.php#L15)<br>Benutzeraktion / Funktion |
| Verarbeitung ausführen<br>`action.monthly_vat_check_action.process` | `GET/POST /admin/settings/monthly-vat-check/process` (main): `@superadmin` | [MonthlyVatCheckActionController.process](../../app/Http/Controller/MonthlyVatCheckActionController.php#L12)<br>Benutzeraktion / Funktion |
| Bericht erneut senden<br>`action.monthly_vat_check_action.resend` | `GET/POST /admin/settings/monthly-vat-check/resend` (main): `@superadmin`<br>`GET/POST /admin/vat-checks/resend` (main): `@superadmin` | [MonthlyVatCheckActionController.resend](../../app/Http/Controller/MonthlyVatCheckActionController.php#L13)<br>Benutzeraktion / Funktion |
| Prüflauf starten<br>`action.monthly_vat_check_action.run` | `GET/POST /admin/settings/monthly-vat-check/run` (main): `@superadmin` | [MonthlyVatCheckActionController.run](../../app/Http/Controller/MonthlyVatCheckActionController.php#L10)<br>Benutzeraktion / Funktion |
| HMRC-Anbindung testen<br>`action.monthly_vat_check_action.test_hmrc` | `GET/POST /admin/settings/monthly-vat-check/hmrc-test` (main): `@superadmin` | [MonthlyVatCheckActionController.testHmrc](../../app/Http/Controller/MonthlyVatCheckActionController.php#L16)<br>Benutzeraktion / Funktion |

## Umsatzpotential von Angeboten

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Bearbeiten<br>`action.offer_sales_potential.edit` | `GET/POST /admin/offers/sales-potential` (main): `offers.view, offers.edit, offers.sales_potential` | [OfferSalesPotentialController.edit](../../app/Http/Controller/OfferSalesPotentialController.php#L13)<br>Benutzeraktion / Funktion |

## Umsätze und Buchungszuordnungen

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Buchungsdetails öffnen<br>`action.revenue.booking_show` | `GET /admin/revenue/bookings/show` (main): `revenue.view` | [RevenueController.bookingShow](../../app/Http/Controller/RevenueController.php#L36)<br>Benutzeraktion / Funktion |
| Buchungen anzeigen<br>`action.revenue.bookings` | `GET /admin/revenue/bookings` (main): `revenue.view` | [RevenueController.bookings](../../app/Http/Controller/RevenueController.php#L35)<br>Benutzeraktion / Funktion |
| Kundenadressen abrufen<br>`action.revenue.customer_addresses` | `GET /admin/revenue/customer-addresses` (main): `revenue.view` | [RevenueController.customerAddresses](../../app/Http/Controller/RevenueController.php#L47)<br>Benutzeraktion / Funktion |
| Kundenzuordnung deaktivieren<br>`action.revenue.customer_mapping_disable` | `GET/POST /admin/revenue/customer-mapping-disable` (main): `revenue.manage` | [RevenueController.customerMappingDisable](../../app/Http/Controller/RevenueController.php#L97)<br>Benutzeraktion / Funktion |
| Kundenzuordnung speichern<br>`action.revenue.customer_mapping_save` | `GET/POST /admin/revenue/customer-mapping-save` (main): `revenue.manage` | [RevenueController.customerMappingSave](../../app/Http/Controller/RevenueController.php#L66)<br>Benutzeraktion / Funktion |
| Kundenzuordnungen anzeigen<br>`action.revenue.customer_mappings` | `GET /admin/revenue/customer-mappings` (main): `revenue.manage` | [RevenueController.customerMappings](../../app/Http/Controller/RevenueController.php#L37)<br>Benutzeraktion / Funktion |
| Kunden suchen<br>`action.revenue.customer_search` | `GET /admin/revenue/customer-search` (main): `revenue.view` | [RevenueController.customerSearch](../../app/Http/Controller/RevenueController.php#L41)<br>Benutzeraktion / Funktion |
| Zuordnung bearbeiten<br>`action.revenue.mapping_edit` | `GET /admin/revenue/mapping-edit` (main): `revenue.manage` | [RevenueController.mappingEdit](../../app/Http/Controller/RevenueController.php#L39)<br>Benutzeraktion / Funktion |
| Zuordnung speichern<br>`action.revenue.mapping_save` | `GET/POST /admin/revenue/mapping-save` (main): `revenue.manage` | [RevenueController.mappingSave](../../app/Http/Controller/RevenueController.php#L53)<br>Benutzeraktion / Funktion |
| Zuordnungen anzeigen<br>`action.revenue.mappings` | `GET /admin/revenue/mappings` (main): `revenue.manage` | [RevenueController.mappings](../../app/Http/Controller/RevenueController.php#L38)<br>Benutzeraktion / Funktion |
| Übersicht / Kennzahlen anzeigen<br>`action.revenue.overview` | `GET /admin/revenue` (main): `revenue.view`<br>`GET /admin/revenue/overview` (main): `revenue.view` | [RevenueController.overview](../../app/Http/Controller/RevenueController.php#L34)<br>Benutzeraktion / Funktion |

## Verbesserungsvorschläge

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Neu anlegen<br>`action.improvement_suggestion.create` | `POST /admin/improvement-suggestions/create` (main): `@login` | [ImprovementSuggestionController.create](../../app/Http/Controller/ImprovementSuggestionController.php#L21)<br>Benutzeraktion / Funktion |
| Antwortbild anzeigen<br>`action.improvement_suggestion.reply_image` | `GET /admin/settings/improvement-suggestions/reply-image` (main): `settings.view` | [ImprovementSuggestionController.replyImage](../../app/Http/Controller/ImprovementSuggestionController.php#L65)<br>Benutzeraktion / Funktion |
| Screenshot anzeigen<br>`action.improvement_suggestion.screenshot` | `GET /admin/settings/improvement-suggestions/screenshot` (main): `@login` | [ImprovementSuggestionController.screenshot](../../app/Http/Controller/ImprovementSuggestionController.php#L51)<br>Benutzeraktion / Funktion |

## Vorgänge mit Leads verknüpfen

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Suchen / Datensatz auswählen<br>`action.lead_link.search` | `GET /admin/leads/link-search` (main): `customers.view` | [LeadLinkController.search](../../app/Http/Controller/LeadLinkController.php#L10)<br>Benutzeraktion / Funktion |

## WeMail-Vorgangszuordnung

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Suchen / Datensatz auswählen<br>`action.we_mail_assignment_lookup.search` | `GET /mail/assign/search` (main): `customers.edit` | [WeMailAssignmentLookupController.search](../../app/Http/Controller/WeMailAssignmentLookupController.php#L12)<br>Benutzeraktion / Funktion |

## Wechselkurse und Treibstofftabellen

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Wechselkurse anzeigen / pflegen<br>`action.reference_data_tools.exchange_rates` | `GET /admin/tools/exchange-rates` (main): `@login` | [ReferenceDataToolsController.exchangeRates](../../app/Http/Controller/ReferenceDataToolsController.php#L26)<br>Benutzeraktion / Funktion |
| Treibstofftabelle anzeigen / pflegen<br>`action.reference_data_tools.fuel_table` | `GET /admin/tools/fuel-table` (main): `@login` | [ReferenceDataToolsController.fuelTable](../../app/Http/Controller/ReferenceDataToolsController.php#L10)<br>Benutzeraktion / Funktion |

## Wirksame Angebotsaktionsrechte

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.tenant_action.index` | `GET/POST /admin/tenant-actions` (main): `@login` | [TenantActionController.index](../../app/Http/Controller/TenantActionController.php#L11)<br>Benutzeraktion / Funktion |

## Öffentliche Angebotsdateien

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Kontaktfoto abrufen<br>`action.public_offer_asset.contact_photo` | `GET /angebot/contact-photo` (main): `@public` | [PublicOfferAssetController.contactPhoto](../../app/Http/Controller/PublicOfferAssetController.php#L9)<br>Öffentlich/Authentifizierung |
| Datei herunterladen<br>`action.public_offer_asset.download` | `GET /angebot/download` (main): `@public` | [PublicOfferAssetController.download](../../app/Http/Controller/PublicOfferAssetController.php#L16)<br>Öffentlich/Authentifizierung |
| Token gegen kurze Download-Sitzung tauschen | `POST /angebot/access` (main): `@public`; Link-ID, 256-Bit-Token, Domain-, Ablauf- und Widerrufsprüfung | [TenantPublicOfferController.access](../../app/Http/Controller/TenantPublicOfferController.php)<br>Öffentlicher Capability-Zugriff |

## Öffentliche Basisdateien

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Schriftdatei abrufen<br>`action.public_asset.font` | `GET /storage/fonts/*` (main): `@public` | [PublicAssetController.font](../../app/Http/Controller/PublicAssetController.php#L12)<br>Öffentlich/Authentifizierung |
| Crawler-Regeln abrufen<br>`action.public_asset.robots` | `GET /robots.txt` (main): `@public` | [PublicAssetController.robots](../../app/Http/Controller/PublicAssetController.php#L11)<br>Öffentlich/Authentifizierung |

## Öffentliche Signaturkontaktseiten

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Crawler-Regeln abrufen<br>`action.signature_contact.robots` | `GET /signatur/robots.txt` (main): `@public`<br>`GET /robots.txt` (signature-contact): `@public` | [SignatureContactController.robots](../../app/Http/Controller/SignatureContactController.php#L81)<br>Öffentlich/Authentifizierung |
| Detailansicht öffnen<br>`action.signature_contact.show` | `GET /` (signature-contact): `@public`<br>`GET /*` (signature-contact): `@public` | [SignatureContactController.show](../../app/Http/Controller/SignatureContactController.php#L18)<br>Öffentlich/Authentifizierung |
| Signaturkontaktseite über Alias öffnen<br>`action.signature_contact.show_mounted` | `GET /signatur` (main): `@public`<br>`GET /signatur/*` (main): `@public` | [SignatureContactController.showMounted](../../app/Http/Controller/SignatureContactController.php#L23)<br>Öffentlich/Authentifizierung |

## Öffentliches Anfrageformular

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Öffentliches Formular anzeigen / absenden<br>`action.public_request.form` | `GET/POST /anfrage` (main): `@public`<br>`GET/POST /request` (main): `@public` | [PublicRequestController.form](../../app/Http/Controller/PublicRequestController.php#L60)<br>Öffentlich/Authentifizierung |
| UID im öffentlichen Formular prüfen<br>`action.public_request.uid_check` | `POST /anfrage/uid-check` (main): `@public`<br>`POST /request/uid-check` (main): `@public` | [PublicRequestController.uidCheck](../../app/Http/Controller/PublicRequestController.php#L20)<br>Öffentlich/Authentifizierung |

## Öffentliches Angebotsportal

| Funktion / vorgeschlagenes Aktionsrecht | Zugriffswege und Ist-Routerregel | Codebeleg / Typ |
| --- | --- | --- |
| Übersicht öffnen / enthaltene Formularaktionen (siehe Unteraktionen)<br>`action.offer_portal.index` | `GET/POST /angebot` (main): `@public`; im Mandantenmodus sichere Link-ID plus Token-Fragment | [OfferPortalController.index](../../app/Http/Controller/OfferPortalController.php#L10), [TenantPublicOfferController](../../app/Http/Controller/TenantPublicOfferController.php)<br>Öffentlich/Authentifizierung |

## Zusätzliche Aktionen ohne eigene Routerregistrierung

| Funktion | Aktionsrecht | Beleg / Abgrenzung |
| --- | --- | --- |
| Kundenlink öffnen | `action.offers.customer_link.open` | [app/Views/offers/show.php](../../app/Views/offers/show.php) – UI-Verweis auf tokengebundenes Portal; separates internes Recht für Offenlegung/Öffnen des Links vorsehen. Externer Tokenzugriff bleibt eigener Schutzbereich. |
| Bearbeitung eines bereits versendeten Angebots entsperren | `action.offers.sent_edit.unlock` | [app/Http/OfferEditAccess.php](../../app/Http/OfferEditAccess.php) – Zusätzliche Bestätigung/Sonderfreigabe; nicht durch normales Bearbeiten ersetzen. |
