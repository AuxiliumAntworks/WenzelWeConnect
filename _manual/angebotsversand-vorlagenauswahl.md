# Angebotsversand: mandantenbezogene Vorlagenauswahl

Stand 06.10.2026: neues Backend-Teilpaket für den Nutzerupload. Keine HTTP-Umschaltung, Aktivierung, Echtmail oder produktive Fachabnahme. Bestehende Formulare, Beschriftungen, Gestaltung und Versandabläufe unverändert.

## Produktiver Bestand

Die aktive Wenzel-Seite `/system/settings/mail-templates?tenant=1` wurde frisch und ausschließlich lesend geöffnet. Betreff und Nachricht für PDF-, Link- und interne Mail wurden erfasst. PDF: kein Portal-Link; Link-Mail: `{offer.portal_url}` als Textvariable im Editorabsatz; interne Mail: `{offer.admin_url}`. Alle drei Fußzeilenauswahlen zeigen „Standard“. Die sechs Betreff-/Nachrichtentexte sind ohne Kunden-, Zugangsdaten oder Tokens als Testfixture `tests/support/offer_mail_active_templates.json` enthalten.

`OfferMailPageService.php`, `OfferMailTemplateService.php`, `MailDeliveryService.php` und `MailSignatureService.php` wurden vollständig aus dem produktiven Plesk-Editor gelesen und mit dem lokalen Ausgangsstand verglichen: identisch. Kein Speichern im Servereditor. Der aktive allgemeine Signaturinhalt enthält dagegen einen eingebetteten Link; dessen Enddarstellung samt Fußzeile und Transport ist noch offen. Die Einschränkung des bisherigen Editor-JSON-Renderers betrifft die erfasste Portal-Textvariable nicht. Damit ist keine vollständige Signatur-/HTML-Abnahme behauptet.

## Neuer Baustein

`TenantOfferMailTemplates::data(actor, tenant, offerId, mailMode)` liefert ausschließlich `subjectTemplate`, `bodyTemplate`, `portalVariablesRequired` und `portalUrl` für die spätere serverseitige Formularvorbereitung. Modi: `pdf`, `link`, `internal`. Kein Rendering und kein Aufruf des vollständigen Variablenresolvers.

- Frischer nur lesender Datenbankstand; vorhandene Aufrufertransaktionen werden abgewiesen. Akteur, Angebot, Mandant und jeweiliges Versandrecht über den gemeinsamen `TenantOfferAccess` prüfen.
- Vorlagen über den gemeinsamen `TenantMailTemplateStore` mit ausdrücklichem Mandanten lesen. Inhalt, Editor-JSON und bestehende Rückfalltexte bleiben erhalten. Eigene Vorlagen und ausdrücklich gemeinsame Basiswerte behalten ihre bisherigen Regeln. Vor Aktivierung stehen die globalen Bestandsvorlagen ausschließlich ihrem hinterlegten Eigentümer zur Verfügung.
- Genau die bestehende Textkonvertierung des Formulars auf Betreff und Nachricht anwenden, um die acht Portal-/allgemeinen URL-Aliasse mit einfachen oder doppelten Klammern zu erkennen. Nur dann das zusätzliche `customer_link.open` prüfen. Die vier internen Admin-URL-Aliasse lösen diese Zusatzprüfung nicht aus.
- Portal-URL ausschließlich über den bereits geprüften `TenantOfferMailPortalContext`: aktuelle Registrierung, Live-Rechte, Sysadmin-Regel, Tokenwiderruf und technische Freigaben. Keine Tokenanlage oder Wiederaktivierung. `null` heißt: keine Portalvariable erforderlich; `''` heißt: benötigt, aber derzeit kein verwendbarer Link.
- Ein äußerer Vorlagen- oder Portal-Kontext ersetzt weder Akteur noch Mandant. Nach Fehlern Kontexte wiederherstellen. Produktiver Mandantenmodus bleibt durch `OfferReadMode` ausgeschaltet.

Der Baustein liefert keine Versandfreigabe. Nach Formularbearbeitung müssen der tatsächlich zu sendende Inhalt, Rechte, Link und fachliche Bedingungen erneut geprüft werden. Bereits ausgeschriebene URLs im bearbeiteten Nachrichtentext sind durch die Prüfung der ursprünglichen Vorlage allein nicht abgedeckt.

## Offener Anschluss – OP-008/OP-009

Bei der Untersuchung der vollständigen Variablenauflösung wurden vorhandene Schreibpfade festgestellt: `UserSignatureService::values()` ruft eine Schemaanlage auf; `OfferSignatureService::effectiveUserPlain()` kann eine Spalte ergänzen; die Innendienst-/Signaturauflösung kann über `ensureAuthorProcessor()` einen Kontakt samt Audit nachtragen. Auch nicht verwendete Signaturvariablen werden derzeit berechnet. Diese Pfade wurden in diesem Paket nicht geändert und werden vom neuen Baustein nicht aufgerufen.

**Abschlusskriterium vor Formularanschluss:** rein lesende Signatur-/Kontaktauflösung mit demselben sichtbaren Ergebnis, inklusive fehlender expliziter Innendienstzuordnung, persönlichen Signaturwerten und aktuellem Akteur nachweisen; keine unerlaubte Nachtragung beim Vorschauzugriff. Bestehende fachlich beabsichtigte Schreibwege getrennt erhalten. Anschließend Vorlagenauflösung, Signatur, Standardfußzeile und endgültige HTML-/Buttondarstellung bis zum Testtransport gegen den Bestand vergleichen. Erst danach vorhandenes Formular anbinden und Desktop/Mobil sowie Bearbeiten/Speichern/Versand lokal vollständig prüfen. Produktive Endabnahme gesondert.

## Nachweise

`tests/tenant_offer_mail_templates_mariadb_test.php` läuft auf einer eigenen MariaDB 10.11, ausschließlich Socket, Events aus, markierter Datenspeicher, synthetische Wegwerfdatenbank. Enthält bestehende Angebotsworkflow- und Portalvariablenregression sowie neue Vorlagenfälle:

- sechs aktive Texte bytegleich erhalten;
- acht öffentliche URL-Aliasse jeweils in Betreff/Nachricht und Text/Editor-JSON; vier interne Aliasse;
- PDF/interne Mail ohne Linkrecht weiterhin lesbar, Linkvorlagen ohne Zusatzrecht abgewiesen;
- jeweiliges Versandrecht, Mandanten-/Objektgrenze, Mitgliedschaft und Kontosperre;
- Sysadmin ohne Mitgliedschaft, Rollenentzug, expliziter Fremdmandant trotz äußerem Wenzel-Kontext;
- eigene/neutrale Vorlagen und Bestandsabgrenzung vor Aktivierung;
- widerrufene/fehlende Tokens ohne Wiederanlage;
- vollständiger Vergleich aller Tabelleninhalte und Tabellendefinitionen vor/nach Vorlagenvorbereitung;
- Transaktionsgrenze, Kontextbereinigung und unverändert gesperrter produktiver Modus.

Zusätzlich `tests/mail_template_services_test.php` und vier PHP-Syntaxprüfungen. Keine geänderten Views/Assets/PDFs; deshalb keine neue visuelle Abnahme behauptet. Nachweise: `/private/tmp/weconnect-mailform-sizdzjxl/evidence/`.

## Übergabe und Rückweg

Einzige neue Laufzeitdatei dieses Deltas: `app/Tenancy/TenantOfferMailTemplates.php`. Abhängigkeiten im kumulativen `_manual/angebotsversand-backend-upload.json` beachten. Der Nutzer startet den Upload. Keine Migration, neue Einstellung oder Aktivierung erforderlich oder freigegeben. Tests/Fixture/Dokumentation gehören zum Projektnachweis, nicht zum Laufzeitupload.

Bestehende Routen rufen den Baustein noch nicht auf. Rückweg: die unbenutzte neue Klasse nicht ausliefern beziehungsweise entfernen; keine bestehenden Laufzeitdateien oder Betriebsdaten zurückspielen. Bereitstellung im Projektordner ist kein Nachweis für einen erfolgten Upload.
