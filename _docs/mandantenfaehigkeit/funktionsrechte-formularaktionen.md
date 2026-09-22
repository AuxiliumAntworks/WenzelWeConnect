# Formular-Unteraktionen für die Rechtevergabe

Stand: 2026-09-21 · [Fachliche Regeln](funktionsrechte.md) · [Routenregister](funktionsrechte-routen.md).

**128 statisch belegte Formular-Aktionswerte.** Diese dürfen nicht unter einem einzigen Seitenrecht verschwinden. Die Fundstellen zeigen vorhandene Aktionsselektoren; sie beweisen für sich allein weder aktuelle Erreichbarkeit noch vollständige Autorisierung.

Gleiche Speicherfunktion mit anderer anschließender Navigation (Speichern, Speichern und schließen, Speichern und weiter) erhält grundsätzlich dasselbe Aktionsrecht. Fachliches Abschließen, Freigeben, Senden, Löschen oder Wiederherstellen bleibt separat. Generische Namen wie `save` gelten nur im genannten Formular, nie systemweit.

| Formular / Codebeleg | Funktion | Aktionsfeld und Wert |
| --- | --- | --- |
| [app/Views/TenderRenderer.php:599](../../app/Views/TenderRenderer.php#L599) | Öffentliche Anfrage beantworten | `action=answer` |
| [app/Views/TenderRenderer.php:600](../../app/Views/TenderRenderer.php#L600) | Öffentliche Anfrage ablehnen | `action=decline` |
| [app/Views/documents/edit.php:141](../../app/Views/documents/edit.php#L141) | Dokumentversion wiederherstellen | `document_action=restore_version` |
| [app/Views/documents/show.php:132](../../app/Views/documents/show.php#L132) | Interne Dokumentprüfung anfordern | `document_action=request_review` |
| [app/Views/documents/show.php:140](../../app/Views/documents/show.php#L140) | Dokument öffentlich freigeben | `document_action=release` |
| [app/Views/documents/show.php:143](../../app/Views/documents/show.php#L143) | Dokumentfreigabe widerrufen | `document_action=revoke` |
| [app/Views/documents/show.php:145](../../app/Views/documents/show.php#L145) | Dokument intern senden | `document_action=send_internal` |
| [app/Views/leads/address-maps.php:20](../../app/Views/leads/address-maps.php#L20) | Zuordnung entfernen | `action=remove` |
| [app/Views/leads/send-external.php:68](../../app/Views/leads/send-external.php#L68) | Speichern | `mail_action=save` |
| [app/Views/leads/send-external.php:70](../../app/Views/leads/send-external.php#L70) | Testversand ausführen | `mail_action=test` |
| [app/Views/leads/send-external.php:71](../../app/Views/leads/send-external.php#L71) | Versenden | `mail_action=send` |
| [app/Views/offers/address-maps.php:22](../../app/Views/offers/address-maps.php#L22) | Zuordnung entfernen | `action=remove` |
| [app/Views/offers/block-edit.php:20](../../app/Views/offers/block-edit.php#L20) | Aktuelle Bausteinvorlage laden | `w_save_action=load_current_block_template` |
| [app/Views/offers/block-edit.php:120](../../app/Views/offers/block-edit.php#L120) | Matrix einsetzen | `action=insert_matrix` |
| [app/Views/offers/block-edit.php:126](../../app/Views/offers/block-edit.php#L126) | Speichern | `w_save_action=save` |
| [app/Views/offers/block-edit.php:706](../../app/Views/offers/block-edit.php#L706) | Speichern | `save_action=save` |
| [app/Views/offers/block-edit.php:707](../../app/Views/offers/block-edit.php#L707) | Speichern und zur Übersicht | `save_action=save_overview` |
| [app/Views/offers/block-edit.php:708](../../app/Views/offers/block-edit.php#L708) | Speichern und weiter | `save_action=save_next` |
| [app/Views/offers/block-edit.php:709](../../app/Views/offers/block-edit.php#L709) | Baustein abschließen, speichern und weiter | `save_action=finish_save_next` |
| [app/Views/offers/form.php:47](../../app/Views/offers/form.php#L47) | Speichern | `save_action=save` |
| [app/Views/offers/form.php:47](../../app/Views/offers/form.php#L47) | Speichern und schließen | `save_action=save_close` |
| [app/Views/offers/freight-pdf-check.php:7](../../app/Views/offers/freight-pdf-check.php#L7) | Bausteininstanz aktivieren | `action=enable_block_instance` |
| [app/Views/offers/freight.php:117](../../app/Views/offers/freight.php#L117) | Excel-Matrix importieren | `action=import_offer_excel_matrix` |
| [app/Views/offers/freight.php:183](../../app/Views/offers/freight.php#L183) | Frachtassistent-Ergebnis übernehmen | `action=freight_assistant_apply` |
| [app/Views/offers/freight.php:244](../../app/Views/offers/freight.php#L244) | Matrix einsetzen | `action=insert_matrix` |
| [app/Views/offers/freight.php:250](../../app/Views/offers/freight.php#L250) | Matrixzeilen sortieren | `matrix_submit_action=sort_offer_matrix_rows_by_label` |
| [app/Views/offers/freight.php:250](../../app/Views/offers/freight.php#L250) | Angebotsmatrix speichern | `matrix_submit_action=save_offer_matrix` |
| [app/Views/offers/freight.php:250](../../app/Views/offers/freight.php#L250) | Angebotsmatrix speichern und schließen | `matrix_submit_action=save_offer_matrix_and_close` |
| [app/Views/offers/freight.php:250](../../app/Views/offers/freight.php#L250) | Angebotsmatrix löschen | `matrix_submit_action=delete_offer_matrix` |
| [app/Views/offers/freight.php:333](../../app/Views/offers/freight.php#L333) | Angebotsmatrix speichern | `action=save_offer_matrix` |
| [app/Views/offers/freight.php:362](../../app/Views/offers/freight.php#L362) | Matrixzeilen neu nummerieren | `action=renumber_offer_matrix_rows` |
| [app/Views/offers/freight.php:365](../../app/Views/offers/freight.php#L365) | Matrixpreise umrechnen | `action=convert_offer_matrix_prices` |
| [app/Views/offers/freight.php:367](../../app/Views/offers/freight.php#L367) | Zonenanpassung anwenden | `action=apply_offer_matrix_zone_adjustment` |
| [app/Views/offers/freight.php:375](../../app/Views/offers/freight.php#L375) | Angebotsmatrix-Zeile hinzufügen | `action=add_offer_matrix_row` |
| [app/Views/offers/public-portal.php:13](../../app/Views/offers/public-portal.php#L13) | Angebot als Kunde annehmen | `customer_action=accepted` |
| [app/Views/offers/public-portal.php:13](../../app/Views/offers/public-portal.php#L13) | Als Kunde Änderung anfordern | `customer_action=change_requested` |
| [app/Views/offers/public-portal.php:13](../../app/Views/offers/public-portal.php#L13) | Angebot als Kunde ablehnen | `customer_action=rejected` |
| [app/Views/sales-assignment/review.php:19](../../app/Views/sales-assignment/review.php#L19) | Freigeben | `action=approve` |
| [app/Views/sales-assignment/review.php:20](../../app/Views/sales-assignment/review.php#L20) | Freigabe ablehnen | `action=reject` |
| [app/Views/sales-assignment/settings.php:5](../../app/Views/sales-assignment/settings.php#L5) | Einstellungen speichern | `action=settings` |
| [app/Views/settings/block-groups.php:7](../../app/Views/settings/block-groups.php#L7) | Bausteingruppe speichern | `action=save_group` |
| [app/Views/settings/block-groups.php:27](../../app/Views/settings/block-groups.php#L27) | Bausteingruppe löschen | `action=delete_group` |
| [app/Views/settings/block-templates.php:36](../../app/Views/settings/block-templates.php#L36) | Vorlage speichern | `action=save_template` |
| [app/Views/settings/block-templates.php:68](../../app/Views/settings/block-templates.php#L68) | Vorlage löschen | `action=delete_template` |
| [app/Views/settings/blocks.php:27](../../app/Views/settings/blocks.php#L27) | Baustein anlegen | `action=create_block` |
| [app/Views/settings/blocks.php:41](../../app/Views/settings/blocks.php#L41) | Baustein-Editorart ändern | `action=change_block_editor_kind` |
| [app/Views/settings/blocks.php:46](../../app/Views/settings/blocks.php#L46) | Baustein speichern | `action=save_block` |
| [app/Views/settings/blocks.php:50](../../app/Views/settings/blocks.php#L50) | Baustein wiederherstellen | `action=restore_block` |
| [app/Views/settings/blocks.php:52](../../app/Views/settings/blocks.php#L52) | Baustein in Papierkorb legen | `action=soft_delete_block` |
| [app/Views/settings/contact-responsibility-matrix.php:19](../../app/Views/settings/contact-responsibility-matrix.php#L19) | Abteilungszuständigkeiten speichern | `action=save_department_responsibility` |
| [app/Views/settings/contact-responsibility-matrix.php:55](../../app/Views/settings/contact-responsibility-matrix.php#L55) | Fachbereich speichern | `action=save_area` |
| [app/Views/settings/contact-settings-departments.php:5](../../app/Views/settings/contact-settings-departments.php#L5) | Abteilung speichern | `action=save_department` |
| [app/Views/settings/contact-settings-editor.php:14](../../app/Views/settings/contact-settings-editor.php#L14) | Mitarbeiterkontakt speichern | `action=save_contact` |
| [app/Views/settings/contact-settings-editor.php:81](../../app/Views/settings/contact-settings-editor.php#L81) | Mitarbeiterkontakt löschen | `action=delete_contact` |
| [app/Views/settings/contact-settings-person-responsibilities.php:26](../../app/Views/settings/contact-settings-person-responsibilities.php#L26) | Kontaktzuständigkeiten speichern | `action=save_contact_responsibilities` |
| [app/Views/settings/contact-settings-roles.php:3](../../app/Views/settings/contact-settings-roles.php#L3) | Kontaktrolle speichern | `action=save_role` |
| [app/Views/settings/dashboard-greetings.php:76](../../app/Views/settings/dashboard-greetings.php#L76) | Begrüßungstext speichern | `action=save_quote` |
| [app/Views/settings/dashboard-greetings.php:135](../../app/Views/settings/dashboard-greetings.php#L135) | Begrüßungszeiten speichern | `action=save_time_settings` |
| [app/Views/settings/dashboard-greetings.php:165](../../app/Views/settings/dashboard-greetings.php#L165) | Begrüßungstext mit KI erzeugen | `action=ai_generate` |
| [app/Views/settings/dashboard-greetings.php:191](../../app/Views/settings/dashboard-greetings.php#L191) | KI-Einstellungen speichern | `action=save_ai_settings` |
| [app/Views/settings/dashboard-greetings.php:256](../../app/Views/settings/dashboard-greetings.php#L256) | Begrüßungstext deaktivieren | `action=deactivate_quote` |
| [app/Views/settings/global-variables.php:5](../../app/Views/settings/global-variables.php#L5) | Variable speichern | `action=save_variable` |
| [app/Views/settings/global-variables.php:9](../../app/Views/settings/global-variables.php#L9) | Variable löschen | `action=delete_variable` |
| [app/Views/settings/intermodal-terminals.php:3](../../app/Views/settings/intermodal-terminals.php#L3) | Löschen | `action=delete` |
| [app/Views/settings/intermodal.php:20](../../app/Views/settings/intermodal.php#L20) | Intermodal-Leistungen speichern | `action=services` |
| [app/Views/settings/intermodal.php:35](../../app/Views/settings/intermodal.php#L35) | Intermodal-Segment speichern | `action=segment` |
| [app/Views/settings/intermodal.php:62](../../app/Views/settings/intermodal.php#L62) | Intermodal-Verbindungen erzeugen | `action=generate_connections` |
| [app/Views/settings/intermodal.php:83](../../app/Views/settings/intermodal.php#L83) | Intermodal-Verbindung speichern | `action=connection` |
| [app/Views/settings/mail.php:16](../../app/Views/settings/mail.php#L16) | Mailkonfiguration speichern | `mail_settings_action=save_mail_settings` |
| [app/Views/settings/matrix-admin.php:13](../../app/Views/settings/matrix-admin.php#L13) | Matrix klonen | `action=clone_matrix` |
| [app/Views/settings/offer-numbering.php:37](../../app/Views/settings/offer-numbering.php#L37) | Angebotsfirmen speichern | `settings_action=save_companies` |
| [app/Views/settings/offer-structure.php:5](../../app/Views/settings/offer-structure.php#L5) | Standardwerte wiederherstellen | `action=reset_defaults` |
| [app/Views/settings/offer-validation.php:10](../../app/Views/settings/offer-validation.php#L10) | Speichern | `action=save` |
| [app/Views/settings/offer-validation.php:10](../../app/Views/settings/offer-validation.php#L10) | Standardwerte wiederherstellen | `action=reset_defaults` |
| [app/Views/settings/services.php:118](../../app/Views/settings/services.php#L118) | Löschen | `action=delete` |
| [app/Views/settings/signatures.php:70](../../app/Views/settings/signatures.php#L70) | Werbeinhalt aktivieren / deaktivieren | `action=ad_status` |
| [app/Views/settings/tariff-countries.php:9](../../app/Views/settings/tariff-countries.php#L9) | Tarifland speichern | `action=save_country` |
| [app/Views/settings/tariff-matrix-preview.php:56](../../app/Views/settings/tariff-matrix-preview.php#L56) | Matrixschema importieren | `action=import_matrix_schema` |
| [app/Views/settings/tariff-matrix.php:75](../../app/Views/settings/tariff-matrix.php#L75) | Matriximport prüfen | `action=preview_matrix_import` |
| [app/Views/settings/tariff-matrix.php:87](../../app/Views/settings/tariff-matrix.php#L87) | Aktuelle Matrix kopieren | `action=copy_current_matrix` |
| [app/Views/settings/tariff-matrix.php:98](../../app/Views/settings/tariff-matrix.php#L98) | Matrix-Grunddaten speichern | `action=save_matrix_meta` |
| [app/Views/settings/tariff-matrix.php:132](../../app/Views/settings/tariff-matrix.php#L132) | Zone löschen | `action=delete_zone` |
| [app/Views/settings/tariff-matrix.php:136](../../app/Views/settings/tariff-matrix.php#L136) | Preiszeile hinzufügen | `action=add_price_row` |
| [app/Views/settings/tariff-matrix.php:136](../../app/Views/settings/tariff-matrix.php#L136) | Matrixpreise speichern | `action=save_prices` |
| [app/Views/settings/text-templates.php:3](../../app/Views/settings/text-templates.php#L3) | Bestehende Texte gesammelt auf Blocksatz umstellen | `action=apply_justify_existing_texts` |
| [app/Views/settings/text-templates.php:4](../../app/Views/settings/text-templates.php#L4) | Vorlage speichern | `action=save_template` |
| [app/Views/settings/text-templates.php:5](../../app/Views/settings/text-templates.php#L5) | Vorlage löschen | `action=delete_template` |
| [app/Views/settings/zone-model-import.php:57](../../app/Views/settings/zone-model-import.php#L57) | Vorschau anzeigen | `action=preview` |
| [app/Views/settings/zone-model-import.php:109](../../app/Views/settings/zone-model-import.php#L109) | Import ausführen | `action=import` |
| [app/Views/settings/zone-models.php:3](../../app/Views/settings/zone-models.php#L3) | Zonenmodell speichern | `action=save_zone_model` |
| [app/Views/settings/zone-models.php:4](../../app/Views/settings/zone-models.php#L4) | Zonenmodell aktivieren / deaktivieren | `action=toggle_zone_model` |
| [app/Views/settings/zone-models.php:5](../../app/Views/settings/zone-models.php#L5) | Zonenmodell-Zone speichern | `action=save_model_zone` |
| [app/Views/settings/zone-models.php:6](../../app/Views/settings/zone-models.php#L6) | Zonenmodell-Bereich speichern | `action=save_model_range` |
| [app/Views/shippingnet-addresses/index.php:16](../../app/Views/shippingnet-addresses/index.php#L16) | Verarbeitung erneut versuchen | `action=retry` |
| [app/Views/shippingnet-addresses/index.php:22](../../app/Views/shippingnet-addresses/index.php#L22) | Einstellungen speichern | `action=settings` |
| [app/Views/shippingnet-addresses/index.php:33](../../app/Views/shippingnet-addresses/index.php#L33) | Vorschau anzeigen | `action=preview` |
| [app/Views/shippingnet-addresses/index.php:56](../../app/Views/shippingnet-addresses/index.php#L56) | Verarbeitung starten | `action=run` |
| [app/Views/shippingnet-addresses/index.php:61](../../app/Views/shippingnet-addresses/index.php#L61) | Ergebnisseite abrufen | `action=page` |
| [app/Views/shippingnet-addresses/missing.php:16](../../app/Views/shippingnet-addresses/missing.php#L16) | Fehlenden Datensatz bestätigen | `action=acknowledge` |
| [app/Views/system/build-check.php:17](../../app/Views/system/build-check.php#L17) | Opcode-Cache zurücksetzen | `action=invalidate_opcache` |
| [app/Views/system/cron-jobs.php:20](../../app/Views/system/cron-jobs.php#L20) | Cron-Zugangsschlüssel rotieren | `action=rotate` |
| [app/Views/system/improvement-suggestion-show.php:27](../../app/Views/system/improvement-suggestion-show.php#L27) | Antwort senden | `action=reply` |
| [app/Views/system/improvement-suggestion-show.php:53](../../app/Views/system/improvement-suggestion-show.php#L53) | Status ändern | `action=status` |
| [app/Views/system/improvement-suggestion-show.php:58](../../app/Views/system/improvement-suggestion-show.php#L58) | Nachricht erneut senden | `action=resend` |
| [app/Views/system/improvement-suggestion-show.php:62](../../app/Views/system/improvement-suggestion-show.php#L62) | Eingangsbestätigung erneut senden | `action=resend_confirmation` |
| [app/Views/system/logging.php:49](../../app/Views/system/logging.php#L49) | Protokollierte Änderung rückgängig machen | `action=revert` |
| [app/Views/system/mssql-contacts.php:87](../../app/Views/system/mssql-contacts.php#L87) | Adressprüfung einreihen | `action=queue_address_test` |
| [app/Views/system/mssql-contacts.php:127](../../app/Views/system/mssql-contacts.php#L127) | Adresszuordnungen gesammelt speichern | `action=bulk_save_address0_mappings` |
| [app/Views/system/mssql-contacts.php:127](../../app/Views/system/mssql-contacts.php#L127) | Fehlende Daten gesammelt ergänzen | `action=bulk_fill_missing_data` |
| [app/Views/system/mssql-contacts.php:206](../../app/Views/system/mssql-contacts.php#L206) | Adresszuordnung speichern | `action=save_address0_mapping` |
| [app/Views/system/mssql-contacts.php:227](../../app/Views/system/mssql-contacts.php#L227) | Firmenbeziehung anlegen | `action=create_child_company_relationship` |
| [app/Views/system/mssql-contacts.php:236](../../app/Views/system/mssql-contacts.php#L236) | Fehlende Adressdaten ergänzen | `action=fill_missing_address_data` |
| [app/Views/system/roles.php:27](../../app/Views/system/roles.php#L27) | Löschen | `action=delete` |
| [app/Views/system/status.php:27](../../app/Views/system/status.php#L27) | PDF-Diagnose konfigurieren | `action=save_pdf_debug` |
| [app/Views/system/tariffs.php:26](../../app/Views/system/tariffs.php#L26) | Tarifsatz speichern | `action=save_tariff_set` |
| [app/Views/system/tariffs.php:78](../../app/Views/system/tariffs.php#L78) | Tarifsatz löschen | `action=delete_tariff_set` |
| [app/Views/system/trusted-networks.php:68](../../app/Views/system/trusted-networks.php#L68) | Browser-Testzugang erstellen | `action=create_browser_test_access` |
| [app/Views/system/trusted-networks.php:81](../../app/Views/system/trusted-networks.php#L81) | Browser-Testzugang widerrufen | `action=revoke_browser_test_access` |
| [app/Views/system/trusted-networks.php:100](../../app/Views/system/trusted-networks.php#L100) | Löschen | `action=delete` |
| [app/Views/tools/transport-vehicles.php:16](../../app/Views/tools/transport-vehicles.php#L16) | Standardanhänger speichern | `action=save_default_trailer` |
| [app/Views/users/edit.php:122](../../app/Views/users/edit.php#L122) | Alle Geräte widerrufen | `action=revoke_all_devices` |
| [app/Views/users/edit.php:140](../../app/Views/users/edit.php#L140) | Einzelnes Gerät widerrufen | `action=revoke_device` |
| [app/Views/users/edit.php:149](../../app/Views/users/edit.php#L149) | Geräteeinladung erstellen | `action=create_device_invite` |
| [app/Views/users/profile.php:22](../../app/Views/users/profile.php#L22) | Eigene Benutzereinstellungen speichern | `action=save_user_preferences` |
| [app/Views/users/reassign.php:22](../../app/Views/users/reassign.php#L22) | Vorschau anzeigen | `reassign_action=preview` |
| [app/Views/users/reassign.php:37](../../app/Views/users/reassign.php#L37) | Änderungen übernehmen | `reassign_action=apply` |
| [app/Views/users/signature.php:18](../../app/Views/users/signature.php#L18) | Signatur aus Verzeichnis importieren | `action=import_ad` |
| [app/Views/users/signature.php:71](../../app/Views/users/signature.php#L71) | Signaturlayout speichern | `action=save_layout` |

## Zusätzliche Backend-Verzweigungen

**99 Fundstellen** für direkte Vergleiche von `$action`. Diese ergänzen unter anderem dynamisch erzeugte Freigabeentscheidungen. Technische Werte sind keine automatisch freizugebenden Rechte; der jeweilige Controller-/Servicekontext ist maßgeblich. Die Prüfung erkennt keine beliebige dynamische PHP-/JavaScript-Auswertung.

| Codebeleg | Aktionswert |
| --- | --- |
| [app/Http/Controller/ContactSettingsController.php:106](../../app/Http/Controller/ContactSettingsController.php#L106) | `delete_contact` |
| [app/Http/Controller/ContactSettingsController.php:155](../../app/Http/Controller/ContactSettingsController.php#L155) | `save_department` |
| [app/Http/Controller/ContactSettingsController.php:185](../../app/Http/Controller/ContactSettingsController.php#L185) | `save_department_responsibility` |
| [app/Http/Controller/ContactSettingsController.php:197](../../app/Http/Controller/ContactSettingsController.php#L197) | `save_area` |
| [app/Http/Controller/ContactSettingsController.php:209](../../app/Http/Controller/ContactSettingsController.php#L209) | `save_contact_responsibilities` |
| [app/Http/Controller/ContactSettingsController.php:229](../../app/Http/Controller/ContactSettingsController.php#L229) | `save_role` |
| [app/Http/Controller/ContactSettingsController.php:242](../../app/Http/Controller/ContactSettingsController.php#L242) | `save_contact` |
| [app/Http/Controller/CustomerDocumentController.php:407](../../app/Http/Controller/CustomerDocumentController.php#L407) | `request_review` |
| [app/Http/Controller/CustomerDocumentController.php:434](../../app/Http/Controller/CustomerDocumentController.php#L434) | `approve` |
| [app/Http/Controller/CustomerDocumentController.php:434](../../app/Http/Controller/CustomerDocumentController.php#L434) | `reject` |
| [app/Http/Controller/CustomerDocumentController.php:471](../../app/Http/Controller/CustomerDocumentController.php#L471) | `restore_version` |
| [app/Http/Controller/CustomerDocumentController.php:533](../../app/Http/Controller/CustomerDocumentController.php#L533) | `release` |
| [app/Http/Controller/CustomerDocumentController.php:538](../../app/Http/Controller/CustomerDocumentController.php#L538) | `release_and_send` |
| [app/Http/Controller/CustomerDocumentController.php:552](../../app/Http/Controller/CustomerDocumentController.php#L552) | `revoke` |
| [app/Http/Controller/CustomerDocumentController.php:555](../../app/Http/Controller/CustomerDocumentController.php#L555) | `send_contact` |
| [app/Http/Controller/CustomerDocumentController.php:559](../../app/Http/Controller/CustomerDocumentController.php#L559) | `send_internal` |
| [app/Http/Controller/OfferBlockTemplateController.php:84](../../app/Http/Controller/OfferBlockTemplateController.php#L84) | `delete_template` |
| [app/Http/Controller/OfferSettingsController.php:134](../../app/Http/Controller/OfferSettingsController.php#L134) | `delete_variable` |
| [app/Http/Controller/OfferSettingsController.php:166](../../app/Http/Controller/OfferSettingsController.php#L166) | `reset_defaults` |
| [app/Http/Controller/OfferSettingsController.php:203](../../app/Http/Controller/OfferSettingsController.php#L203) | `delete_sector` |
| [app/Http/Controller/OfferSettingsController.php:224](../../app/Http/Controller/OfferSettingsController.php#L224) | `delete_category` |
| [app/Http/Controller/OfferSettingsController.php:286](../../app/Http/Controller/OfferSettingsController.php#L286) | `delete_template` |
| [app/Http/Controller/OfferSettingsController.php:290](../../app/Http/Controller/OfferSettingsController.php#L290) | `apply_justify_existing_texts` |
| [app/Http/Controller/OfferSettingsController.php:339](../../app/Http/Controller/OfferSettingsController.php#L339) | `save_zone_model` |
| [app/Http/Controller/OfferSettingsController.php:340](../../app/Http/Controller/OfferSettingsController.php#L340) | `toggle_zone_model` |
| [app/Http/Controller/OfferSettingsController.php:341](../../app/Http/Controller/OfferSettingsController.php#L341) | `save_model_zone` |
| [app/Http/Controller/OfferSettingsController.php:342](../../app/Http/Controller/OfferSettingsController.php#L342) | `save_model_range` |
| [app/Http/Controller/OfferSettingsController.php:836](../../app/Http/Controller/OfferSettingsController.php#L836) | `save_prices` |
| [app/Http/Controller/OfferSettingsController.php:840](../../app/Http/Controller/OfferSettingsController.php#L840) | `copy_current_matrix` |
| [app/Http/Controller/OfferSettingsController.php:858](../../app/Http/Controller/OfferSettingsController.php#L858) | `preview_matrix_import` |
| [app/Http/Controller/OfferSettingsController.php:875](../../app/Http/Controller/OfferSettingsController.php#L875) | `import_matrix_schema` |
| [app/Http/Controller/OfferSettingsController.php:890](../../app/Http/Controller/OfferSettingsController.php#L890) | `save_matrix_meta` |
| [app/Http/Controller/OfferSettingsController.php:937](../../app/Http/Controller/OfferSettingsController.php#L937) | `add_price_row` |
| [app/Http/Controller/OfferSettingsController.php:969](../../app/Http/Controller/OfferSettingsController.php#L969) | `delete_price_row` |
| [app/Http/Controller/OfferSettingsController.php:978](../../app/Http/Controller/OfferSettingsController.php#L978) | `delete_zone` |
| [app/Http/Controller/OfferSettingsController.php:1178](../../app/Http/Controller/OfferSettingsController.php#L1178) | `clone_matrix` |
| [app/Http/Controller/SalesAssignmentController.php:76](../../app/Http/Controller/SalesAssignmentController.php#L76) | `approve` |
| [app/Http/Controller/ShippingnetAddressController.php:32](../../app/Http/Controller/ShippingnetAddressController.php#L32) | `settings` |
| [app/Http/Controller/ShippingnetAddressController.php:35](../../app/Http/Controller/ShippingnetAddressController.php#L35) | `acknowledge` |
| [app/Http/Controller/ShippingnetAddressController.php:38](../../app/Http/Controller/ShippingnetAddressController.php#L38) | `resolve` |
| [app/Http/Controller/ShippingnetAddressController.php:42](../../app/Http/Controller/ShippingnetAddressController.php#L42) | `retry` |
| [app/Http/Controller/ShippingnetAddressController.php:51](../../app/Http/Controller/ShippingnetAddressController.php#L51) | `page` |
| [app/Http/Controller/ShippingnetAddressController.php:57](../../app/Http/Controller/ShippingnetAddressController.php#L57) | `run` |
| [app/Http/Controller/SystemAdministrationController.php:659](../../app/Http/Controller/SystemAdministrationController.php#L659) | `create_browser_test_access` |
| [app/Http/Controller/SystemAdministrationController.php:684](../../app/Http/Controller/SystemAdministrationController.php#L684) | `revoke_browser_test_access` |
| [app/Http/Controller/SystemAdministrationController.php:692](../../app/Http/Controller/SystemAdministrationController.php#L692) | `delete` |
| [app/Http/Controller/SystemAdministrationController.php:1100](../../app/Http/Controller/SystemAdministrationController.php#L1100) | `resend` |
| [app/Http/Controller/SystemAdministrationController.php:1104](../../app/Http/Controller/SystemAdministrationController.php#L1104) | `resend_confirmation` |
| [app/Http/Controller/SystemAdministrationController.php:1108](../../app/Http/Controller/SystemAdministrationController.php#L1108) | `reply` |
| [app/Http/Controller/SystemAdministrationController.php:1185](../../app/Http/Controller/SystemAdministrationController.php#L1185) | `save_tariff_set` |
| [app/Http/Controller/SystemAdministrationController.php:1272](../../app/Http/Controller/SystemAdministrationController.php#L1272) | `delete_tariff_set` |
| [app/Services/DashboardGreetingSettingsService.php:12](../../app/Services/DashboardGreetingSettingsService.php#L12) | `save_time_settings` |
| [app/Services/DashboardGreetingSettingsService.php:38](../../app/Services/DashboardGreetingSettingsService.php#L38) | `save_ai_settings` |
| [app/Services/DashboardGreetingSettingsService.php:49](../../app/Services/DashboardGreetingSettingsService.php#L49) | `ai_generate` |
| [app/Services/DashboardGreetingSettingsService.php:55](../../app/Services/DashboardGreetingSettingsService.php#L55) | `deactivate_quote` |
| [app/Services/OfferApprovalActionService.php:28](../../app/Services/OfferApprovalActionService.php#L28) | `request` |
| [app/Services/OfferApprovalActionService.php:63](../../app/Services/OfferApprovalActionService.php#L63) | `approve` |
| [app/Services/OfferApprovalActionService.php:88](../../app/Services/OfferApprovalActionService.php#L88) | `reject` |
| [app/Services/OfferBlockCatalogActionService.php:15](../../app/Services/OfferBlockCatalogActionService.php#L15) | `renumber_templates` |
| [app/Services/OfferBlockCatalogActionService.php:40](../../app/Services/OfferBlockCatalogActionService.php#L40) | `renumber_templates_and_offers` |
| [app/Services/OfferBlockCatalogActionService.php:106](../../app/Services/OfferBlockCatalogActionService.php#L106) | `change_block_editor_kind` |
| [app/Services/OfferBlockCatalogActionService.php:173](../../app/Services/OfferBlockCatalogActionService.php#L173) | `soft_delete_block` |
| [app/Services/OfferBlockCatalogActionService.php:173](../../app/Services/OfferBlockCatalogActionService.php#L173) | `delete_block` |
| [app/Services/OfferBlockCatalogActionService.php:216](../../app/Services/OfferBlockCatalogActionService.php#L216) | `restore_block` |
| [app/Services/OfferBlockCatalogActionService.php:228](../../app/Services/OfferBlockCatalogActionService.php#L228) | `create_block` |
| [app/Services/OfferBlockGroupSettingsService.php:19](../../app/Services/OfferBlockGroupSettingsService.php#L19) | `save_group` |
| [app/Services/OfferBlockGroupSettingsService.php:87](../../app/Services/OfferBlockGroupSettingsService.php#L87) | `delete_group` |
| [app/Services/OfferDiagnosticService.php:19](../../app/Services/OfferDiagnosticService.php#L19) | `enable_block_instance` |
| [app/Services/OfferFreightSaveService.php:22](../../app/Services/OfferFreightSaveService.php#L22) | `freight_assistant_apply` |
| [app/Services/OfferFreightSaveService.php:65](../../app/Services/OfferFreightSaveService.php#L65) | `delete_line` |
| [app/Services/OfferFreightSaveService.php:78](../../app/Services/OfferFreightSaveService.php#L78) | `import_offer_excel_matrix` |
| [app/Services/OfferFreightSaveService.php:200](../../app/Services/OfferFreightSaveService.php#L200) | `save_price_matrix` |
| [app/Services/OfferFreightSaveService.php:226](../../app/Services/OfferFreightSaveService.php#L226) | `insert_matrix` |
| [app/Services/OfferFreightSaveService.php:247](../../app/Services/OfferFreightSaveService.php#L247) | `sort_offer_matrix_rows_by_label` |
| [app/Services/OfferFreightSaveService.php:256](../../app/Services/OfferFreightSaveService.php#L256) | `renumber_offer_matrix_rows` |
| [app/Services/OfferFreightSaveService.php:313](../../app/Services/OfferFreightSaveService.php#L313) | `convert_offer_matrix_prices` |
| [app/Services/OfferFreightSaveService.php:366](../../app/Services/OfferFreightSaveService.php#L366) | `move_offer_matrix_row` |
| [app/Services/OfferFreightSaveService.php:414](../../app/Services/OfferFreightSaveService.php#L414) | `delete_offer_matrix_row` |
| [app/Services/OfferFreightSaveService.php:434](../../app/Services/OfferFreightSaveService.php#L434) | `save_offer_matrix_and_close` |
| [app/Services/OfferFreightSaveService.php:475](../../app/Services/OfferFreightSaveService.php#L475) | `add_offer_matrix_row` |
| [app/Services/OfferFreightSaveService.php:542](../../app/Services/OfferFreightSaveService.php#L542) | `apply_offer_matrix_zone_adjustment` |
| [app/Services/OfferFreightSaveService.php:634](../../app/Services/OfferFreightSaveService.php#L634) | `push_offer_matrix_to_general` |
| [app/Services/OfferFreightSaveService.php:656](../../app/Services/OfferFreightSaveService.php#L656) | `save_offer_matrix_basis` |
| [app/Services/OfferFreightSaveService.php:715](../../app/Services/OfferFreightSaveService.php#L715) | `save_offer_matrix_as_new_general` |
| [app/Services/OfferPortalActionService.php:32](../../app/Services/OfferPortalActionService.php#L32) | `change_requested` |
| [app/Services/OfferPortalActionService.php:35](../../app/Services/OfferPortalActionService.php#L35) | `accepted` |
| [app/Services/OfferPortalNotificationService.php:40](../../app/Services/OfferPortalNotificationService.php#L40) | `accepted` |
| [app/Services/OfferServicesSettingsService.php:39](../../app/Services/OfferServicesSettingsService.php#L39) | `delete` |
| [app/Services/OfferTariffCountrySettingsService.php:23](../../app/Services/OfferTariffCountrySettingsService.php#L23) | `save_country` |
| [app/Services/ShippingnetAddressMatcher.php:82](../../app/Services/ShippingnetAddressMatcher.php#L82) | `assign` |
| [app/Services/ShippingnetAddressMatcher.php:83](../../app/Services/ShippingnetAddressMatcher.php#L83) | `new_customer` |
| [app/Services/ShippingnetDecisionService.php:71](../../app/Services/ShippingnetDecisionService.php#L71) | `new_vies` |
| [app/Services/ShippingnetDecisionService.php:118](../../app/Services/ShippingnetDecisionService.php#L118) | `preserve_vies` |
| [app/Services/ShippingnetDecisionService.php:123](../../app/Services/ShippingnetDecisionService.php#L123) | `assign` |
| [app/Services/ShippingnetDecisionService.php:128](../../app/Services/ShippingnetDecisionService.php#L128) | `new_branch` |
| [app/Services/TenderPublicRequestActionService.php:13](../../app/Services/TenderPublicRequestActionService.php#L13) | `decline` |
| [app/Services/WeMailComposeService.php:82](../../app/Services/WeMailComposeService.php#L82) | `reply` |
| [app/Services/WeMailComposeService.php:84](../../app/Services/WeMailComposeService.php#L84) | `reply_all` |
| [app/Services/WeMailComposeService.php:91](../../app/Services/WeMailComposeService.php#L91) | `forward` |
