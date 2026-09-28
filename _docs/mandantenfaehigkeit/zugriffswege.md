# Mandantenfähigkeit – HTTP- und Einstiegspunktinventar

Stand: 17.09.2026 · Quellcodebasis `21a351f` · [Bestandsmatrix und Prüfvorgaben](../mandantenfaehigkeit-bestandsmatrix.md).

**657 Registrierungen der Hauptanwendung und 4 des separaten Kontakttools.** Gezählt wird je Oberfläche, HTTP-Methode und normalisiertem Pfad; Aliasse zählen einzeln. `HEAD` verwendet laut Router die GET-Regel und ist nicht separat gezählt. Wildcards decken mehrere konkrete URLs ab.

Erhebung: ausschließlich `app/Http/Router.php` laden, `app/Http/routes.php` einmal je Oberfläche `main`/`signature-contact` registrieren und die private Routentabelle per Reflection lesen. Kein Bootstrap, keine Controllerinstanz, kein Dispatch, keine Datenbank und kein HTTP-Aufruf.

**Ist-Zugriff** ist die deklarierte Routerregel, nicht der vollständige Objektzugriff: Controller/Service können zusätzliche Token-, Eigentümer-, CSRF-, Cron- oder Postfachprüfungen vornehmen. `@public` heißt nur „keine zentrale Loginpflicht“, nicht „ohne Schutz“. Z-Klassen sind Arbeitszuordnungen; die Ressource bestimmt den endgültigen G/M/F-Umfang.

| Oberfläche | Methode | Pfad | Controller / Aktion | Ist-Zugriff | Prüfung | Zielumfang |
| --- | --- | --- | --- | --- | --- | --- |
| main | GET | `/` | [DashboardController](../../app/Http/Controller/DashboardController.php)::index | `@login` | Z02 | G + M |
| main | GET | `/admin` | [DashboardController](../../app/Http/Controller/DashboardController.php)::index | `@login` | Z02 | G + M |
| main | GET | `/admin/2fa` | [AuthenticationController](../../app/Http/Controller/AuthenticationController.php)::twoFactor | `@public` | Z01 | G + M |
| main | GET | `/admin/address-book-sync` | [CustomerContactController](../../app/Http/Controller/CustomerContactController.php)::addressBook | `customers.view` | Z02 | G + M |
| main | GET | `/admin/asset` | [BrandAssetController](../../app/Http/Controller/BrandAssetController.php)::adminAsset | `@login` | Z06 | G + M + F |
| main | POST | `/admin/customer-address/delete` | [CustomerAddressController](../../app/Http/Controller/CustomerAddressController.php)::delete | `customers.edit` | Z02 | G + M |
| main | GET | `/admin/customer-address/edit` | [CustomerAddressController](../../app/Http/Controller/CustomerAddressController.php)::edit | `customers.edit` | Z02 | G + M |
| main | POST | `/admin/customer-address/edit` | [CustomerAddressController](../../app/Http/Controller/CustomerAddressController.php)::edit | `customers.edit` | Z02 | G + M |
| main | GET | `/admin/customer-addresses` | [CustomerAddressController](../../app/Http/Controller/CustomerAddressController.php)::index | `customers.view` | Z02 | G + M |
| main | GET | `/admin/customer-addresses/search` | [CustomerAddressController](../../app/Http/Controller/CustomerAddressController.php)::search | `customers.view` | Z03 | G + M |
| main | POST | `/admin/customer-contact/address-book-sync` | [CustomerContactController](../../app/Http/Controller/CustomerContactController.php)::syncAddressBook | `customers.view` | Z02 | G + M |
| main | POST | `/admin/customer-contact/delete` | [CustomerContactController](../../app/Http/Controller/CustomerContactController.php)::delete | `customers.edit` | Z02 | G + M |
| main | GET | `/admin/customer-contact/edit` | [CustomerContactController](../../app/Http/Controller/CustomerContactController.php)::edit | `customers.edit` | Z02 | G + M |
| main | POST | `/admin/customer-contact/edit` | [CustomerContactController](../../app/Http/Controller/CustomerContactController.php)::edit | `customers.edit` | Z02 | G + M |
| main | GET | `/admin/customer-contact/introduction` | [CustomerContactController](../../app/Http/Controller/CustomerContactController.php)::introduction | `customers.view` | Z02 | G + M |
| main | POST | `/admin/customer-contact/introduction` | [CustomerContactController](../../app/Http/Controller/CustomerContactController.php)::introduction | `customers.edit` | Z02 | G + M |
| main | GET | `/admin/customer-contacts` | [CustomerContactController](../../app/Http/Controller/CustomerContactController.php)::index | `customers.view` | Z02 | G + M |
| main | POST | `/admin/customer-contacts` | [CustomerContactController](../../app/Http/Controller/CustomerContactController.php)::index | `customers.edit` | Z02 | G + M |
| main | POST | `/admin/customer-contacts/address-book-process-queue` | [CustomerContactController](../../app/Http/Controller/CustomerContactController.php)::processAddressBookQueue | `customers.view` | Z02 | G + M |
| main | POST | `/admin/customer-contacts/address-book-sync-all` | [CustomerContactController](../../app/Http/Controller/CustomerContactController.php)::syncAllAddressBook | `customers.view` | Z02 | G + M |
| main | GET | `/admin/customer-contacts/search` | [CustomerContactController](../../app/Http/Controller/CustomerContactController.php)::search | `customers.view` | Z03 | G + M |
| main | GET | `/admin/customers` | [CustomerController](../../app/Http/Controller/CustomerController.php)::index | `customers.view` | Z02 | G + M |
| main | POST | `/admin/customers/address-duplicates` | [CustomerController](../../app/Http/Controller/CustomerController.php)::addressDuplicates | `customers.edit` | Z02 | G + M |
| main | POST | `/admin/customers/check-vat` | [CustomerController](../../app/Http/Controller/CustomerController.php)::checkVat | `customers.edit` | Z02 | G + M |
| main | GET | `/admin/customers/create` | [CustomerController](../../app/Http/Controller/CustomerController.php)::create | `customers.edit` | Z02 | G + M |
| main | POST | `/admin/customers/create` | [CustomerController](../../app/Http/Controller/CustomerController.php)::create | `customers.edit` | Z02 | G + M |
| main | GET | `/admin/customers/creation-log` | [CustomerCreationLogController](../../app/Http/Controller/CustomerCreationLogController.php)::index | `@superadmin` | Z02 | G + M |
| main | POST | `/admin/customers/default-offer-contacts` | [CustomerController](../../app/Http/Controller/CustomerController.php)::saveDefaultOfferContacts | `customers.edit` | Z02 | G + M |
| main | GET | `/admin/customers/edit` | [CustomerController](../../app/Http/Controller/CustomerController.php)::edit | `customers.edit` | Z02 | G + M |
| main | POST | `/admin/customers/edit` | [CustomerController](../../app/Http/Controller/CustomerController.php)::edit | `customers.edit` | Z02 | G + M |
| main | GET | `/admin/customers/export` | [CustomerController](../../app/Http/Controller/CustomerController.php)::export | `customers.view` | Z03 | G + M |
| main | GET | `/admin/customers/logo` | [CustomerController](../../app/Http/Controller/CustomerController.php)::logo | `customers.view` | Z02 | G + M |
| main | GET | `/admin/customers/offer-analysis` | [CustomerController](../../app/Http/Controller/CustomerController.php)::offerAnalysis | `offers.analytics` | Z03 | G + M |
| main | GET | `/admin/customers/open-by-phone` | [CustomerController](../../app/Http/Controller/CustomerController.php)::openByPhone | `customers.view` | Z02 | G + M |
| main | POST | `/admin/customers/price-lists/activate` | [CustomerController](../../app/Http/Controller/CustomerController.php)::activatePriceList | `customers.edit` | Z02 | G + M |
| main | POST | `/admin/customers/price-lists/configure-access` | [CustomerController](../../app/Http/Controller/CustomerController.php)::configureFormPriceList | `customers.edit` | Z02 | G + M |
| main | POST | `/admin/customers/price-lists/generate` | [CustomerController](../../app/Http/Controller/CustomerController.php)::generatePriceList | `customers.edit` | Z02 | G + M |
| main | POST | `/admin/customers/request-access/generate` | [CustomerController](../../app/Http/Controller/CustomerController.php)::generateRequestAccess | `customers.edit` | Z02 | G + M |
| main | POST | `/admin/customers/request-access/update` | [CustomerController](../../app/Http/Controller/CustomerController.php)::updateRequestAccess | `customers.edit` | Z02 | G + M |
| main | GET | `/admin/customers/search` | [CustomerController](../../app/Http/Controller/CustomerController.php)::search | `customers.view` | Z03 | G + M |
| main | GET | `/admin/customers/show` | [CustomerController](../../app/Http/Controller/CustomerController.php)::show | `customers.view` | Z02 | G + M |
| main | GET | `/admin/dashboard/monthly-vat-progress` | [SystemCronController](../../app/Http/Controller/SystemCronController.php)::monthlyVatProgress | `@superadmin` | Z03 | G + M |
| main | GET | `/admin/device-pairing` | [AuthenticationController](../../app/Http/Controller/AuthenticationController.php)::devicePairing | `@public` | Z01 | G + M |
| main | POST | `/admin/device-pairing` | [AuthenticationController](../../app/Http/Controller/AuthenticationController.php)::devicePairing | `@public` | Z01 | G + M |
| main | GET | `/admin/documents` | [CustomerDocumentController](../../app/Http/Controller/CustomerDocumentController.php)::index | `customers.view` | Z02 | G + M |
| main | POST | `/admin/documents/action` | [CustomerDocumentController](../../app/Http/Controller/CustomerDocumentController.php)::action | `customers.edit` | Z02 | G + M |
| main | GET | `/admin/documents/download` | [CustomerDocumentController](../../app/Http/Controller/CustomerDocumentController.php)::download | `customers.view` | Z04 | M + F |
| main | GET | `/admin/documents/edit` | [CustomerDocumentController](../../app/Http/Controller/CustomerDocumentController.php)::edit | `customers.edit` | Z02 | G + M |
| main | POST | `/admin/documents/edit` | [CustomerDocumentController](../../app/Http/Controller/CustomerDocumentController.php)::edit | `customers.edit` | Z02 | G + M |
| main | GET | `/admin/documents/offer-search` | [CustomerDocumentController](../../app/Http/Controller/CustomerDocumentController.php)::offerSearch | `customers.view` | Z03 | G + M |
| main | GET | `/admin/documents/pdf` | [CustomerDocumentController](../../app/Http/Controller/CustomerDocumentController.php)::pdf | `customers.view` | Z04 | M + F |
| main | GET | `/admin/documents/show` | [CustomerDocumentController](../../app/Http/Controller/CustomerDocumentController.php)::show | `customers.view` | Z02 | G + M |
| main | POST | `/admin/documents/upload` | [CustomerDocumentController](../../app/Http/Controller/CustomerDocumentController.php)::upload | `customers.edit` | Z02 | G + M |
| main | GET | `/admin/help` | [HelpController](../../app/Http/Controller/HelpController.php)::index | `@login` | Z08 | G + M |
| main | GET | `/admin/help/article` | [HelpController](../../app/Http/Controller/HelpController.php)::article | `@login` | Z08 | G + M |
| main | GET | `/admin/help/asset` | [HelpController](../../app/Http/Controller/HelpController.php)::asset | `@login` | Z08 | G + M |
| main | GET | `/admin/help/context` | [HelpController](../../app/Http/Controller/HelpController.php)::context | `@login` | Z08 | G + M |
| main | POST | `/admin/improvement-suggestions/create` | [ImprovementSuggestionController](../../app/Http/Controller/ImprovementSuggestionController.php)::create | `@login` | Z08 | G + M |
| main | GET | `/admin/intermodal/geocode` | [IntermodalController](../../app/Http/Controller/IntermodalController.php)::geocode | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/intermodal/pdf-map-diagnostics` | [IntermodalController](../../app/Http/Controller/IntermodalController.php)::pdfMapDiagnostics | `offers.edit` | Z04 | M + F |
| main | GET | `/admin/intermodal/place-search` | [IntermodalController](../../app/Http/Controller/IntermodalController.php)::placeSearch | `offers.edit` | Z03 | G + M |
| main | GET | `/admin/intermodal/road-route` | [IntermodalController](../../app/Http/Controller/IntermodalController.php)::roadRoute | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/leads` | [LeadController](../../app/Http/Controller/LeadController.php)::index | `customers.view` | Z02 | G + M |
| main | POST | `/admin/leads/address-map` | [LeadAddressMapController](../../app/Http/Controller/LeadAddressMapController.php)::assign | `customers.edit` | Z02 | G + M |
| main | GET | `/admin/leads/calendar` | [LeadController](../../app/Http/Controller/LeadController.php)::calendar | `customers.view` | Z02 | G + M |
| main | POST | `/admin/leads/calendar/pull-all` | [LeadCalendarActionController](../../app/Http/Controller/LeadCalendarActionController.php)::pullAll | `customers.edit` | Z02 | G + M |
| main | POST | `/admin/leads/calendar/resync-appointments` | [LeadCalendarActionController](../../app/Http/Controller/LeadCalendarActionController.php)::resyncAppointments | `customers.edit` | Z02 | G + M |
| main | POST | `/admin/leads/calendar/sync-all` | [LeadCalendarActionController](../../app/Http/Controller/LeadCalendarActionController.php)::syncAll | `customers.edit` | Z02 | G + M |
| main | GET | `/admin/leads/contact-search` | [LeadLookupController](../../app/Http/Controller/LeadLookupController.php)::contactSearch | `customers.view` | Z03 | G + M |
| main | GET | `/admin/leads/create` | [LeadController](../../app/Http/Controller/LeadController.php)::create | `customers.edit` | Z02 | G + M |
| main | POST | `/admin/leads/create` | [LeadController](../../app/Http/Controller/LeadController.php)::create | `customers.edit` | Z02 | G + M |
| main | GET | `/admin/leads/customer-context` | [LeadLookupController](../../app/Http/Controller/LeadLookupController.php)::customerContext | `customers.view` | Z02 | G + M |
| main | GET | `/admin/leads/customer-search` | [LeadLookupController](../../app/Http/Controller/LeadLookupController.php)::customerSearch | `customers.view` | Z03 | G + M |
| main | POST | `/admin/leads/delete` | [LeadController](../../app/Http/Controller/LeadController.php)::delete | `customers.edit` | Z02 | G + M |
| main | POST | `/admin/leads/document-delete` | [LeadDocumentController](../../app/Http/Controller/LeadDocumentController.php)::delete | `customers.edit` | Z02 | G + M |
| main | GET | `/admin/leads/document-download` | [LeadDocumentController](../../app/Http/Controller/LeadDocumentController.php)::download | `customers.view` | Z04 | M + F |
| main | POST | `/admin/leads/document-upload` | [LeadDocumentController](../../app/Http/Controller/LeadDocumentController.php)::upload | `customers.edit` | Z02 | G + M |
| main | GET | `/admin/leads/edit` | [LeadController](../../app/Http/Controller/LeadController.php)::edit | `customers.edit` | Z02 | G + M |
| main | POST | `/admin/leads/edit` | [LeadController](../../app/Http/Controller/LeadController.php)::edit | `customers.edit` | Z02 | G + M |
| main | GET | `/admin/leads/email-import` | [LeadEmailImportController](../../app/Http/Controller/LeadEmailImportController.php)::show | `customers.edit` | Z02 | G + M |
| main | POST | `/admin/leads/email-import` | [LeadEmailImportController](../../app/Http/Controller/LeadEmailImportController.php)::import | `customers.edit` | Z02 | G + M |
| main | POST | `/admin/leads/entry-create` | [LeadController](../../app/Http/Controller/LeadController.php)::entryCreate | `customers.edit` | Z02 | G + M |
| main | GET | `/admin/leads/link-search` | [LeadLinkController](../../app/Http/Controller/LeadLinkController.php)::search | `customers.view` | Z03 | G + M |
| main | GET | `/admin/leads/mail-accounts` | [LeadMailAccountController](../../app/Http/Controller/LeadMailAccountController.php)::index | `customers.edit` | Z09 | M |
| main | POST | `/admin/leads/mail-accounts/add-mailbox` | [LeadMailAccountController](../../app/Http/Controller/LeadMailAccountController.php)::addMailbox | `customers.edit` | Z09 | M |
| main | POST | `/admin/leads/mail-accounts/disconnect` | [LeadMailAccountController](../../app/Http/Controller/LeadMailAccountController.php)::disconnect | `customers.edit` | Z09 | M |
| main | POST | `/admin/leads/mail-accounts/remove-mailbox` | [LeadMailAccountController](../../app/Http/Controller/LeadMailAccountController.php)::removeMailbox | `customers.edit` | Z09 | M |
| main | POST | `/admin/leads/mail-accounts/set-default` | [LeadMailAccountController](../../app/Http/Controller/LeadMailAccountController.php)::setDefault | `customers.edit` | Z09 | M |
| main | POST | `/admin/leads/mail-accounts/set-default-sender` | [LeadMailAccountController](../../app/Http/Controller/LeadMailAccountController.php)::setDefaultSender | `customers.edit` | Z09 | M |
| main | POST | `/admin/leads/mail-accounts/update-mailbox` | [LeadMailAccountController](../../app/Http/Controller/LeadMailAccountController.php)::updateMailbox | `customers.edit` | Z09 | M |
| main | GET | `/admin/leads/mail-inbox` | [LeadMailInboxController](../../app/Http/Controller/LeadMailInboxController.php)::index | `customers.edit` | Z09 | M |
| main | GET | `/admin/leads/mail-inbox/create` | [LeadMailInboxController](../../app/Http/Controller/LeadMailInboxController.php)::create | `customers.edit` | Z09 | M |
| main | POST | `/admin/leads/mail-inbox/create` | [LeadMailInboxController](../../app/Http/Controller/LeadMailInboxController.php)::create | `customers.edit` | Z09 | M |
| main | GET | `/admin/leads/microsoft/callback` | [LeadMicrosoftOAuthController](../../app/Http/Controller/LeadMicrosoftOAuthController.php)::callback | `@login` | Z09 | M |
| main | GET | `/admin/leads/microsoft/connect` | [LeadMicrosoftOAuthController](../../app/Http/Controller/LeadMicrosoftOAuthController.php)::connect | `@login` | Z09 | M |
| main | POST | `/admin/leads/microsoft/disconnect` | [LeadMicrosoftOAuthController](../../app/Http/Controller/LeadMicrosoftOAuthController.php)::disconnect | `@login` | Z09 | M |
| main | GET | `/admin/leads/outlook-inbox` | [LeadOutlookInboxController](../../app/Http/Controller/LeadOutlookInboxController.php)::index | `customers.edit` | Z09 | M |
| main | GET | `/admin/leads/outlook-inbox/edit` | [LeadOutlookInboxController](../../app/Http/Controller/LeadOutlookInboxController.php)::edit | `customers.edit` | Z09 | M |
| main | POST | `/admin/leads/outlook-inbox/edit` | [LeadOutlookInboxController](../../app/Http/Controller/LeadOutlookInboxController.php)::edit | `customers.edit` | Z09 | M |
| main | POST | `/admin/leads/outlook-inbox/ignore` | [LeadOutlookInboxController](../../app/Http/Controller/LeadOutlookInboxController.php)::ignore | `customers.edit` | Z09 | M |
| main | POST | `/admin/leads/outlook-inbox/refresh` | [LeadOutlookInboxController](../../app/Http/Controller/LeadOutlookInboxController.php)::refresh | `customers.edit` | Z09 | M |
| main | GET | `/admin/leads/pdf` | [LeadDocumentController](../../app/Http/Controller/LeadDocumentController.php)::pdf | `customers.view` | Z04 | M + F |
| main | GET | `/admin/leads/pdf-with-documents` | [LeadDocumentController](../../app/Http/Controller/LeadDocumentController.php)::pdfWithDocuments | `customers.view` | Z04 | M + F |
| main | GET | `/admin/leads/pull` | [LeadCalendarActionController](../../app/Http/Controller/LeadCalendarActionController.php)::pull | `customers.edit` | Z02 | G + M |
| main | POST | `/admin/leads/recreate-outlook` | [LeadCalendarActionController](../../app/Http/Controller/LeadCalendarActionController.php)::recreateOutlook | `customers.edit` | Z09 | M |
| main | GET | `/admin/leads/send-external` | [LeadExternalMailController](../../app/Http/Controller/LeadExternalMailController.php)::show | `offers.mail` | Z02 | G + M |
| main | POST | `/admin/leads/send-external` | [LeadExternalMailController](../../app/Http/Controller/LeadExternalMailController.php)::send | `offers.mail` | Z02 | G + M |
| main | GET | `/admin/leads/send-internal` | [LeadInternalMailController](../../app/Http/Controller/LeadInternalMailController.php)::show | `offers.mail` | Z02 | G + M |
| main | POST | `/admin/leads/send-internal` | [LeadInternalMailController](../../app/Http/Controller/LeadInternalMailController.php)::send | `offers.mail` | Z02 | G + M |
| main | GET | `/admin/leads/show` | [LeadController](../../app/Http/Controller/LeadController.php)::show | `customers.view` | Z02 | G + M |
| main | POST | `/admin/leads/show` | [LeadController](../../app/Http/Controller/LeadController.php)::show | `customers.edit` | Z02 | G + M |
| main | GET | `/admin/leads/sync` | [LeadCalendarActionController](../../app/Http/Controller/LeadCalendarActionController.php)::sync | `customers.edit` | Z02 | G + M |
| main | GET | `/admin/load-securing/image` | [CustomerController](../../app/Http/Controller/CustomerController.php)::loadSecuringImage | `@login` | Z04 | M + F |
| main | GET | `/admin/login/invite` | [AuthenticationController](../../app/Http/Controller/AuthenticationController.php)::inviteLogin | `@public` | Z01 | G + M |
| main | POST | `/admin/login/invite` | [AuthenticationController](../../app/Http/Controller/AuthenticationController.php)::inviteLogin | `@public` | Z01 | G + M |
| main | GET | `/admin/login/microsoft/callback` | [AuthenticationController](../../app/Http/Controller/AuthenticationController.php)::microsoftCallback | `@public` | Z01 | G + M |
| main | GET | `/admin/login/microsoft/start` | [AuthenticationController](../../app/Http/Controller/AuthenticationController.php)::microsoftStart | `@public` | Z01 | G + M |
| main | GET | `/admin/logout` | [AuthenticationController](../../app/Http/Controller/AuthenticationController.php)::logout | `@login` | Z01 | G + M |
| main | GET | `/admin/networks` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::trustedNetworks | `networks.manage` | Z08 | G + M |
| main | POST | `/admin/networks` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::trustedNetworks | `networks.manage` | Z08 | G + M |
| main | GET | `/admin/newsletters` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::index | `newsletters.manage` | Z02 | G + M |
| main | GET | `/admin/newsletters/attachments` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::attachments | `newsletters.manage` | Z04 | M + F |
| main | POST | `/admin/newsletters/attachments/archive` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::archiveAttachment | `newsletters.manage` | Z04 | M + F |
| main | POST | `/admin/newsletters/attachments/upload` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::uploadAttachment | `newsletters.manage` | Z04 | M + F |
| main | POST | `/admin/newsletters/campaigns/apply-template` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::applyCampaignTemplate | `newsletters.manage` | Z02 | G + M |
| main | POST | `/admin/newsletters/campaigns/cancel` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::cancelCampaignQueue | `newsletters.manage` | Z02 | G + M |
| main | POST | `/admin/newsletters/campaigns/delete` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::deleteCampaign | `newsletters.manage` | Z02 | G + M |
| main | POST | `/admin/newsletters/campaigns/duplicate-cancelled` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::duplicateCancelledCampaign | `newsletters.manage` | Z02 | G + M |
| main | GET | `/admin/newsletters/campaigns/edit` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::editCampaign | `newsletters.manage` | Z02 | G + M |
| main | POST | `/admin/newsletters/campaigns/edit` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::editCampaign | `newsletters.manage` | Z02 | G + M |
| main | POST | `/admin/newsletters/campaigns/feedback` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::saveCampaignFeedback | `newsletters.manage` | Z02 | G + M |
| main | POST | `/admin/newsletters/campaigns/feedback/customer` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::prepareCustomerFromFeedback | `newsletters.manage` | Z02 | G + M |
| main | GET | `/admin/newsletters/campaigns/preview` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::previewCampaign | `newsletters.manage` | Z02 | G + M |
| main | GET | `/admin/newsletters/campaigns/progress` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::campaignProgress | `newsletters.manage` | Z02 | G + M |
| main | POST | `/admin/newsletters/campaigns/queue` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::queueCampaign | `newsletters.manage` | Z02 | G + M |
| main | POST | `/admin/newsletters/campaigns/resend-system-contact` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::resendCampaignToSystemContact | `newsletters.manage` | Z02 | G + M |
| main | POST | `/admin/newsletters/campaigns/test` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::testCampaign | `newsletters.manage` | Z02 | G + M |
| main | POST | `/admin/newsletters/company-presentation/customer` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::prepareCustomerPresentation | `newsletters.manage` | Z02 | G + M |
| main | POST | `/admin/newsletters/images/archive` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::archiveImage | `newsletters.manage` | Z04 | M + F |
| main | POST | `/admin/newsletters/images/import-attachment` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::importAttachmentImage | `newsletters.manage` | Z04 | M + F |
| main | POST | `/admin/newsletters/images/upload` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::uploadImage | `newsletters.manage` | Z04 | M + F |
| main | GET | `/admin/newsletters/lists/create` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::createList | `newsletters.manage` | Z02 | G + M |
| main | POST | `/admin/newsletters/lists/create` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::createList | `newsletters.manage` | Z02 | G + M |
| main | POST | `/admin/newsletters/lists/delete` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::deleteList | `newsletters.manage` | Z02 | G + M |
| main | GET | `/admin/newsletters/lists/edit` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::editList | `newsletters.manage` | Z02 | G + M |
| main | POST | `/admin/newsletters/lists/edit` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::editList | `newsletters.manage` | Z02 | G + M |
| main | GET | `/admin/newsletters/lists/show` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::showList | `newsletters.manage` | Z02 | G + M |
| main | POST | `/admin/newsletters/process` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::processQueue | `newsletters.manage` | Z02 | G + M |
| main | GET | `/admin/newsletters/system-recipient-preset` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::systemRecipientPreset | `newsletters.manage` | Z02 | G + M |
| main | GET | `/admin/newsletters/templates` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::templates | `newsletters.manage` | Z02 | G + M |
| main | GET | `/admin/newsletters/templates/create` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::createCampaignTemplate | `newsletters.manage` | Z02 | G + M |
| main | POST | `/admin/newsletters/templates/create` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::createCampaignTemplate | `newsletters.manage` | Z02 | G + M |
| main | POST | `/admin/newsletters/templates/delete` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::deleteCampaignTemplate | `newsletters.manage` | Z02 | G + M |
| main | GET | `/admin/newsletters/templates/edit` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::editCampaignTemplate | `newsletters.manage` | Z02 | G + M |
| main | POST | `/admin/newsletters/templates/edit` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::editCampaignTemplate | `newsletters.manage` | Z02 | G + M |
| main | POST | `/admin/newsletters/templates/from-campaign` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::saveCampaignTemplate | `newsletters.manage` | Z02 | G + M |
| main | GET | `/admin/offers` | [OfferController](../../app/Http/Controller/OfferController.php)::index | `offers.view` | Z02 | G + M |
| main | POST | `/admin/offers/address-map` | [OfferAddressMapController](../../app/Http/Controller/OfferAddressMapController.php)::assign | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/offers/address-search` | [OfferController](../../app/Http/Controller/OfferController.php)::addressSearch | `offers.edit` | Z03 | G + M |
| main | GET | `/admin/offers/analysis` | [CommercialStatusAnalysisController](../../app/Http/Controller/CommercialStatusAnalysisController.php)::offers | `offers.view UND offers.analytics` | Z03 | G + M |
| main | GET | `/admin/offers/approval` | [OfferController](../../app/Http/Controller/OfferController.php)::approval | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/approval/approve` | [OfferController](../../app/Http/Controller/OfferController.php)::approvalApprove | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/approval/reject` | [OfferController](../../app/Http/Controller/OfferController.php)::approvalReject | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/approval/request` | [OfferController](../../app/Http/Controller/OfferController.php)::approvalRequest | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/assign-default-sales` | [OfferController](../../app/Http/Controller/OfferController.php)::assignDefaultSalesContacts | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/offers/block-edit` | [OfferController](../../app/Http/Controller/OfferController.php)::blockEdit | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/block-edit` | [OfferController](../../app/Http/Controller/OfferController.php)::blockEdit | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/offers/block-groups` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::blockGroups | `offers.blocks` | Z02 | G + M |
| main | POST | `/admin/offers/block-groups` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::blockGroups | `offers.blocks` | Z02 | G + M |
| main | GET | `/admin/offers/block-templates` | [OfferBlockTemplateController](../../app/Http/Controller/OfferBlockTemplateController.php)::index | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/block-templates` | [OfferBlockTemplateController](../../app/Http/Controller/OfferBlockTemplateController.php)::index | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/offers/blocks` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::blocks | `offers.blocks` | Z02 | G + M |
| main | POST | `/admin/offers/blocks` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::blocks | `offers.blocks` | Z02 | G + M |
| main | POST | `/admin/offers/blocks-finish-all` | [OfferController](../../app/Http/Controller/OfferController.php)::blocksFinishAll | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/clear-blocks` | [OfferController](../../app/Http/Controller/OfferController.php)::clearBlocks | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/comment-create` | [OfferController](../../app/Http/Controller/OfferController.php)::commentCreate | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/offers/contact-asset` | [OfferController](../../app/Http/Controller/OfferController.php)::contactAsset | `offers.view` | Z04 | M + F |
| main | GET | `/admin/offers/contact-search` | [OfferController](../../app/Http/Controller/OfferController.php)::contactSearch | `offers.edit` | Z03 | G + M |
| main | GET | `/admin/offers/contacts` | [ContactSettingsController](../../app/Http/Controller/ContactSettingsController.php)::index | `offers.blocks` | Z02 | G + M |
| main | POST | `/admin/offers/contacts` | [ContactSettingsController](../../app/Http/Controller/ContactSettingsController.php)::index | `offers.blocks` | Z02 | G + M |
| main | GET | `/admin/offers/cooperation-create` | [OfferController](../../app/Http/Controller/OfferController.php)::cooperationCreate | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/cooperation-create` | [OfferController](../../app/Http/Controller/OfferController.php)::cooperationCreate | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/cooperation-delete` | [OfferController](../../app/Http/Controller/OfferController.php)::cooperationDelete | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/offers/cooperation-pdf` | [OfferController](../../app/Http/Controller/OfferController.php)::cooperationPdf | `offers.view` | Z04 | M + F |
| main | GET | `/admin/offers/cooperations` | [OfferController](../../app/Http/Controller/OfferController.php)::cooperations | `offers.view` | Z02 | G + M |
| main | GET | `/admin/offers/create` | [OfferController](../../app/Http/Controller/OfferController.php)::create | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/create` | [OfferController](../../app/Http/Controller/OfferController.php)::create | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/offers/create-version` | [OfferController](../../app/Http/Controller/OfferController.php)::createVersion | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/create-version` | [OfferController](../../app/Http/Controller/OfferController.php)::createVersion | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/offers/customer-contact/create` | [OfferController](../../app/Http/Controller/OfferController.php)::customerContactCreate | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/customer-contact/create` | [OfferController](../../app/Http/Controller/OfferController.php)::customerContactCreate | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/offers/customer-internal-note` | [OfferController](../../app/Http/Controller/OfferController.php)::customerInternalNote | `customers.view` | Z02 | G + M |
| main | GET | `/admin/offers/customer-search` | [OfferController](../../app/Http/Controller/OfferController.php)::customerSearch | `offers.edit` | Z03 | G + M |
| main | GET | `/admin/offers/documents` | [OfferController](../../app/Http/Controller/OfferController.php)::documents | `offers.view` | Z02 | G + M |
| main | GET | `/admin/offers/download-log` | [OfferController](../../app/Http/Controller/OfferController.php)::downloadLog | `offers.view` | Z04 | M + F |
| main | GET | `/admin/offers/duplicate` | [OfferController](../../app/Http/Controller/OfferController.php)::duplicate | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/duplicate` | [OfferController](../../app/Http/Controller/OfferController.php)::duplicate | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/offers/edit` | [OfferController](../../app/Http/Controller/OfferController.php)::edit | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/edit` | [OfferController](../../app/Http/Controller/OfferController.php)::edit | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/offers/ensure-default-blocks` | [OfferController](../../app/Http/Controller/OfferController.php)::ensureDefaultBlocks | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/offers/freight` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::freight | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/freight` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::freight | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/offers/freight-pdf-check` | [OfferController](../../app/Http/Controller/OfferController.php)::freightPdfCheck | `offers.view` | Z04 | M + F |
| main | POST | `/admin/offers/freight-pdf-check` | [OfferController](../../app/Http/Controller/OfferController.php)::freightPdfCheck | `offers.view` | Z04 | M + F |
| main | GET | `/admin/offers/freight-template` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::freightTemplate | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/hide` | [OfferController](../../app/Http/Controller/OfferController.php)::hide | `offers.view` | Z02 | G + M |
| main | GET | `/admin/offers/lead-document-download` | [OfferController](../../app/Http/Controller/OfferController.php)::leadDocumentDownload | `offers.view` | Z04 | M + F |
| main | GET | `/admin/offers/load-block` | [OfferController](../../app/Http/Controller/OfferController.php)::loadBlock | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/load-block` | [OfferController](../../app/Http/Controller/OfferController.php)::loadBlock | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/offers/load-block-check` | [OfferController](../../app/Http/Controller/OfferController.php)::loadBlockCheck | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/load-block-group` | [OfferController](../../app/Http/Controller/OfferController.php)::loadBlockGroup | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/load-block-template` | [OfferController](../../app/Http/Controller/OfferController.php)::loadBlockTemplate | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/offers/matrix-admin` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::offerScopedFreightNotice | `offers.tariffs` | Z02 | G + M |
| main | POST | `/admin/offers/matrix-admin` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::offerScopedFreightNotice | `offers.tariffs` | Z02 | G + M |
| main | GET | `/admin/offers/move-block` | [OfferController](../../app/Http/Controller/OfferController.php)::moveBlock | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/move-block` | [OfferController](../../app/Http/Controller/OfferController.php)::moveBlock | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/note-create` | [OfferController](../../app/Http/Controller/OfferController.php)::noteCreate | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/operational-data` | [OfferController](../../app/Http/Controller/OfferController.php)::operationalDataUpdate | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/offers/pdf` | [OfferController](../../app/Http/Controller/OfferController.php)::pdf | `offers.view` | Z04 | M + F |
| main | GET | `/admin/offers/pdf-archive-download` | [OfferController](../../app/Http/Controller/OfferController.php)::pdfArchiveDownload | `offers.view` | Z04 | M + F |
| main | GET | `/admin/offers/pdf-archives` | [OfferController](../../app/Http/Controller/OfferController.php)::pdfArchives | `offers.view` | Z04 | M + F |
| main | GET | `/admin/offers/pdf-download` | [OfferController](../../app/Http/Controller/OfferController.php)::pdfDownload | `offers.view` | Z04 | M + F |
| main | GET | `/admin/offers/price-adjustments` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::priceAdjustments | `offers.price_adjustments` | Z02 | G + M |
| main | POST | `/admin/offers/price-adjustments` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::priceAdjustments | `offers.price_adjustments` | Z02 | G + M |
| main | GET | `/admin/offers/price-requests` | [OfferController](../../app/Http/Controller/OfferController.php)::priceRequests | `offers.view` | Z02 | G + M |
| main | POST | `/admin/offers/price-requests/apply-to-spot-block` | [OfferController](../../app/Http/Controller/OfferController.php)::priceRequestApplyToSpotBlock | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/offers/price-requests/create` | [OfferController](../../app/Http/Controller/OfferController.php)::priceRequestCreate | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/price-requests/create-save` | [OfferController](../../app/Http/Controller/OfferController.php)::priceRequestCreateSave | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/offers/price-requests/customer-master-address` | [OfferController](../../app/Http/Controller/OfferController.php)::priceRequestCustomerMasterAddress | `offers.view` | Z02 | G + M |
| main | POST | `/admin/offers/price-requests/delete` | [OfferController](../../app/Http/Controller/OfferController.php)::priceRequestDelete | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/offers/price-requests/edit` | [OfferController](../../app/Http/Controller/OfferController.php)::priceRequestEdit | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/offers/price-requests/reject` | [OfferController](../../app/Http/Controller/OfferController.php)::priceRequestReject | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/price-requests/reject` | [OfferController](../../app/Http/Controller/OfferController.php)::priceRequestReject | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/price-requests/respond` | [OfferController](../../app/Http/Controller/OfferController.php)::priceRequestRespond | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/offers/price-requests/search-for-spot` | [OfferController](../../app/Http/Controller/OfferController.php)::priceRequestSearchForSpot | `offers.edit` | Z03 | G + M |
| main | GET | `/admin/offers/price-requests/show` | [OfferController](../../app/Http/Controller/OfferController.php)::priceRequestShow | `offers.view` | Z02 | G + M |
| main | POST | `/admin/offers/price-requests/unlock` | [OfferController](../../app/Http/Controller/OfferController.php)::priceRequestUnlock | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/price-requests/update` | [OfferController](../../app/Http/Controller/OfferController.php)::priceRequestUpdate | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/related-document-delete` | [OfferController](../../app/Http/Controller/OfferController.php)::relatedDocumentDelete | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/offers/remove-block` | [OfferController](../../app/Http/Controller/OfferController.php)::removeBlock | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/offers/renumber-blocks` | [OfferController](../../app/Http/Controller/OfferController.php)::renumberBlocks | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/renumber-blocks` | [OfferController](../../app/Http/Controller/OfferController.php)::renumberBlocks | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/restore` | [OfferController](../../app/Http/Controller/OfferController.php)::restore | `offers.view` | Z02 | G + M |
| main | GET | `/admin/offers/reuse-logistics` | [OfferController](../../app/Http/Controller/OfferController.php)::reuseLogistics | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/offers/reuse-logistics` | [OfferController](../../app/Http/Controller/OfferController.php)::reuseLogistics | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/offers/reuse-logistics-targets` | [OfferController](../../app/Http/Controller/OfferController.php)::reuseLogisticsTargets | `offers.edit` | Z02 | G + M |
| main | GET | `/system/offers/send-internal-mail` | [TenantOfferInternalDeliveryController](../../app/Http/Controller/TenantOfferInternalDeliveryController.php)::index | `offers.mail`; Mandanten-, Objekt- und `action.offers.internal.send`-Prüfung | Z02 | M |
| main | POST | `/system/offers/send-internal-mail` | [TenantOfferInternalDeliveryController](../../app/Http/Controller/TenantOfferInternalDeliveryController.php)::index | `offers.mail`; signierter Arbeitsbereich, CSRF, Mandanten-/Objekt-/Empfängerprüfung | Z02 | M |
| main | POST | `/system/offers/send-internal-mail/reconcile` | [TenantOfferInternalDeliveryController](../../app/Http/Controller/TenantOfferInternalDeliveryController.php)::reconcile | zusätzlich `offers.delivery.reconcile` Stufe 3 und Pflichtbegründung | Z02 | M |
| main | GET | `/admin/offers/send-link-mail` | [OfferController](../../app/Http/Controller/OfferController.php)::sendLinkMail | `offers.mail` | Z02 | G + M |
| main | POST | `/admin/offers/send-link-mail` | [OfferController](../../app/Http/Controller/OfferController.php)::sendLinkMail | `offers.mail` | Z02 | G + M |
| main | GET | `/system/offers/send-mail` | [TenantOfferOperationController](../../app/Http/Controller/TenantOfferOperationController.php)::mail | `offers.mail`; Mandanten-, Objekt- und `action.offers.pdf.send`-Prüfung | Z02 | M |
| main | POST | `/system/offers/send-mail` | [TenantOfferOperationController](../../app/Http/Controller/TenantOfferOperationController.php)::mail | `offers.mail`; Mandanten-, Objekt- und `action.offers.pdf.send`-Prüfung | Z02 | M |
| main | POST | `/system/offers/send-mail/reconcile` | [TenantOfferOperationController](../../app/Http/Controller/TenantOfferOperationController.php)::reconcile | zusätzlich `offers.delivery.reconcile` Stufe 3, signierter Arbeitsbereich und Pflichtbegründung | Z02 | M |
| main | GET | `/admin/offers/services` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::legacyServices | `offers.services` | Z02 | G + M |
| main | POST | `/admin/offers/services` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::legacyServices | `offers.services` | Z02 | G + M |
| main | GET | `/admin/offers/settings` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::numbering | `offers.templates` | Z02 | G + M |
| main | POST | `/admin/offers/settings` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::numbering | `offers.templates` | Z02 | G + M |
| main | GET | `/admin/offers/show` | [OfferController](../../app/Http/Controller/OfferController.php)::show | `offers.view` | Z02 | G + M |
| main | GET | `/admin/offers/source-mail-attach` | [OfferController](../../app/Http/Controller/OfferController.php)::sourceMailAttach | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/offers/source-mail-download` | [OfferController](../../app/Http/Controller/OfferController.php)::sourceMailDownload | `offers.view` | Z04 | M + F |
| main | GET | `/admin/offers/statistik` | [OfferTypeStatisticsController](../../app/Http/Controller/OfferTypeStatisticsController.php)::index | `offers.view UND offers.analytics` | Z02 | G + M |
| main | GET | `/admin/offers/statistik/angebote` | [OfferTypeStatisticsController](../../app/Http/Controller/OfferTypeStatisticsController.php)::offers | `offers.view UND offers.analytics` | Z02 | G + M |
| main | GET | `/admin/offers/statistik/angebote.xlsx` | [OfferTypeStatisticsController](../../app/Http/Controller/OfferTypeStatisticsController.php)::exportOffers | `offers.view UND offers.analytics` | Z02 | G + M |
| main | GET | `/admin/offers/statistik/kunden.xlsx` | [OfferTypeStatisticsController](../../app/Http/Controller/OfferTypeStatisticsController.php)::exportCustomers | `offers.view UND offers.analytics` | Z02 | G + M |
| main | POST | `/admin/offers/status-update` | [OfferController](../../app/Http/Controller/OfferController.php)::statusUpdate | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/offers/surcharges` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::surcharges | `offers.blocks` | Z02 | G + M |
| main | POST | `/admin/offers/surcharges` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::surcharges | `offers.blocks` | Z02 | G + M |
| main | GET | `/admin/offers/svs-insurance` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::svsInsurance | `offers.blocks` | Z02 | G + M |
| main | POST | `/admin/offers/svs-insurance` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::svsInsurance | `offers.blocks` | Z02 | G + M |
| main | GET | `/admin/offers/tariff-countries` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::tariffCountries | `offers.tariffs` | Z02 | G + M |
| main | POST | `/admin/offers/tariff-countries` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::tariffCountries | `offers.tariffs` | Z02 | G + M |
| main | GET | `/admin/offers/tariff-matrix` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::offerScopedFreightNotice | `offers.tariffs` | Z02 | G + M |
| main | POST | `/admin/offers/tariff-matrix` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::offerScopedFreightNotice | `offers.tariffs` | Z02 | G + M |
| main | GET | `/admin/offers/trash` | [OfferController](../../app/Http/Controller/OfferController.php)::trash | `offers.view` | Z02 | G + M |
| main | GET | `/admin/profile` | [UserAdministrationController](../../app/Http/Controller/UserAdministrationController.php)::profile | `@login` | Z01 | G + M |
| main | POST | `/admin/profile` | [UserAdministrationController](../../app/Http/Controller/UserAdministrationController.php)::profile | `@login` | Z01 | G + M |
| main | GET | `/admin/profile/microsoft-photo` | [UserAdministrationController](../../app/Http/Controller/UserAdministrationController.php)::microsoftPhoto | `@login` | Z01 | G + M |
| main | GET | `/admin/revenue` | [RevenueController](../../app/Http/Controller/RevenueController.php)::overview | `revenue.view` | Z02 | G + M |
| main | GET | `/admin/revenue/bookings` | [RevenueController](../../app/Http/Controller/RevenueController.php)::bookings | `revenue.view` | Z02 | G + M |
| main | GET | `/admin/revenue/bookings/show` | [RevenueController](../../app/Http/Controller/RevenueController.php)::bookingShow | `revenue.view` | Z02 | G + M |
| main | GET | `/admin/revenue/customer-addresses` | [RevenueController](../../app/Http/Controller/RevenueController.php)::customerAddresses | `revenue.view` | Z02 | G + M |
| main | GET | `/admin/revenue/customer-mapping-disable` | [RevenueController](../../app/Http/Controller/RevenueController.php)::customerMappingDisable | `revenue.manage` | Z02 | G + M |
| main | POST | `/admin/revenue/customer-mapping-disable` | [RevenueController](../../app/Http/Controller/RevenueController.php)::customerMappingDisable | `revenue.manage` | Z02 | G + M |
| main | GET | `/admin/revenue/customer-mapping-save` | [RevenueController](../../app/Http/Controller/RevenueController.php)::customerMappingSave | `revenue.manage` | Z02 | G + M |
| main | POST | `/admin/revenue/customer-mapping-save` | [RevenueController](../../app/Http/Controller/RevenueController.php)::customerMappingSave | `revenue.manage` | Z02 | G + M |
| main | GET | `/admin/revenue/customer-mappings` | [RevenueController](../../app/Http/Controller/RevenueController.php)::customerMappings | `revenue.manage` | Z02 | G + M |
| main | GET | `/admin/revenue/customer-search` | [RevenueController](../../app/Http/Controller/RevenueController.php)::customerSearch | `revenue.view` | Z03 | G + M |
| main | GET | `/admin/revenue/mapping-edit` | [RevenueController](../../app/Http/Controller/RevenueController.php)::mappingEdit | `revenue.manage` | Z02 | G + M |
| main | GET | `/admin/revenue/mapping-save` | [RevenueController](../../app/Http/Controller/RevenueController.php)::mappingSave | `revenue.manage` | Z02 | G + M |
| main | POST | `/admin/revenue/mapping-save` | [RevenueController](../../app/Http/Controller/RevenueController.php)::mappingSave | `revenue.manage` | Z02 | G + M |
| main | GET | `/admin/revenue/mappings` | [RevenueController](../../app/Http/Controller/RevenueController.php)::mappings | `revenue.manage` | Z02 | G + M |
| main | GET | `/admin/revenue/overview` | [RevenueController](../../app/Http/Controller/RevenueController.php)::overview | `revenue.view` | Z02 | G + M |
| main | GET | `/admin/roles` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::roles | `users.manage` | Z01 | G + M |
| main | POST | `/admin/roles` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::roles | `users.manage` | Z01 | G + M |
| main | GET | `/admin/roles/edit` | [UserAdministrationController](../../app/Http/Controller/UserAdministrationController.php)::editRole | `users.manage` | Z01 | G + M |
| main | POST | `/admin/roles/edit` | [UserAdministrationController](../../app/Http/Controller/UserAdministrationController.php)::editRole | `users.manage` | Z01 | G + M |
| main | GET | `/admin/sales-assignment-requests` | [SalesAssignmentController](../../app/Http/Controller/SalesAssignmentController.php)::review | `@login` | Z02 | G + M |
| main | POST | `/admin/sales-assignment-requests` | [SalesAssignmentController](../../app/Http/Controller/SalesAssignmentController.php)::review | `@login` | Z02 | G + M |
| main | GET | `/admin/sales-assignment-requests/create` | [SalesAssignmentController](../../app/Http/Controller/SalesAssignmentController.php)::request | `@login` | Z02 | G + M |
| main | POST | `/admin/sales-assignment-requests/create` | [SalesAssignmentController](../../app/Http/Controller/SalesAssignmentController.php)::request | `@login` | Z02 | G + M |
| main | GET | `/admin/settings` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::settings | `settings.view` | Z08 | G + M |
| main | GET | `/admin/settings/address-data-quality` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::addressDataQuality | `@superadmin` | Z08 | G + M |
| main | GET | `/admin/settings/backups` | [BackupSettingsController](../../app/Http/Controller/BackupSettingsController.php)::index | `@superadmin` | Z08 | G + M |
| main | POST | `/admin/settings/backups` | [BackupSettingsController](../../app/Http/Controller/BackupSettingsController.php)::index | `@superadmin` | Z08 | G + M |
| main | GET | `/admin/settings/backups/logs` | [BackupHistoryController](../../app/Http/Controller/BackupHistoryController.php)::index | `@superadmin` | Z08 | G + M |
| main | GET | `/admin/settings/block-categories` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::blockCategories | `offers.blocks` | Z08 | G + M |
| main | GET | `/admin/settings/block-groups` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::blockGroups | `offers.blocks` | Z02 | G + M |
| main | POST | `/admin/settings/block-groups` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::blockGroups | `offers.blocks` | Z02 | G + M |
| main | GET | `/admin/settings/block-templates` | [OfferBlockTemplateController](../../app/Http/Controller/OfferBlockTemplateController.php)::index | `offers.edit` | Z02 | G + M |
| main | POST | `/admin/settings/block-templates` | [OfferBlockTemplateController](../../app/Http/Controller/OfferBlockTemplateController.php)::index | `offers.edit` | Z02 | G + M |
| main | GET | `/admin/settings/blocks` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::blocks | `offers.blocks` | Z02 | G + M |
| main | POST | `/admin/settings/blocks` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::blocks | `offers.blocks` | Z02 | G + M |
| main | GET | `/admin/settings/company-contact` | [CompanyContactSettingsController](../../app/Http/Controller/CompanyContactSettingsController.php)::index | `offers.templates` | Z02 | G + M |
| main | POST | `/admin/settings/company-contact` | [CompanyContactSettingsController](../../app/Http/Controller/CompanyContactSettingsController.php)::index | `offers.templates` | Z02 | G + M |
| main | GET | `/admin/settings/contact-data-completion` | [CommunicationSettingsController](../../app/Http/Controller/CommunicationSettingsController.php)::contactDataCompletion | `@superadmin` | Z02 | G + M |
| main | POST | `/admin/settings/contact-data-completion` | [CommunicationSettingsController](../../app/Http/Controller/CommunicationSettingsController.php)::contactDataCompletion | `@superadmin` | Z02 | G + M |
| main | POST | `/admin/settings/contact-data-completion/report-to-me` | [CommunicationSettingsController](../../app/Http/Controller/CommunicationSettingsController.php)::reportContactDataCompletion | `@superadmin` | Z03 | G + M |
| main | POST | `/admin/settings/contact-data-completion/run` | [CommunicationSettingsController](../../app/Http/Controller/CommunicationSettingsController.php)::runContactDataCompletion | `@superadmin` | Z02 | G + M |
| main | POST | `/admin/settings/contact-data-completion/test` | [CommunicationSettingsController](../../app/Http/Controller/CommunicationSettingsController.php)::testContactDataCompletion | `@superadmin` | Z02 | G + M |
| main | GET | `/admin/settings/contacts` | [ContactSettingsController](../../app/Http/Controller/ContactSettingsController.php)::index | `offers.blocks` | Z02 | G + M |
| main | POST | `/admin/settings/contacts` | [ContactSettingsController](../../app/Http/Controller/ContactSettingsController.php)::index | `offers.blocks` | Z02 | G + M |
| main | GET | `/admin/settings/country-regions` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::countryRegions | `offers.tariffs` | Z02 | G + M |
| main | POST | `/admin/settings/country-regions` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::countryRegions | `offers.tariffs` | Z02 | G + M |
| main | GET | `/admin/settings/customer-defaults` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::customerDefaults | `settings.view` | Z08 | G + M |
| main | POST | `/admin/settings/customer-defaults` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::customerDefaults | `settings.view` | Z08 | G + M |
| main | GET | `/admin/settings/customer-portal` | [CommunicationSettingsController](../../app/Http/Controller/CommunicationSettingsController.php)::customerPortal | `offers.templates` | Z02 | G + M |
| main | POST | `/admin/settings/customer-portal` | [CommunicationSettingsController](../../app/Http/Controller/CommunicationSettingsController.php)::customerPortal | `offers.templates` | Z02 | G + M |
| main | GET | `/admin/settings/customer-tags` | [CustomerTagController](../../app/Http/Controller/CustomerTagController.php)::index | `customer_tags.manage` | Z02 | G + M |
| main | POST | `/admin/settings/customer-tags` | [CustomerTagController](../../app/Http/Controller/CustomerTagController.php)::index | `customer_tags.manage` | Z02 | G + M |
| main | GET | `/admin/settings/dashboard-greetings` | [DashboardGreetingController](../../app/Http/Controller/DashboardGreetingController.php)::index | `settings.dashboard` | Z03 | G + M |
| main | POST | `/admin/settings/dashboard-greetings` | [DashboardGreetingController](../../app/Http/Controller/DashboardGreetingController.php)::index | `settings.dashboard` | Z03 | G + M |
| main | GET | `/admin/settings/design` | [DesignSettingsController](../../app/Http/Controller/DesignSettingsController.php)::index | `settings.design` | Z02 | G + M |
| main | POST | `/admin/settings/design` | [DesignSettingsController](../../app/Http/Controller/DesignSettingsController.php)::index | `settings.design` | Z02 | G + M |
| main | GET | `/admin/settings/design-patterns` | [DesignPatternController](../../app/Http/Controller/DesignPatternController.php)::show | `settings.design` | Z02 | G + M |
| main | GET | `/admin/settings/design-system` | [DesignSystemController](../../app/Http/Controller/DesignSystemController.php)::show | `settings.design` | Z02 | G + M |
| main | POST | `/admin/settings/design-system/spacing` | [DesignSystemController](../../app/Http/Controller/DesignSystemController.php)::saveSpacing | `settings.design` | Z02 | G + M |
| main | GET | `/admin/settings/documents` | [DesignSettingsController](../../app/Http/Controller/DesignSettingsController.php)::documentsRedirect | `settings.design` | Z02 | G + M |
| main | POST | `/admin/settings/documents` | [DesignSettingsController](../../app/Http/Controller/DesignSettingsController.php)::documentsRedirect | `settings.design` | Z02 | G + M |
| main | GET | `/admin/settings/european-holidays` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::europeanHolidays | `@login` | Z08 | G + M |
| main | GET | `/admin/settings/freight-costs` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::offerScopedFreightNotice | `offers.tariffs` | Z02 | G + M |
| main | POST | `/admin/settings/freight-costs` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::offerScopedFreightNotice | `offers.tariffs` | Z02 | G + M |
| main | GET | `/admin/settings/freight-import` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::offerScopedFreightNotice | `offers.tariffs` | Z02 | G + M |
| main | POST | `/admin/settings/freight-import` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::offerScopedFreightNotice | `offers.tariffs` | Z02 | G + M |
| main | GET | `/admin/settings/fuel-surcharges` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::surcharges | `offers.blocks` | Z02 | G + M |
| main | POST | `/admin/settings/fuel-surcharges` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::surcharges | `offers.blocks` | Z02 | G + M |
| main | GET | `/admin/settings/global-variables` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::globalVariables | `offers.templates` | Z02 | G + M |
| main | POST | `/admin/settings/global-variables` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::globalVariables | `offers.templates` | Z02 | G + M |
| main | GET | `/admin/settings/help` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::help | `system.view` | Z08 | G + M |
| main | POST | `/admin/settings/help` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::help | `system.view` | Z08 | G + M |
| main | GET | `/admin/settings/improvement-suggestions` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::improvementSuggestions | `settings.view` | Z08 | G + M |
| main | GET | `/admin/settings/improvement-suggestions/reply-image` | [ImprovementSuggestionController](../../app/Http/Controller/ImprovementSuggestionController.php)::replyImage | `settings.view` | Z08 | G + M |
| main | GET | `/admin/settings/improvement-suggestions/screenshot` | [ImprovementSuggestionController](../../app/Http/Controller/ImprovementSuggestionController.php)::screenshot | `@login` | Z08 | G + M |
| main | GET | `/admin/settings/improvement-suggestions/show` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::improvementSuggestionShow | `settings.view` | Z08 | G + M |
| main | POST | `/admin/settings/improvement-suggestions/show` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::improvementSuggestionShow | `settings.view` | Z08 | G + M |
| main | GET | `/admin/settings/intermodal` | [IntermodalSettingsController](../../app/Http/Controller/IntermodalSettingsController.php)::index | `offers.templates` | Z02 | G + M |
| main | POST | `/admin/settings/intermodal` | [IntermodalSettingsController](../../app/Http/Controller/IntermodalSettingsController.php)::index | `offers.templates` | Z02 | G + M |
| main | GET | `/admin/settings/intermodal-terminals` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::intermodalTerminals | `offers.templates` | Z02 | G + M |
| main | POST | `/admin/settings/intermodal-terminals` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::intermodalTerminals | `offers.templates` | Z02 | G + M |
| main | GET | `/admin/settings/intermodal/proposal` | [IntermodalSettingsController](../../app/Http/Controller/IntermodalSettingsController.php)::proposal | `offers.templates` | Z02 | G + M |
| main | GET | `/admin/settings/intermodal/template` | [IntermodalSettingsController](../../app/Http/Controller/IntermodalSettingsController.php)::template | `offers.templates` | Z02 | G + M |
| main | GET | `/admin/settings/lead-statuses` | [LeadStatusController](../../app/Http/Controller/LeadStatusController.php)::index | `offers.templates` | Z02 | G + M |
| main | POST | `/admin/settings/lead-statuses` | [LeadStatusController](../../app/Http/Controller/LeadStatusController.php)::index | `offers.templates` | Z02 | G + M |
| main | GET | `/admin/settings/logging` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::logging | `logging.view` | Z08 | G + M |
| main | POST | `/admin/settings/logging` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::logging | `logging.view` | Z08 | G + M |
| main | GET | `/admin/settings/m365-login` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::oauthLoginAlias | `system.view` | Z08 | G + M |
| main | GET | `/admin/settings/mail` | [MailSettingsController](../../app/Http/Controller/MailSettingsController.php)::index | `settings.mail` | Z02 | G + M |
| main | POST | `/admin/settings/mail` | [MailSettingsController](../../app/Http/Controller/MailSettingsController.php)::index | `settings.mail` | Z02 | G + M |
| main | GET | `/admin/settings/mail-css-check` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::mailCssCheck | `settings.mail` | Z08 | G + M |
| main | GET | `/admin/settings/mail-html-check` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::mailHtmlCheck | `settings.mail` | Z08 | G + M |
| main | GET | `/admin/settings/mail-templates` | [MailTemplateSettingsController](../../app/Http/Controller/MailTemplateSettingsController.php)::index | `settings.mail` | Z02 | G + M |
| main | POST | `/admin/settings/mail-templates` | [MailTemplateSettingsController](../../app/Http/Controller/MailTemplateSettingsController.php)::index | `settings.mail` | Z02 | G + M |
| main | GET | `/admin/settings/mail/oauth/callback` | [MailSettingsController](../../app/Http/Controller/MailSettingsController.php)::oauthCallback | `settings.mail` | Z02 | G + M |
| main | GET | `/admin/settings/mail/oauth/disconnect` | [MailSettingsController](../../app/Http/Controller/MailSettingsController.php)::oauthDisconnect | `settings.mail` | Z02 | G + M |
| main | GET | `/admin/settings/mail/oauth/start` | [MailSettingsController](../../app/Http/Controller/MailSettingsController.php)::oauthStart | `settings.mail` | Z02 | G + M |
| main | GET | `/admin/settings/mail/run-sales-reminders` | [MailSettingsController](../../app/Http/Controller/MailSettingsController.php)::runSalesReminders | `settings.mail UND offers.mail` | Z02 | G + M |
| main | GET | `/admin/settings/matrix-admin` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::offerScopedFreightNotice | `offers.tariffs` | Z02 | G + M |
| main | POST | `/admin/settings/matrix-admin` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::offerScopedFreightNotice | `offers.tariffs` | Z02 | G + M |
| main | GET | `/admin/settings/microsoft-login` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::oauthLoginAlias | `system.view` | Z08 | G + M |
| main | GET | `/admin/settings/monthly-vat-check` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::monthlyVatCheck | `@superadmin` | Z08 | G + M |
| main | POST | `/admin/settings/monthly-vat-check` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::monthlyVatCheck | `@superadmin` | Z08 | G + M |
| main | POST | `/admin/settings/monthly-vat-check/cancel` | [MonthlyVatCheckActionController](../../app/Http/Controller/MonthlyVatCheckActionController.php)::cancel | `@superadmin` | Z02 | G + M |
| main | GET | `/admin/settings/monthly-vat-check/hmrc-test` | [MonthlyVatCheckActionController](../../app/Http/Controller/MonthlyVatCheckActionController.php)::testHmrc | `@superadmin` | Z02 | G + M |
| main | POST | `/admin/settings/monthly-vat-check/hmrc-test` | [MonthlyVatCheckActionController](../../app/Http/Controller/MonthlyVatCheckActionController.php)::testHmrc | `@superadmin` | Z02 | G + M |
| main | GET | `/admin/settings/monthly-vat-check/process` | [MonthlyVatCheckActionController](../../app/Http/Controller/MonthlyVatCheckActionController.php)::process | `@superadmin` | Z02 | G + M |
| main | POST | `/admin/settings/monthly-vat-check/process` | [MonthlyVatCheckActionController](../../app/Http/Controller/MonthlyVatCheckActionController.php)::process | `@superadmin` | Z02 | G + M |
| main | GET | `/admin/settings/monthly-vat-check/report` | [DataMaintenanceController](../../app/Http/Controller/DataMaintenanceController.php)::monthlyVatReport | `@superadmin` | Z03 | G + M |
| main | GET | `/admin/settings/monthly-vat-check/report.csv` | [MonthlyVatCheckActionController](../../app/Http/Controller/MonthlyVatCheckActionController.php)::csv | `@superadmin` | Z03 | G + M |
| main | GET | `/admin/settings/monthly-vat-check/resend` | [MonthlyVatCheckActionController](../../app/Http/Controller/MonthlyVatCheckActionController.php)::resend | `@superadmin` | Z02 | G + M |
| main | POST | `/admin/settings/monthly-vat-check/resend` | [MonthlyVatCheckActionController](../../app/Http/Controller/MonthlyVatCheckActionController.php)::resend | `@superadmin` | Z02 | G + M |
| main | GET | `/admin/settings/monthly-vat-check/run` | [MonthlyVatCheckActionController](../../app/Http/Controller/MonthlyVatCheckActionController.php)::run | `@superadmin` | Z02 | G + M |
| main | POST | `/admin/settings/monthly-vat-check/run` | [MonthlyVatCheckActionController](../../app/Http/Controller/MonthlyVatCheckActionController.php)::run | `@superadmin` | Z02 | G + M |
| main | GET | `/admin/settings/newsletters` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::settings | `newsletters.manage` | Z02 | G + M |
| main | POST | `/admin/settings/newsletters` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::settings | `newsletters.manage` | Z02 | G + M |
| main | POST | `/admin/settings/newsletters/attachment-categories/archive` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::archiveAttachmentCategory | `newsletters.manage` | Z04 | M + F |
| main | POST | `/admin/settings/newsletters/attachment-categories/restore` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::restoreAttachmentCategory | `newsletters.manage` | Z04 | M + F |
| main | POST | `/admin/settings/newsletters/attachment-categories/save` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::saveAttachmentCategory | `newsletters.manage` | Z04 | M + F |
| main | GET | `/admin/settings/oauth-login` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::oauthLoginAlias | `system.view` | Z08 | G + M |
| main | GET | `/admin/settings/offer-numbering` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::numbering | `offers.templates` | Z02 | G + M |
| main | POST | `/admin/settings/offer-numbering` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::numbering | `offers.templates` | Z02 | G + M |
| main | GET | `/admin/settings/offer-statuses` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::offerStatuses | `offers.templates` | Z02 | G + M |
| main | POST | `/admin/settings/offer-statuses` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::offerStatuses | `offers.templates` | Z02 | G + M |
| main | GET | `/admin/settings/offer-structure` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::offerStructure | `settings.view` | Z02 | G + M |
| main | POST | `/admin/settings/offer-structure` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::offerStructure | `settings.edit` | Z02 | G + M |
| main | GET | `/admin/settings/offer-validation` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::offerValidation | `settings.view` | Z02 | G + M |
| main | POST | `/admin/settings/offer-validation` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::offerValidation | `settings.edit` | Z02 | G + M |
| main | GET | `/admin/settings/offers` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::index | `offers.templates` | Z02 | G + M |
| main | GET | `/admin/settings/package-sizes` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::packageSizes | `offers.tariffs` | Z02 | G + M |
| main | POST | `/admin/settings/package-sizes` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::packageSizes | `offers.tariffs` | Z02 | G + M |
| main | GET | `/admin/settings/price-adjustments` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::priceAdjustments | `offers.price_adjustments` | Z02 | G + M |
| main | POST | `/admin/settings/price-adjustments` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::priceAdjustments | `offers.price_adjustments` | Z02 | G + M |
| main | GET | `/admin/settings/project-colors` | [DesignSettingsController](../../app/Http/Controller/DesignSettingsController.php)::projectColors | `offers.templates` | Z02 | G + M |
| main | POST | `/admin/settings/project-colors` | [DesignSettingsController](../../app/Http/Controller/DesignSettingsController.php)::projectColors | `offers.templates` | Z02 | G + M |
| main | GET | `/admin/settings/sales-assignments` | [SalesAssignmentController](../../app/Http/Controller/SalesAssignmentController.php)::settings | `@superadmin` | Z02 | G + M |
| main | POST | `/admin/settings/sales-assignments` | [SalesAssignmentController](../../app/Http/Controller/SalesAssignmentController.php)::settings | `@superadmin` | Z02 | G + M |
| main | GET | `/admin/settings/sea-freight` | [SeaFreightSettingsController](../../app/Http/Controller/SeaFreightSettingsController.php)::index | `offers.blocks` | Z02 | G + M |
| main | POST | `/admin/settings/sea-freight` | [SeaFreightSettingsController](../../app/Http/Controller/SeaFreightSettingsController.php)::index | `offers.blocks` | Z02 | G + M |
| main | GET | `/admin/settings/sectors` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::sectors | `offers.blocks` | Z02 | G + M |
| main | POST | `/admin/settings/sectors` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::sectors | `offers.blocks` | Z02 | G + M |
| main | GET | `/admin/settings/service-categories` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::serviceCategories | `offers.services` | Z02 | G + M |
| main | POST | `/admin/settings/service-categories` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::serviceCategories | `offers.services` | Z02 | G + M |
| main | GET | `/admin/settings/services` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::services | `offers.services` | Z02 | G + M |
| main | POST | `/admin/settings/services` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::services | `offers.services` | Z02 | G + M |
| main | GET | `/admin/settings/shippingnet-companies` | [ShippingnetAddressController](../../app/Http/Controller/ShippingnetAddressController.php)::index | `@superadmin` | Z02 | G + M |
| main | POST | `/admin/settings/shippingnet-companies` | [ShippingnetAddressController](../../app/Http/Controller/ShippingnetAddressController.php)::index | `@superadmin` | Z02 | G + M |
| main | POST | `/admin/settings/shippingnet-companies/adopt-field` | [ShippingnetAddressController](../../app/Http/Controller/ShippingnetAddressController.php)::adoptField | `@superadmin` | Z02 | G + M |
| main | GET | `/admin/settings/shippingnet-companies/comparison` | [ShippingnetAddressController](../../app/Http/Controller/ShippingnetAddressController.php)::comparison | `@superadmin` | Z02 | G + M |
| main | GET | `/admin/settings/shippingnet-companies/search` | [ShippingnetAddressController](../../app/Http/Controller/ShippingnetAddressController.php)::search | `@superadmin` | Z03 | G + M |
| main | GET | `/admin/settings/shippingnet-companies/status` | [ShippingnetAddressController](../../app/Http/Controller/ShippingnetAddressController.php)::status | `@superadmin` | Z02 | G + M |
| main | GET | `/admin/settings/signatures` | [SignatureSettingsController](../../app/Http/Controller/SignatureSettingsController.php)::index | `settings.signatures` | Z02 | G + M |
| main | POST | `/admin/settings/signatures` | [SignatureSettingsController](../../app/Http/Controller/SignatureSettingsController.php)::index | `settings.signatures` | Z02 | G + M |
| main | GET | `/admin/settings/tariff-countries` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::tariffCountries | `offers.tariffs` | Z02 | G + M |
| main | POST | `/admin/settings/tariff-countries` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::tariffCountries | `offers.tariffs` | Z02 | G + M |
| main | GET | `/admin/settings/tariff-matrix` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::offerScopedFreightNotice | `offers.tariffs` | Z02 | G + M |
| main | POST | `/admin/settings/tariff-matrix` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::offerScopedFreightNotice | `offers.tariffs` | Z02 | G + M |
| main | GET | `/admin/settings/tariffs` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::offerScopedFreightNotice | `offers.tariffs` | Z02 | G + M |
| main | POST | `/admin/settings/tariffs` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::offerScopedFreightNotice | `offers.tariffs` | Z02 | G + M |
| main | GET | `/admin/settings/tender-categories` | [TenderCategorySettingsController](../../app/Http/Controller/TenderCategorySettingsController.php)::index | `tenders.view UND offers.templates` | Z02 | G + M |
| main | POST | `/admin/settings/tender-categories` | [TenderCategorySettingsController](../../app/Http/Controller/TenderCategorySettingsController.php)::index | `tenders.view UND tenders.edit UND offers.templates` | Z02 | G + M |
| main | GET | `/admin/settings/tender-statuses` | [TenderController](../../app/Http/Controller/TenderController.php)::statusSettings | `tenders.view UND offers.templates` | Z02 | G + M |
| main | POST | `/admin/settings/tender-statuses` | [TenderController](../../app/Http/Controller/TenderController.php)::statusSettings | `tenders.view UND tenders.edit UND offers.templates` | Z02 | G + M |
| main | GET | `/admin/settings/text-templates` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::textTemplates | `offers.templates` | Z02 | G + M |
| main | POST | `/admin/settings/text-templates` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::textTemplates | `offers.templates` | Z02 | G + M |
| main | GET | `/admin/settings/trusted-networks` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::trustedNetworks | `networks.manage` | Z08 | G + M |
| main | POST | `/admin/settings/trusted-networks` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::trustedNetworks | `networks.manage` | Z08 | G + M |
| main | GET | `/admin/settings/upload-info` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::uploadInfo | `settings.design` | Z08 | G + M |
| main | GET | `/admin/settings/warehouse-logistics` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::warehouseLogistics | `settings.manage` | Z02 | G + M |
| main | POST | `/admin/settings/warehouse-logistics` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::warehouseLogistics | `settings.manage` | Z02 | G + M |
| main | GET | `/admin/settings/weight-classes` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::weightClasses | `offers.tariffs` | Z02 | G + M |
| main | POST | `/admin/settings/weight-classes` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::weightClasses | `offers.tariffs` | Z02 | G + M |
| main | GET | `/admin/settings/zone-model-import` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::zoneModelImport | `offers.tariffs` | Z02 | G + M |
| main | POST | `/admin/settings/zone-model-import` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::zoneModelImport | `offers.tariffs` | Z02 | G + M |
| main | GET | `/admin/settings/zone-models` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::zoneModels | `offers.tariffs` | Z02 | G + M |
| main | POST | `/admin/settings/zone-models` | [OfferSettingsController](../../app/Http/Controller/OfferSettingsController.php)::zoneModels | `offers.tariffs` | Z02 | G + M |
| main | GET | `/admin/signature` | [UserSignatureController](../../app/Http/Controller/UserSignatureController.php)::index | `@login` | Z02 | G + M |
| main | POST | `/admin/signature` | [UserSignatureController](../../app/Http/Controller/UserSignatureController.php)::index | `@login` | Z02 | G + M |
| main | GET | `/admin/system` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::status | `system.view` | Z08 | G + M |
| main | POST | `/admin/system` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::status | `system.view` | Z08 | G + M |
| main | POST | `/admin/system/address0-bmd-import-process` | [DataMaintenanceController](../../app/Http/Controller/DataMaintenanceController.php)::address0BmdImport | `@superadmin` | Z02 | G + M |
| main | GET | `/admin/system/build-check` | [SystemRuntimeController](../../app/Http/Controller/SystemRuntimeController.php)::buildCheck | `@login` | Z08 | G + M |
| main | POST | `/admin/system/build-check` | [SystemRuntimeController](../../app/Http/Controller/SystemRuntimeController.php)::buildCheck | `@login` | Z08 | G + M |
| main | GET | `/admin/system/compatibility` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::compatibility | `@superadmin` | Z08 | G + M |
| main | GET | `/admin/system/cron-jobs` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::cronJobs | `@superadmin` | Z08 | G + M |
| main | POST | `/admin/system/cron-jobs` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::cronJobs | `@superadmin` | Z08 | G + M |
| main | POST | `/admin/system/debug-mode` | [SystemRuntimeController](../../app/Http/Controller/SystemRuntimeController.php)::debugMode | `@login` | Z08 | G + M |
| main | GET | `/admin/system/impersonate` | [SystemRuntimeController](../../app/Http/Controller/SystemRuntimeController.php)::impersonate | `@superadmin` | Z08 | G + M |
| main | POST | `/admin/system/impersonate` | [SystemRuntimeController](../../app/Http/Controller/SystemRuntimeController.php)::impersonate | `@superadmin` | Z08 | G + M |
| main | GET | `/admin/system/impersonate/stop` | [SystemRuntimeController](../../app/Http/Controller/SystemRuntimeController.php)::stopImpersonation | `@login` | Z08 | G + M |
| main | GET | `/admin/system/mssql-contacts` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::mssqlContacts | `settings.view` | Z08 | G + M |
| main | POST | `/admin/system/mssql-contacts` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::mssqlContacts | `settings.view` | Z08 | G + M |
| main | POST | `/admin/system/mssql-contacts/queue-worker` | [DataMaintenanceController](../../app/Http/Controller/DataMaintenanceController.php)::mssqlQueueWorker | `settings.view` | Z02 | G + M |
| main | GET | `/admin/system/mssql-drivers` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::mssqlDrivers | `settings.view` | Z08 | G + M |
| main | GET | `/admin/system/oauth-login` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::oauthLogin | `system.view` | Z08 | G + M |
| main | POST | `/admin/system/oauth-login` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::oauthLogin | `system.view` | Z08 | G + M |
| main | GET | `/admin/system/test-500` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::test500 | `system.view` | Z08 | G + M |
| main | POST | `/admin/system/test-500` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::test500 | `system.view` | Z08 | G + M |
| main | GET | `/admin/system/view-as-role` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::viewAsRole | `@superadmin` | Z08 | G + M |
| main | POST | `/admin/system/view-as-role` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::viewAsRole | `@superadmin` | Z08 | G + M |
| main | GET | `/admin/tenders` | [TenderController](../../app/Http/Controller/TenderController.php)::index | `tenders.view` | Z02 | G + M |
| main | GET | `/admin/tenders/analysis` | [CommercialStatusAnalysisController](../../app/Http/Controller/CommercialStatusAnalysisController.php)::tenders | `tenders.view UND tenders.analytics` | Z03 | G + M |
| main | GET | `/admin/tenders/analysis/kategorien.xlsx` | [CommercialStatusAnalysisController](../../app/Http/Controller/CommercialStatusAnalysisController.php)::exportTenderCategories | `tenders.view UND tenders.analytics` | Z03 | G + M |
| main | GET | `/admin/tenders/analysis/kunden.xlsx` | [CommercialStatusAnalysisController](../../app/Http/Controller/CommercialStatusAnalysisController.php)::exportTenderCustomers | `tenders.view UND tenders.analytics` | Z03 | G + M |
| main | GET | `/admin/tenders/approval` | [TenderController](../../app/Http/Controller/TenderController.php)::approval | `tenders.view` | Z02 | G + M |
| main | GET | `/admin/tenders/create` | [TenderController](../../app/Http/Controller/TenderController.php)::create | `tenders.edit` | Z02 | G + M |
| main | POST | `/admin/tenders/create` | [TenderController](../../app/Http/Controller/TenderController.php)::create | `tenders.edit` | Z02 | G + M |
| main | POST | `/admin/tenders/credentials` | [TenderController](../../app/Http/Controller/TenderController.php)::credentials | `tenders.view UND tenders.credentials.reveal` | Z02 | G + M |
| main | POST | `/admin/tenders/delete` | [TenderController](../../app/Http/Controller/TenderController.php)::delete | `@superadmin UND tenders.edit` | Z02 | G + M |
| main | POST | `/admin/tenders/document-delete` | [TenderController](../../app/Http/Controller/TenderController.php)::documentDelete | `tenders.edit` | Z02 | G + M |
| main | GET | `/admin/tenders/document-download` | [TenderController](../../app/Http/Controller/TenderController.php)::documentDownload | `tenders.view` | Z04 | M + F |
| main | GET | `/admin/tenders/document-group-download` | [TenderController](../../app/Http/Controller/TenderController.php)::documentGroupDownload | `tenders.view` | Z04 | M + F |
| main | POST | `/admin/tenders/document-portal-upload` | [TenderController](../../app/Http/Controller/TenderController.php)::documentPortalUpload | `tenders.edit` | Z02 | G + M |
| main | POST | `/admin/tenders/document-upload` | [TenderController](../../app/Http/Controller/TenderController.php)::documentUpload | `tenders.edit` | Z02 | G + M |
| main | GET | `/admin/tenders/edit` | [TenderController](../../app/Http/Controller/TenderController.php)::edit | `tenders.edit` | Z02 | G + M |
| main | POST | `/admin/tenders/edit` | [TenderController](../../app/Http/Controller/TenderController.php)::edit | `tenders.edit` | Z02 | G + M |
| main | GET | `/admin/tenders/final-documents-mail` | [TenderController](../../app/Http/Controller/TenderController.php)::finalDocumentsMail | `tenders.view` | Z02 | G + M |
| main | GET | `/system/tenders/public-links` | [TenantTenderPublicLinkController](../../app/Http/Controller/TenantTenderPublicLinkController.php)::index | `tenders.view` | Z02 | M + F |
| main | POST | `/system/tenders/public-links` | [TenantTenderPublicLinkController](../../app/Http/Controller/TenantTenderPublicLinkController.php)::index | `tenders.view` + fachliche Schreib-/Linkprüfung | Z02 | M + F |
| main | GET | `/admin/tenders/message-attachment-download` | [TenderController](../../app/Http/Controller/TenderController.php)::messageAttachmentDownload | `tenders.view` | Z04 | M + F |
| main | POST | `/admin/tenders/note-create` | [TenderController](../../app/Http/Controller/TenderController.php)::noteCreate | `tenders.edit` | Z02 | G + M |
| main | POST | `/admin/tenders/note-delete` | [TenderController](../../app/Http/Controller/TenderController.php)::noteDelete | `tenders.edit` | Z02 | G + M |
| main | GET | `/admin/tenders/note-edit` | [TenderController](../../app/Http/Controller/TenderController.php)::noteEdit | `tenders.edit` | Z02 | G + M |
| main | GET | `/admin/tenders/note-image` | [TenderController](../../app/Http/Controller/TenderController.php)::noteImage | `tenders.view` | Z04 | M + F |
| main | POST | `/admin/tenders/note-image-upload` | [TenderController](../../app/Http/Controller/TenderController.php)::noteImageUpload | `tenders.edit` | Z04 | M + F |
| main | POST | `/admin/tenders/note-update` | [TenderController](../../app/Http/Controller/TenderController.php)::noteUpdate | `tenders.edit` | Z02 | G + M |
| main | GET | `/admin/tenders/portals` | [TenderPortalController](../../app/Http/Controller/TenderPortalController.php)::index | `tenders.view` | Z02 | G + M |
| main | POST | `/admin/tenders/portals` | [TenderPortalController](../../app/Http/Controller/TenderPortalController.php)::index | `tenders.view UND tenders.edit` | Z02 | G + M |
| main | POST | `/admin/tenders/portals/credentials` | [TenderPortalController](../../app/Http/Controller/TenderPortalController.php)::credentials | `tenders.view UND tenders.credentials.reveal` | Z02 | G + M |
| main | GET | `/admin/tenders/portals/customers` | [TenderPortalController](../../app/Http/Controller/TenderPortalController.php)::customers | `tenders.view` | Z02 | G + M |
| main | POST | `/admin/tenders/portals/login` | [TenderPortalController](../../app/Http/Controller/TenderPortalController.php)::login | `tenders.view UND tenders.edit` | Z01 | G + M |
| main | POST | `/admin/tenders/reminder-delete` | [TenderController](../../app/Http/Controller/TenderController.php)::reminderDelete | `tenders.edit` | Z02 | G + M |
| main | POST | `/admin/tenders/reminder-save` | [TenderController](../../app/Http/Controller/TenderController.php)::reminderSave | `tenders.edit` | Z02 | G + M |
| main | POST | `/admin/tenders/request-create` | [TenderController](../../app/Http/Controller/TenderController.php)::requestCreate | `tenders.edit` | Z02 | G + M |
| main | POST | `/admin/tenders/request-delete` | [TenderController](../../app/Http/Controller/TenderController.php)::requestDelete | `tenders.edit` | Z02 | G + M |
| main | POST | `/admin/tenders/request-documents-update` | [TenderController](../../app/Http/Controller/TenderController.php)::requestDocumentsUpdate | `tenders.edit` | Z02 | G + M |
| main | POST | `/admin/tenders/request-message` | [TenderController](../../app/Http/Controller/TenderController.php)::requestMessage | `tenders.edit` | Z02 | G + M |
| main | POST | `/admin/tenders/request-resend` | [TenderController](../../app/Http/Controller/TenderController.php)::requestResend | `tenders.edit` | Z02 | G + M |
| main | POST | `/admin/tenders/request-result` | [TenderController](../../app/Http/Controller/TenderController.php)::requestResult | `tenders.edit` | Z02 | G + M |
| main | POST | `/admin/tenders/request-update` | [TenderController](../../app/Http/Controller/TenderController.php)::requestUpdate | `tenders.edit` | Z02 | G + M |
| main | POST | `/admin/tenders/send-approval` | [TenderController](../../app/Http/Controller/TenderController.php)::sendApproval | `tenders.edit` | Z02 | G + M |
| main | POST | `/admin/tenders/send-final-documents` | [TenderController](../../app/Http/Controller/TenderController.php)::sendFinalDocuments | `tenders.edit` | Z02 | G + M |
| main | GET | `/admin/tenders/show` | [TenderController](../../app/Http/Controller/TenderController.php)::show | `tenders.view` | Z02 | G + M |
| main | GET | `/admin/tools/address-map` | [AddressMapController](../../app/Http/Controller/AddressMapController.php)::index | `customers.view` | Z02 | G + M |
| main | GET | `/admin/tools/address-map/customers` | [AddressMapController](../../app/Http/Controller/AddressMapController.php)::customers | `customers.view` | Z02 | G + M |
| main | POST | `/admin/tools/address-map/delete` | [AddressMapController](../../app/Http/Controller/AddressMapController.php)::delete | `customers.edit` | Z02 | G + M |
| main | GET | `/admin/tools/address-map/lead` | [LeadAddressMapController](../../app/Http/Controller/LeadAddressMapController.php)::index | `customers.edit` | Z02 | G + M |
| main | POST | `/admin/tools/address-map/locate` | [AddressMapController](../../app/Http/Controller/AddressMapController.php)::locate | `customers.view` | Z02 | G + M |
| main | POST | `/admin/tools/address-map/pdf` | [AddressMapController](../../app/Http/Controller/AddressMapController.php)::pdf | `customers.view` | Z04 | M + F |
| main | POST | `/admin/tools/address-map/prepare` | [AddressMapController](../../app/Http/Controller/AddressMapController.php)::prepare | `customers.view` | Z02 | G + M |
| main | POST | `/admin/tools/address-map/save` | [AddressMapController](../../app/Http/Controller/AddressMapController.php)::save | `customers.edit` | Z02 | G + M |
| main | GET | `/admin/tools/address-map/saved` | [AddressMapController](../../app/Http/Controller/AddressMapController.php)::saved | `customers.view` | Z02 | G + M |
| main | GET | `/admin/tools/customer-data-compare` | [DataMaintenanceController](../../app/Http/Controller/DataMaintenanceController.php)::customerDataCompare | `@superadmin` | Z02 | G + M |
| main | GET | `/admin/tools/customer-reconciliation` | [CustomerReconciliationController](../../app/Http/Controller/CustomerReconciliationController.php)::index | `customer_reconciliation.view` | Z02 | G + M |
| main | POST | `/admin/tools/customer-reconciliation/analyze` | [CustomerReconciliationController](../../app/Http/Controller/CustomerReconciliationController.php)::analyze | `customer_reconciliation.run` | Z02 | G + M |
| main | POST | `/admin/tools/customer-reconciliation/apply` | [CustomerReconciliationController](../../app/Http/Controller/CustomerReconciliationController.php)::apply | `customer_reconciliation.run` | Z02 | G + M |
| main | GET | `/admin/tools/customer-reconciliation/download` | [CustomerReconciliationController](../../app/Http/Controller/CustomerReconciliationController.php)::download | `customer_reconciliation.view` | Z04 | M + F |
| main | GET | `/admin/tools/customer-reconciliation/map` | [CustomerReconciliationController](../../app/Http/Controller/CustomerReconciliationController.php)::map | `customer_reconciliation.run` | Z02 | G + M |
| main | POST | `/admin/tools/customer-reconciliation/process` | [CustomerReconciliationController](../../app/Http/Controller/CustomerReconciliationController.php)::process | `customer_reconciliation.run` | Z02 | G + M |
| main | GET | `/admin/tools/customer-reconciliation/progress` | [CustomerReconciliationController](../../app/Http/Controller/CustomerReconciliationController.php)::progress | `customer_reconciliation.view` | Z02 | G + M |
| main | GET | `/admin/tools/customer-reconciliation/review` | [CustomerReconciliationController](../../app/Http/Controller/CustomerReconciliationController.php)::review | `customer_reconciliation.view` | Z02 | G + M |
| main | POST | `/admin/tools/customer-reconciliation/upload` | [CustomerReconciliationController](../../app/Http/Controller/CustomerReconciliationController.php)::upload | `customer_reconciliation.run` | Z02 | G + M |
| main | GET | `/admin/tools/european-holidays` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::europeanHolidays | `@login` | Z08 | G + M |
| main | GET | `/admin/tools/exchange-rates` | [ReferenceDataToolsController](../../app/Http/Controller/ReferenceDataToolsController.php)::exchangeRates | `@login` | Z02 | G + M |
| main | GET | `/admin/tools/fuel-table` | [ReferenceDataToolsController](../../app/Http/Controller/ReferenceDataToolsController.php)::fuelTable | `@login` | Z02 | G + M |
| main | GET | `/admin/tools/route-distance` | [RouteDistanceController](../../app/Http/Controller/RouteDistanceController.php)::show | `customers.view` | Z02 | G + M |
| main | GET | `/admin/tools/route-distance/address-search` | [RouteDistanceController](../../app/Http/Controller/RouteDistanceController.php)::addressSearch | `customers.view` | Z03 | G + M |
| main | POST | `/admin/tools/route-distance/calculate` | [RouteDistanceController](../../app/Http/Controller/RouteDistanceController.php)::calculate | `customers.view` | Z02 | G + M |
| main | POST | `/admin/tools/route-distance/delete` | [RouteDistanceController](../../app/Http/Controller/RouteDistanceController.php)::delete | `customers.edit` | Z02 | G + M |
| main | POST | `/admin/tools/route-distance/save` | [RouteDistanceController](../../app/Http/Controller/RouteDistanceController.php)::save | `customers.edit` | Z02 | G + M |
| main | GET | `/admin/tools/structure-check` | [StructureCheckController](../../app/Http/Controller/StructureCheckController.php)::show | `system.view` | Z08 | G + M |
| main | GET | `/admin/tools/trailer-loading` | [TrailerLoadingController](../../app/Http/Controller/TrailerLoadingController.php)::index | `@login` | Z02 | G + M |
| main | POST | `/admin/tools/trailer-loading` | [TrailerLoadingController](../../app/Http/Controller/TrailerLoadingController.php)::index | `@login` | Z02 | G + M |
| main | GET | `/admin/tools/transport-vehicles` | [TransportVehicleController](../../app/Http/Controller/TransportVehicleController.php)::index | `transport.manage` | Z02 | G + M |
| main | POST | `/admin/tools/transport-vehicles` | [TransportVehicleController](../../app/Http/Controller/TransportVehicleController.php)::index | `transport.manage` | Z02 | G + M |
| main | GET | `/admin/users` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::users | `users.manage` | Z01 | G + M |
| main | GET | `/admin/users/edit` | [UserAdministrationController](../../app/Http/Controller/UserAdministrationController.php)::edit | `users.manage` | Z01 | G + M |
| main | POST | `/admin/users/edit` | [UserAdministrationController](../../app/Http/Controller/UserAdministrationController.php)::edit | `users.manage` | Z01 | G + M |
| main | GET | `/admin/users/invite` | [UserAdministrationController](../../app/Http/Controller/UserAdministrationController.php)::invite | `users.manage` | Z01 | G + M |
| main | POST | `/admin/users/invite` | [UserAdministrationController](../../app/Http/Controller/UserAdministrationController.php)::invite | `users.manage` | Z01 | G + M |
| main | POST | `/admin/users/notification-preferences` | [UserNotificationSettingsController](../../app/Http/Controller/UserNotificationSettingsController.php)::save | `users.manage` | Z01 | G + M |
| main | GET | `/admin/users/reassign-records` | [UserAdministrationController](../../app/Http/Controller/UserAdministrationController.php)::reassignRecords | `users.manage` | Z01 | G + M |
| main | POST | `/admin/users/reassign-records` | [UserAdministrationController](../../app/Http/Controller/UserAdministrationController.php)::reassignRecords | `users.manage` | Z01 | G + M |
| main | POST | `/admin/users/sales-assignment-access` | [SalesAssignmentController](../../app/Http/Controller/SalesAssignmentController.php)::userSettings | `@superadmin UND users.manage` | Z01 | G + M |
| main | GET | `/admin/vat-checks` | [SystemAdministrationController](../../app/Http/Controller/SystemAdministrationController.php)::vatChecks | `@superadmin` | Z08 | G + M |
| main | GET | `/admin/vat-checks/address-correct` | [MonthlyVatCheckActionController](../../app/Http/Controller/MonthlyVatCheckActionController.php)::correctAddress | `@superadmin` | Z02 | G + M |
| main | POST | `/admin/vat-checks/address-correct` | [MonthlyVatCheckActionController](../../app/Http/Controller/MonthlyVatCheckActionController.php)::correctAddress | `@superadmin` | Z02 | G + M |
| main | GET | `/admin/vat-checks/report` | [DataMaintenanceController](../../app/Http/Controller/DataMaintenanceController.php)::monthlyVatReport | `@superadmin` | Z03 | G + M |
| main | GET | `/admin/vat-checks/report.csv` | [MonthlyVatCheckActionController](../../app/Http/Controller/MonthlyVatCheckActionController.php)::csv | `@superadmin` | Z03 | G + M |
| main | GET | `/admin/vat-checks/resend` | [MonthlyVatCheckActionController](../../app/Http/Controller/MonthlyVatCheckActionController.php)::resend | `@superadmin` | Z02 | G + M |
| main | POST | `/admin/vat-checks/resend` | [MonthlyVatCheckActionController](../../app/Http/Controller/MonthlyVatCheckActionController.php)::resend | `@superadmin` | Z02 | G + M |
| main | GET | `/admin/wemail` | [LeadMailInboxController](../../app/Http/Controller/LeadMailInboxController.php)::wemail | `customers.edit` | Z02 | G + M |
| main | GET | `/anfrage` | [PublicRequestController](../../app/Http/Controller/PublicRequestController.php)::form | `@public` | Z05 | M + F |
| main | POST | `/anfrage` | [PublicRequestController](../../app/Http/Controller/PublicRequestController.php)::form | `@public` | Z05 | M + F |
| main | POST | `/anfrage/uid-check` | [PublicRequestController](../../app/Http/Controller/PublicRequestController.php)::uidCheck | `@public` | Z05 | M + F |
| main | GET | `/angebot` | [OfferPortalController](../../app/Http/Controller/OfferPortalController.php)::index | `@public` | Z05 | M + F |
| main | POST | `/angebot` | [OfferPortalController](../../app/Http/Controller/OfferPortalController.php)::index | `@public` | Z05 | M + F |
| main | GET | `/angebot/contact-photo` | [PublicOfferAssetController](../../app/Http/Controller/PublicOfferAssetController.php)::contactPhoto | `@public` | Z05 | M + F |
| main | GET | `/angebot/download` | [PublicOfferAssetController](../../app/Http/Controller/PublicOfferAssetController.php)::download | `@public` | Z05 | M + F |
| main | GET | `/asset/favicon` | [BrandAssetController](../../app/Http/Controller/BrandAssetController.php)::favicon | `@public` | Z06 | G + M + F |
| main | GET | `/asset/login-background` | [BrandAssetController](../../app/Http/Controller/BrandAssetController.php)::loginBackground | `@public` | Z01 | G + M |
| main | GET | `/asset/login-logo` | [BrandAssetController](../../app/Http/Controller/BrandAssetController.php)::loginLogo | `@public` | Z01 | G + M |
| main | GET | `/asset/portal-logo` | [BrandAssetController](../../app/Http/Controller/BrandAssetController.php)::portalLogo | `@public` | Z06 | G + M + F |
| main | GET | `/asset/public-logo` | [BrandAssetController](../../app/Http/Controller/BrandAssetController.php)::publicLogo | `@public` | Z06 | G + M + F |
| main | GET | `/asset/public-logo-dark` | [BrandAssetController](../../app/Http/Controller/BrandAssetController.php)::publicLogoDark | `@public` | Z06 | G + M + F |
| main | GET | `/ausschreibung/anfrage` | [TenderController](../../app/Http/Controller/TenderController.php)::publicRequest | `@public` | Z05 | M + F |
| main | POST | `/ausschreibung/anfrage` | [TenderController](../../app/Http/Controller/TenderController.php)::publicRequest | `@public` | Z05 | M + F |
| main | GET | `/ausschreibung/anhang` | [TenderController](../../app/Http/Controller/TenderController.php)::publicRequestAttachment | `@public` | Z05 | M + F |
| main | GET | `/ausschreibung/dokument` | [TenderController](../../app/Http/Controller/TenderController.php)::publicRequestDocument | `@public` | Z05 | M + F |
| main | GET | `/ausschreibung/ergebnisdokument` | [TenderController](../../app/Http/Controller/TenderController.php)::publicFinalDocument | `@public` | Z05 | M + F |
| main | GET | `/ausschreibung/ergebnisdokumente` | [TenderController](../../app/Http/Controller/TenderController.php)::publicFinalDocuments | `@public` | Z05 | M + F |
| main | GET | `/ausschreibung/info-dokument` | [TenderController](../../app/Http/Controller/TenderController.php)::publicInfoDocument | `@public` | Z05 | M + F |
| main | GET | `/cron/address0-bmd-import` | [SystemCronController](../../app/Http/Controller/SystemCronController.php)::address0BmdImport | `@public` | Z07 | G + M |
| main | GET | `/cron/address0-bmd-import/index.php` | [SystemCronController](../../app/Http/Controller/SystemCronController.php)::address0BmdImport | `@public` | Z07 | G + M |
| main | GET | `/cron/backup-report` | [BackupReportController](../../app/Http/Controller/BackupReportController.php)::send | `@public` | Z07 | G + M |
| main | GET | `/cron/contact-data-completion` | [SystemCronController](../../app/Http/Controller/SystemCronController.php)::contactDataCompletion | `@public` | Z07 | G + M |
| main | GET | `/cron/contact-data-completion/index.php` | [SystemCronController](../../app/Http/Controller/SystemCronController.php)::contactDataCompletion | `@public` | Z07 | G + M |
| main | GET | `/cron/customer-contact-address-book-sync` | [CustomerContactController](../../app/Http/Controller/CustomerContactController.php)::addressBookQueueCron | `@public` | Z07 | G + M |
| main | GET | `/cron/customer-contact-address-book-sync/index.php` | [CustomerContactController](../../app/Http/Controller/CustomerContactController.php)::addressBookQueueCron | `@public` | Z07 | G + M |
| main | GET | `/cron/lead-calendar-sync` | [LeadCalendarIntegrationController](../../app/Http/Controller/LeadCalendarIntegrationController.php)::cron | `@public` | Z07 | G + M |
| main | GET | `/cron/lead-calendar-sync/index.php` | [LeadCalendarIntegrationController](../../app/Http/Controller/LeadCalendarIntegrationController.php)::cron | `@public` | Z07 | G + M |
| main | GET | `/cron/lead-notifications` | [SystemCronController](../../app/Http/Controller/SystemCronController.php)::leadNotifications | `@public` | Z07 | G + M |
| main | GET | `/cron/lead-notifications/index.php` | [SystemCronController](../../app/Http/Controller/SystemCronController.php)::leadNotifications | `@public` | Z07 | G + M |
| main | GET | `/cron/monthly-vat-check` | [SystemCronController](../../app/Http/Controller/SystemCronController.php)::monthlyVatCheck | `@public` | Z07 | G + M |
| main | GET | `/cron/monthly-vat-check/index.php` | [SystemCronController](../../app/Http/Controller/SystemCronController.php)::monthlyVatCheck | `@public` | Z07 | G + M |
| main | GET | `/cron/mssql-address-jobs` | [SystemCronController](../../app/Http/Controller/SystemCronController.php)::mssqlAddressJobs | `@public` | Z07 | G + M |
| main | GET | `/cron/mssql-address-jobs/index.php` | [SystemCronController](../../app/Http/Controller/SystemCronController.php)::mssqlAddressJobs | `@public` | Z07 | G + M |
| main | GET | `/cron/newsletters/process` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::cron | `@public` | Z07 | G + M |
| main | GET | `/cron/sales-reminders` | [SystemCronController](../../app/Http/Controller/SystemCronController.php)::salesReminders | `@public` | Z07 | G + M |
| main | GET | `/cron/sales-reminders/index.php` | [SystemCronController](../../app/Http/Controller/SystemCronController.php)::salesReminders | `@public` | Z07 | G + M |
| main | GET | `/cron/shippingnet-companies` | [SystemCronController](../../app/Http/Controller/SystemCronController.php)::shippingnetCompanies | `@public` | Z07 | G + M |
| main | GET | `/cron/shippingnet-companies-worker` | [SystemCronController](../../app/Http/Controller/SystemCronController.php)::shippingnetCompaniesWorker | `@public` | Z07 | G + M |
| main | GET | `/cron/shippingnet-companies-worker/index.php` | [SystemCronController](../../app/Http/Controller/SystemCronController.php)::shippingnetCompaniesWorker | `@public` | Z07 | G + M |
| main | GET | `/cron/shippingnet-companies/index.php` | [SystemCronController](../../app/Http/Controller/SystemCronController.php)::shippingnetCompanies | `@public` | Z07 | G + M |
| main | GET | `/cron/tender-portal-reminders` | [SystemCronController](../../app/Http/Controller/SystemCronController.php)::tenderPortalReminders | `@public` | Z07 | G + M |
| main | GET | `/cron/tender-reminders` | [TenderController](../../app/Http/Controller/TenderController.php)::remindersCron | `@public` | Z07 | G + M |
| main | GET | `/dokument` | [CustomerDocumentController](../../app/Http/Controller/CustomerDocumentController.php)::publicPortal | `@public` | Z05 | M + F |
| main | GET | `/dokument/download` | [CustomerDocumentController](../../app/Http/Controller/CustomerDocumentController.php)::publicDownload | `@public` | Z05 | M + F |
| main | GET | `/favicon.ico` | [BrandAssetController](../../app/Http/Controller/BrandAssetController.php)::favicon | `@public` | Z06 | G + M + F |
| main | GET | `/mail` | [LeadMailInboxController](../../app/Http/Controller/LeadMailInboxController.php)::wemail | `customers.edit` | Z09 | M |
| main | GET | `/mail/assign` | [LeadMailInboxController](../../app/Http/Controller/LeadMailInboxController.php)::assignAttachments | `customers.edit` | Z09 | M |
| main | POST | `/mail/assign` | [LeadMailInboxController](../../app/Http/Controller/LeadMailInboxController.php)::assignAttachments | `customers.edit` | Z09 | M |
| main | GET | `/mail/assign/search` | [WeMailAssignmentLookupController](../../app/Http/Controller/WeMailAssignmentLookupController.php)::search | `customers.edit` | Z09 | M |
| main | GET | `/mail/attachment` | [LeadMailInboxController](../../app/Http/Controller/LeadMailInboxController.php)::attachment | `customers.edit` | Z09 | M |
| main | GET | `/mail/attachments/assign` | [LeadMailInboxController](../../app/Http/Controller/LeadMailInboxController.php)::assignAttachments | `customers.edit` | Z09 | M |
| main | POST | `/mail/attachments/assign` | [LeadMailInboxController](../../app/Http/Controller/LeadMailInboxController.php)::assignAttachments | `customers.edit` | Z09 | M |
| main | GET | `/mail/compose` | [LeadMailInboxController](../../app/Http/Controller/LeadMailInboxController.php)::compose | `customers.edit` | Z09 | M |
| main | POST | `/mail/compose` | [LeadMailInboxController](../../app/Http/Controller/LeadMailInboxController.php)::compose | `customers.edit` | Z09 | M |
| main | POST | `/mail/delete` | [LeadMailInboxController](../../app/Http/Controller/LeadMailInboxController.php)::delete | `customers.edit` | Z09 | M |
| main | POST | `/mail/folders/ensure-done` | [LeadMailInboxController](../../app/Http/Controller/LeadMailInboxController.php)::ensureDoneFolder | `customers.edit` | Z09 | M |
| main | POST | `/mail/move` | [LeadMailInboxController](../../app/Http/Controller/LeadMailInboxController.php)::move | `customers.edit` | Z09 | M |
| main | GET | `/newsletter/attachment` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::attachment | `@public` | Z05 | M + F |
| main | GET | `/newsletter/attachment-image` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::attachmentImage | `@public` | Z05 | M + F |
| main | GET | `/newsletter/image` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::image | `@public` | Z05 | M + F |
| main | GET | `/newsletter/unsubscribe` | [NewsletterController](../../app/Http/Controller/NewsletterController.php)::unsubscribe | `@public` | Z05 | M + F |
| main | GET | `/public/cron/address0-bmd-import/index.php` | [SystemCronController](../../app/Http/Controller/SystemCronController.php)::address0BmdImport | `@public` | Z07 | G + M |
| main | GET | `/public/cron/contact-data-completion/index.php` | [SystemCronController](../../app/Http/Controller/SystemCronController.php)::contactDataCompletion | `@public` | Z07 | G + M |
| main | GET | `/public/cron/customer-contact-address-book-sync/index.php` | [CustomerContactController](../../app/Http/Controller/CustomerContactController.php)::addressBookQueueCron | `@public` | Z07 | G + M |
| main | GET | `/public/cron/lead-calendar-sync/index.php` | [LeadCalendarIntegrationController](../../app/Http/Controller/LeadCalendarIntegrationController.php)::cron | `@public` | Z07 | G + M |
| main | GET | `/public/cron/lead-notifications/index.php` | [SystemCronController](../../app/Http/Controller/SystemCronController.php)::leadNotifications | `@public` | Z07 | G + M |
| main | GET | `/public/cron/monthly-vat-check/index.php` | [SystemCronController](../../app/Http/Controller/SystemCronController.php)::monthlyVatCheck | `@public` | Z07 | G + M |
| main | GET | `/public/cron/mssql-address-jobs/index.php` | [SystemCronController](../../app/Http/Controller/SystemCronController.php)::mssqlAddressJobs | `@public` | Z07 | G + M |
| main | GET | `/public/cron/sales-reminders/index.php` | [SystemCronController](../../app/Http/Controller/SystemCronController.php)::salesReminders | `@public` | Z07 | G + M |
| main | GET | `/public/cron/shippingnet-companies-worker/index.php` | [SystemCronController](../../app/Http/Controller/SystemCronController.php)::shippingnetCompaniesWorker | `@public` | Z07 | G + M |
| main | GET | `/public/cron/shippingnet-companies/index.php` | [SystemCronController](../../app/Http/Controller/SystemCronController.php)::shippingnetCompanies | `@public` | Z07 | G + M |
| main | GET | `/request` | [PublicRequestController](../../app/Http/Controller/PublicRequestController.php)::form | `@public` | Z05 | M + F |
| main | POST | `/request` | [PublicRequestController](../../app/Http/Controller/PublicRequestController.php)::form | `@public` | Z05 | M + F |
| main | POST | `/request/uid-check` | [PublicRequestController](../../app/Http/Controller/PublicRequestController.php)::uidCheck | `@public` | Z05 | M + F |
| main | GET | `/robots.txt` | [PublicAssetController](../../app/Http/Controller/PublicAssetController.php)::robots | `@public` | Z06 | G + M + F |
| main | GET | `/signatur` | [SignatureContactController](../../app/Http/Controller/SignatureContactController.php)::showMounted | `@public` | Z06 | M + F |
| main | GET | `/signatur/*` | [SignatureContactController](../../app/Http/Controller/SignatureContactController.php)::showMounted | `@public` | Z06 | M + F |
| main | GET | `/signatur/logo` | [BrandAssetController](../../app/Http/Controller/BrandAssetController.php)::loginLogo | `@public` | Z06 | M + F |
| main | GET | `/signatur/robots.txt` | [SignatureContactController](../../app/Http/Controller/SignatureContactController.php)::robots | `@public` | Z06 | M + F |
| main | GET | `/storage/fonts/*` | [PublicAssetController](../../app/Http/Controller/PublicAssetController.php)::font | `@public` | Z06 | G + M + F |
| main | GET | `/tender/final-document` | [TenderController](../../app/Http/Controller/TenderController.php)::publicFinalDocument | `@public` | Z05 | M + F |
| main | GET | `/tender/final-documents` | [TenderController](../../app/Http/Controller/TenderController.php)::publicFinalDocuments | `@public` | Z05 | M + F |
| main | GET | `/tender/package` | [TenantTenderPublicLinkController](../../app/Http/Controller/TenantTenderPublicLinkController.php)::page | `@public` | Z05 | M + F |
| main | POST | `/tender/package-access` | [TenantTenderPublicLinkController](../../app/Http/Controller/TenantTenderPublicLinkController.php)::access | `@public` | Z05 | M + F |
| main | GET | `/tender/package-download` | [TenantTenderPublicLinkController](../../app/Http/Controller/TenantTenderPublicLinkController.php)::download | `@public` | Z05 | M + F |
| main | GET | `/tender/info-document` | [TenderController](../../app/Http/Controller/TenderController.php)::publicInfoDocument | `@public` | Z05 | M + F |
| main | GET | `/tender/request` | [TenderController](../../app/Http/Controller/TenderController.php)::publicRequest | `@public` | Z05 | M + F |
| main | POST | `/tender/request` | [TenderController](../../app/Http/Controller/TenderController.php)::publicRequest | `@public` | Z05 | M + F |
| main | GET | `/tender/request-attachment` | [TenderController](../../app/Http/Controller/TenderController.php)::publicRequestAttachment | `@public` | Z05 | M + F |
| main | GET | `/tender/request-document` | [TenderController](../../app/Http/Controller/TenderController.php)::publicRequestDocument | `@public` | Z05 | M + F |
| main | GET | `/webhooks/microsoft/lead-calendar` | [LeadCalendarIntegrationController](../../app/Http/Controller/LeadCalendarIntegrationController.php)::webhook | `@public` | Z07 | G + M |
| main | POST | `/webhooks/microsoft/lead-calendar` | [LeadCalendarIntegrationController](../../app/Http/Controller/LeadCalendarIntegrationController.php)::webhook | `@public` | Z07 | G + M |
| signature-contact | GET | `/` | [SignatureContactController](../../app/Http/Controller/SignatureContactController.php)::show | `@public` | Z06 | M + F |
| signature-contact | GET | `/*` | [SignatureContactController](../../app/Http/Controller/SignatureContactController.php)::show | `@public` | Z06 | M + F |
| signature-contact | GET | `/logo` | [BrandAssetController](../../app/Http/Controller/BrandAssetController.php)::loginLogo | `@public` | Z06 | M + F |
| signature-contact | GET | `/robots.txt` | [SignatureContactController](../../app/Http/Controller/SignatureContactController.php)::robots | `@public` | Z06 | M + F |

## Root-Fallbacks außerhalb von public

Zusätzlich zu den 80 unten erfassten PHP-Dateien unter `public/` existieren [index.php](../../index.php) und [admin/index.php](../../admin/index.php). Beide laden `public/index.php`; der Admin-Fallback normalisiert `/admin/index.php` auf `/admin`. Bei abweichendem Webroot müssen auch diese beiden Zugänge dieselbe Kontext- und Rechteprüfung durchlaufen (Z01/Z02). Insgesamt sind damit 82 physische PHP-Dateien an HTTP-Einstiegen einschließlich Bootstrapdateien und Wrappern erfasst.

## Physische PHP-Einstiegspunkte

Diese Dateien können wegen der `-f`/`-d`-Regeln in `public/.htaccess` direkt erreicht werden. Ihre Registrierung im Router allein beweist daher keine vollständige Abdeckung. Wrapper müssen den geprüften Kontext weiterreichen; Authentifizierungseinstiege erzeugen nur eine Identität, keine ungeprüfte Firmenfreigabe.

| Datei | Einordnung | Prüfvorgabe |
| --- | --- | --- |
| [public/admin/2fa/index.php](../../public/admin/2fa/index.php) | Separater Bootstrap/Auth-/Diagnosepfad | Z01/Z08; separate Zugriffskontrolle und Session prüfen; siehe A24. |
| [public/admin/_direct_bootstrap.php](../../public/admin/_direct_bootstrap.php) | Separater Bootstrap/Auth-/Diagnosepfad | Z01/Z08; separate Zugriffskontrolle und Session prüfen; siehe A24. |
| [public/admin/asset/index.php](../../public/admin/asset/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/bootstrap-test/index.php](../../public/admin/bootstrap-test/index.php) | Separater Bootstrap/Auth-/Diagnosepfad | Z01/Z08; separate Zugriffskontrolle und Session prüfen; siehe A24. |
| [public/admin/browser-test-access/index.php](../../public/admin/browser-test-access/index.php) | Separater Bootstrap/Auth-/Diagnosepfad | Z01/Z08; separate Zugriffskontrolle und Session prüfen; siehe A24. |
| [public/admin/customer-addresses/index.php](../../public/admin/customer-addresses/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/customer-addresses/search/index.php](../../public/admin/customer-addresses/search/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/customer-contacts/index.php](../../public/admin/customer-contacts/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/customers/edit/index.php](../../public/admin/customers/edit/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/customers/index.php](../../public/admin/customers/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/customers/search/index.php](../../public/admin/customers/search/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/customers/view/index.php](../../public/admin/customers/view/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/device-pairing/index.php](../../public/admin/device-pairing/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/device-verify/index.php](../../public/admin/device-verify/index.php) | Separater Bootstrap/Auth-/Diagnosepfad | Z01/Z08; separate Zugriffskontrolle und Session prüfen; siehe A24. |
| [public/admin/index.php](../../public/admin/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/login/index.php](../../public/admin/login/index.php) | Separater Bootstrap/Auth-/Diagnosepfad | Z01/Z08; separate Zugriffskontrolle und Session prüfen; siehe A24. |
| [public/admin/login/invite/index.php](../../public/admin/login/invite/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/login/password/index.php](../../public/admin/login/password/index.php) | Separater Bootstrap/Auth-/Diagnosepfad | Z01/Z08; separate Zugriffskontrolle und Session prüfen; siehe A24. |
| [public/admin/logout/index.php](../../public/admin/logout/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/networks/index.php](../../public/admin/networks/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/block-edit/index.php](../../public/admin/offers/block-edit/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/blocks/index.php](../../public/admin/offers/blocks/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/check/index.php](../../public/admin/offers/check/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/clear-blocks/index.php](../../public/admin/offers/clear-blocks/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/contact-search/index.php](../../public/admin/offers/contact-search/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/contacts/index.php](../../public/admin/offers/contacts/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/create/index.php](../../public/admin/offers/create/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/customer-contact/create/index.php](../../public/admin/offers/customer-contact/create/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/customer-search/index.php](../../public/admin/offers/customer-search/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/edit/index.php](../../public/admin/offers/edit/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/ensure-default-blocks/index.php](../../public/admin/offers/ensure-default-blocks/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/freight/index.php](../../public/admin/offers/freight/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/index.php](../../public/admin/offers/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/load-block/index.php](../../public/admin/offers/load-block/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/load-block-check/index.php](../../public/admin/offers/load-block-check/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/load-block-group/index.php](../../public/admin/offers/load-block-group/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/matrix-admin/index.php](../../public/admin/offers/matrix-admin/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/pdf/index.php](../../public/admin/offers/pdf/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/pdf-archives/index.php](../../public/admin/offers/pdf-archives/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/price-adjustments/index.php](../../public/admin/offers/price-adjustments/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/remove-block/index.php](../../public/admin/offers/remove-block/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/send-mail/index.php](../../public/admin/offers/send-mail/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/services/index.php](../../public/admin/offers/services/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/settings/index.php](../../public/admin/offers/settings/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/show/index.php](../../public/admin/offers/show/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/surcharges/index.php](../../public/admin/offers/surcharges/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/svs-insurance/index.php](../../public/admin/offers/svs-insurance/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/tariff-countries/index.php](../../public/admin/offers/tariff-countries/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/tariff-matrix/index.php](../../public/admin/offers/tariff-matrix/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/offers/tariffs/index.php](../../public/admin/offers/tariffs/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/profile/index.php](../../public/admin/profile/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/session-test/index.php](../../public/admin/session-test/index.php) | Separater Bootstrap/Auth-/Diagnosepfad | Z01/Z08; separate Zugriffskontrolle und Session prüfen; siehe A24. |
| [public/admin/settings/company-contact/index.php](../../public/admin/settings/company-contact/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/settings/contacts/index.php](../../public/admin/settings/contacts/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/settings/design/index.php](../../public/admin/settings/design/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/settings/design-system/index.php](../../public/admin/settings/design-system/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/settings/freight-costs/index.php](../../public/admin/settings/freight-costs/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/settings/index.php](../../public/admin/settings/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/settings/matrix-admin/index.php](../../public/admin/settings/matrix-admin/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/settings/package-sizes/index.php](../../public/admin/settings/package-sizes/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/settings/tariff-matrix/index.php](../../public/admin/settings/tariff-matrix/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/settings/tariffs/index.php](../../public/admin/settings/tariffs/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/settings/zone-models/index.php](../../public/admin/settings/zone-models/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/system/index.php](../../public/admin/system/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/users/edit/index.php](../../public/admin/users/edit/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/users/index.php](../../public/admin/users/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/admin/users/invite/index.php](../../public/admin/users/invite/index.php) | Weiterleitung/Frontcontroller-Wrapper | Z01/Z02; kanonischer Pfad und direkte URL mitprüfen. |
| [public/cron/address0-bmd-import/index.php](../../public/cron/address0-bmd-import/index.php) | Cron-/CLI-Wrapper | Z07; Schlüssel und Jobkontext, beide Aufrufarten prüfen. |
| [public/cron/contact-data-completion/index.php](../../public/cron/contact-data-completion/index.php) | Cron-/CLI-Wrapper | Z07; Schlüssel und Jobkontext, beide Aufrufarten prüfen. |
| [public/cron/customer-contact-address-book-sync/index.php](../../public/cron/customer-contact-address-book-sync/index.php) | Cron-/CLI-Wrapper | Z07; Schlüssel und Jobkontext, beide Aufrufarten prüfen. |
| [public/cron/lead-calendar-sync/index.php](../../public/cron/lead-calendar-sync/index.php) | Cron-/CLI-Wrapper | Z07; Schlüssel und Jobkontext, beide Aufrufarten prüfen. |
| [public/cron/lead-notifications/index.php](../../public/cron/lead-notifications/index.php) | Cron-/CLI-Wrapper | Z07; Schlüssel und Jobkontext, beide Aufrufarten prüfen. |
| [public/cron/monthly-vat-check/index.php](../../public/cron/monthly-vat-check/index.php) | Cron-/CLI-Wrapper | Z07; Schlüssel und Jobkontext, beide Aufrufarten prüfen. |
| [public/cron/mssql-address-jobs/index.php](../../public/cron/mssql-address-jobs/index.php) | Cron-/CLI-Wrapper | Z07; Schlüssel und Jobkontext, beide Aufrufarten prüfen. |
| [public/cron/newsletters-process/index.php](../../public/cron/newsletters-process/index.php) | Cron-/CLI-Wrapper | Z07; Schlüssel und Jobkontext, beide Aufrufarten prüfen. |
| [public/cron/sales-reminders/index.php](../../public/cron/sales-reminders/index.php) | Cron-/CLI-Wrapper | Z07; Schlüssel und Jobkontext, beide Aufrufarten prüfen. |
| [public/cron/shippingnet-companies/index.php](../../public/cron/shippingnet-companies/index.php) | Cron-/CLI-Wrapper | Z07; Schlüssel und Jobkontext, beide Aufrufarten prüfen. |
| [public/cron/shippingnet-companies-worker/index.php](../../public/cron/shippingnet-companies-worker/index.php) | Cron-/CLI-Wrapper | Z07; Schlüssel und Jobkontext, beide Aufrufarten prüfen. |
| [public/index.php](../../public/index.php) | Technischer Frontcontroller | Z01/Z02; Kontext vor fachlicher Verarbeitung. |
| [public/signatur/index.php](../../public/signatur/index.php) | Separater Kontakttool-Bootstrap | Z06; eigene Oberfläche, Firmenprofil und öffentliche Projektion. |
| [tools/process-tenant-offer-approval-notifications.php](../../tools/process-tenant-offer-approval-notifications.php) | Reiner CLI-Worker | Z07; nur `pending`, Mandanten-/Objekt-/Präferenzprüfung vor Transport, keine automatische Wiederholung unklarer Ausgänge. |
| [tools/process-tenant-offer-sent-notifications.php](../../tools/process-tenant-offer-sent-notifications.php) | Reiner CLI-Worker | Z07; nur `pending`, aktuelle Außendienstzuordnung, Mandantenmitgliedschaft, Angebotsleserecht und persönliche Präferenz vor Mandantentransport; keine automatische Wiederholung unklarer Ausgänge. |
## Sichere Angebots-Kundenlinks, 28.09.2026

- Intern: `GET/POST /system/offers/send-link-mail` über `TenantOfferPublicLinkController`, bestehendes Routerrecht `offers.mail`, wirksames Recht `action.offers.link.send`, aktiver Arbeitsmandant und Angebotsobjektprüfung. Anlage und Widerruf verwenden CSRF, signierten Arbeitsbereich, Angebotsfingerabdruck und wiederholungsfeste Anfragekennungen.
- Extern: `GET /angebot?link=<id>#token=<secret>` gibt das Fragment nicht an den Server weiter. Das Frontend tauscht es über `POST /angebot/access` gegen eine 30 Minuten gültige Sitzung. `GET /angebot/download?link=<id>` akzeptiert nur diese Sitzung und prüft Domain, aktiven Mandanten/Arbeitsbereich, Ablauf, Widerruf, unveränderlichen Archivbeleg, Dateipfad, Größe und SHA-256 erneut.
- Der Linkinhalt ist eine geschützte Kopie genau des freigegebenen PDF-Archivstands. Empfänger stammen ausschließlich aus aktiven Ansprechpartnern des Angebotskunden. Fremde Kontakte, Mandanten und Domains werden abgewiesen.
- Versand: `POST /system/offers/send-link-mail/deliver` ist ausschließlich unmittelbar nach der einmaligen Tokenanzeige möglich. Der Dienst verwendet die Mailkonfiguration des aktiven Mandanten und speichert vor dem Transport einen Einmalversuch. Token und Nachrichtentext werden nicht persistiert. `POST …/reconcile` klärt ungewisse Ergebnisse mit `offers.delivery.reconcile`, Pflichtgrund und Audit; ein automatischer Wiederholungsversand findet nicht statt.
- Das Token wird nur einmal angezeigt und ausschließlich gehasht gespeichert. Zugriffsnachweise enthalten Zeitpunkt, Ereignis und ein HMAC-basiertes Clientmerkmal, keine IP-Adresse, Browserkennung oder Token im Klartext.
- Der frühere Pilot mit `offers.public_access_token` bleibt getrennt und wird weder übernommen noch automatisch reaktiviert. Kundenrückmeldungen und Kontaktfotos bleiben im Mandantenmodus gesperrt.
