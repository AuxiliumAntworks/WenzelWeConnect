# Fest codierte Mandantenbezüge – Inventar

Stand 02.11.2026. Grundlage ist eine automatische Suche im Code von Commit `cc1759be` nach den Kürzeln `'wenzel'`, `'globalmind'` und `'wecombi'` sowie nach der Domain `global-mind.at` unter `app/` und `public/`. Die Designsystem-Musterseite ist ausgenommen.

Nutzerentscheidung 02.11.2026: Jede Stelle wird in dem Paket verallgemeinert, dessen Bereich sie betrifft. Ein Fachbereich wird erst freigeschaltet, wenn seine Stellen erledigt sind.

**Bedeutung der Paketspalte:**
- Die Zuordnung ist **vorläufig** und aus dem Dateinamen abgeleitet. Sie wird bei der Bearbeitung je Stelle geprüft.
- A = Domain, Arbeitsbereich und Login; B = Kunden; C = Angebote; D = Ausschreibungen.
- „offen“ = außerhalb der drei beauftragten Bereiche (Leads, Mail, Newsletter, Design). Diese Stellen werden gesondert abgestimmt.
- Nicht jede Stelle ist ein Fehler: Platzhaltertexte wie in `registry.php` oder Daten-Übernahmewerkzeuge für den Bestandsmandanten werden bei der Bearbeitung einzeln bewertet.

| Datei | Zeilen | Paket (vorläufig) |
| --- | --- | --- |
| `app/Services/LoginBranding.php` | 18, 30 | A |
| `app/Tenancy/TenantDomain.php` | 10, 11, 12, 28, 43 | A |
| `app/Views/tenancy/workspace-switch.php` | 5 | A |
| `app/Services/CustomerPortalPresentationService.php` | 26 | B |
| `app/Tenancy/TenantAddressMapPdfContext.php` | 36 | B |
| `app/Tenancy/TenantCompanyContacts.php` | 37 | B |
| `app/Tenancy/TenantContactScope.php` | 61 | B |
| `app/Tenancy/TenantCustomerDefaults.php` | 21 | B |
| `app/Tenancy/TenantCustomerPaymentTerms.php` | 25 | B |
| `app/Http/Controller/OfferSettingsController.php` | 92 | C |
| `app/Services/OfferBlockEditorRegistry.php` | 100 | C |
| `app/Services/OfferSalesOrderMailService.php` | 62 | C |
| `app/Services/OfferTextVariableService.php` | 127 | C |
| `app/Tenancy/OfferTenantOwnershipService.php` | 31 | C |
| `app/Tenancy/TenantCooperationIntroSettings.php` | 39, 128, 145 | C |
| `app/Tenancy/TenantCooperationNumberRangePreparation.php` | 76 | C |
| `app/Tenancy/TenantNumberRangeBootstrap.php` | 20, 26 | C |
| `app/Tenancy/TenantOfferActorBootstrap.php` | 19, 25 | C |
| `app/Tenancy/TenantOfferCooperationPage.php` | 57 | C |
| `app/Tenancy/TenantOfferCooperationPdf.php` | 28 | C |
| `app/Tenancy/TenantOfferCustomerNotification.php` | 41 | C |
| `app/Tenancy/TenantOfferMailSignatures.php` | 28 | C |
| `app/Tenancy/TenantOfferNumberingSettings.php` | 25, 27 | C |
| `app/Tenancy/TenantOfferPdfContactPresentation.php` | 41 | C |
| `app/Tenancy/TenantOfferPdfContactVariables.php` | 27 | C |
| `app/Tenancy/TenantOfferPdfListIcon.php` | 45 | C |
| `app/Tenancy/TenantOfferPdfPreparation.php` | 60, 80 | C |
| `app/Tenancy/TenantOfferPdfRichText.php` | 49 | C |
| `app/Tenancy/TenantOfferPdfSettings.php` | 30, 35, 36, 37, 39 | C |
| `app/Tenancy/TenantOfferPersonalSender.php` | 74 | C |
| `app/Tenancy/TenantOfferResourceOwnership.php` | 19, 25 | C |
| `app/Tenancy/TenantOfferRoleStandardPreview.php` | 41 | C |
| `app/Tenancy/TenantOfferUserCopy.php` | 110 | C |
| `app/Tenancy/TenantPublicOfferAccess.php` | 24, 28 | C |
| `app/Tenancy/TenantWarehouseCatalogSettings.php` | 55 | C |
| `app/Tenancy/TenantTenderActivation.php` | 20, 112 | D |
| `app/Tenancy/TenantTenderHistoricalAssignment.php` | 42, 49 | D |
| `app/Tenancy/TenantTenderMailActivation.php` | 19, 63 | D |
| `app/Tenancy/TenantTenderPermissionCatalogInstaller.php` | 19, 26 | D |
| `app/Tenancy/TenantTenderRoleStandardInstaller.php` | 19, 28 | D |
| `app/Tenancy/TenantTenderUserRoleAssignment.php` | 27, 105 | D |
| `app/Services/AuthenticityService.php` | 25 | offen |
| `app/Services/FreightConverterAccess.php` | 20 | offen |
| `app/Services/LeadCalendarLabels.php` | 16 | offen |
| `app/Services/LeadCalendarSchemaService.php` | 86 | offen |
| `app/Services/LeadTenantCalendarProvisionService.php` | 95, 96 | offen |
| `app/Services/TenantMailTemplateActivation.php` | 15 | offen |
| `app/Services/TenantMailTemplateStore.php` | 46 | offen |
| `app/Tenancy/LeadTenantOwnership.php` | 19 | offen |
| `app/Tenancy/NewsletterTenantScope.php` | 29, 30 | offen |
| `app/Tenancy/TenantDesignParameterImport.php` | 16, 61, 62, 82, 84, 98, 103 | offen |
| `app/Tenancy/TenantMailReleaseAdministration.php` | 24 | offen |
| `app/Tenancy/TenantNewsletterSchema.php` | 23, 30, 31, 46 | offen |
| `app/Tenancy/TenantPrimaryMailImport.php` | 18, 56 | offen |
| `app/Views/tenancy/registry.php` | 38 | offen |

Summe: 55 Dateien.
