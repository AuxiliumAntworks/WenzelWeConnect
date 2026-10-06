# Angebotsversand: vorhandene Portal-Linkvariablen

Stand 06.10.2026: lokal implementiert und geprüft, für den Nutzerupload bereitgestellt. Kein HTTP-Formularanschluss, keine produktive Aktivierung oder Abnahme. Bestehende Views, Assets, Mailrenderer und der bisherige Produktivversand bleiben unverändert.

## Umfang und Rechte

`TenantOfferMailPortalContext::within(PDO, actor, tenant, offer, action, callback)` ist ein ausdrücklicher Kontext für die Vorbereitung von Portal-Linkvariablen. Zulässige Versandaktionen: `pdf.send`, `link.send`, `internal.send`. Die Auflösung prüft beim jeweiligen Lesen sowohl diese Aktion als auch `customer_link.open` am konkreten Angebot über den gemeinsamen `TenantOfferAccess`. Aktiver globaler Sysadmin wird durch die gemeinsame Live-Prüfung berücksichtigt; Kontosperren und Rollenentzug bleiben wirksam. Empfänger, Vorlagenbenutzer und Browserbenutzer werden nicht als Akteur übernommen.

Der Kontext gehört genau einer PDO-Verbindung und einem Angebot/Mandanten. Verschachtelte Aufrufe und Fehler stellen den vorherigen Kontext wieder her. Die URL-Auflösung besitzt einen kurzen, nur lesenden Datenbankstand und lehnt einen bereits laufenden Aufrufer-Datenbankstand ab; keine dauerhafte Rechte- oder Tokenzwischenspeicherung. Das ist eine Vorschauprüfung, keine Versandfreigabe: beim späteren Versand Rechte, Inhalt und Link erneut prüfen.

Nur das aktuelle, aktive 48-stellige Angebotstoken mit passender aktiver Registrierung in `tenant_offer_public_links` wird über `TenantPublicOfferAccess` aufgelöst. Keine Tokenanlage, Reaktivierung, Registrierung, Schemaänderung oder Änderung am Angebot. Fehlende/inaktive/rotierte Links ergeben eine leere Portalvariable. Fehlende Rechte oder widersprüchliche Angebotsbezüge werden ausdrücklich abgewiesen. Die getrennten Dokumentenlinks (`?link=`, 64-stellig) werden nicht als Portal-Link verwendet.

Die URL wird aus dem Angebots-/Mandantenkontext erzeugt; im lokalen Pilot führt sie ausschließlich zu `127.0.0.1:8088`. HTTP-Host und APP_URL sind keine Freigabequelle. Produktiver Mandantenmodus bleibt durch den unveränderten `OfferReadMode` abgeschaltet.

`OfferMailTemplateDataService` verwendet den ausdrücklichen Kontext, falls vorhanden. Ohne Kontext läuft die bisherige Auflösung einschließlich globaler Token-Sperre im Mandantenpilot unverändert weiter. Die zwölf Varianten von `offer.portal_url`, `offer_portal_url`, `offer.admin_url`, `offer_admin_url`, `offer.url`, `offer_url` mit einfachen/doppelten Klammern bleiben erhalten. Bei fehlendem Portal-Link behalten allgemeine Angebotsvariablen ihren bisherigen internen Fallback; Adminvariablen bleiben intern.

**Integrationsgrenze:** Den Kontext künftig nur im ausdrücklich für Portal-Linkoffenlegung vorgesehenen Vorbereitungspfad verwenden. Nicht pauschal alle PDF-Mails oder Hintergrundbenachrichtigungen damit umschließen: Mails ohne Portal-Link erhalten durch diese Ergänzung kein zusätzliches Rechtserfordernis. Die konkrete Nutzung im bestehenden Formular samt Vorlageninhalt und Versandprüfung ist noch offen (OP-008/OP-009).

## Nachweis

- `tests/tenant_offer_mail_portal_context_mariadb_test.php`: native, markergeschützte MariaDB 10.11 mit synthetischen Daten, einschließlich bestehender vollständiger Angebotsworkflow-Regression. Versandrechte, zusätzliche Linkberechtigung, Angebots-/Mandantengrenzen, Sysadmin ohne Mitgliedschaft, Kontosperre, Rollenentzug, aktuelle Registrierung, Tokenrotation, abgeschaltete Bereiche, verschachtelte Kontexte und unveränderte Angebots-/Linkdaten geprüft.
- Tatsächliche gemeinsame Variablenauflösung: zwölf URL-Aliasse, interne Fallbacks, Text-/HTML-/Editor-Vorlagen und verschachtelte Signaturauflösung. Drei HTML-Ausgaben sind bytegleich zum unveränderten Renderer mit derselben autorisierten Variablenbelegung; übrige Variablen unverändert.
- `tests/mail_template_services_test.php` erfolgreich; fünf PHP-Dateien syntaxgeprüft. Kein tatsächlicher Mailversand; vorhandene Workflowtests verwenden ausschließlich Testtransporte.
- `OfferMailTemplateDataService.php` und `OfferPortalTokenService.php` produktiv vollständig lesend mit dem Ausgangsstand abgeglichen; geänderten Bestandsdienst unmittelbar vor Bereitstellung erneut unverändert gelesen. Kein Speichern im Servereditor.
- Keine neue visuelle Desktop-/Mobil- oder produktive Fachabnahme behauptet. Darstellungscode ist unverändert; Formularanschluss und Zielsystemabnahme stehen aus.

Arbeitskopie und Prüflogs: `/private/tmp/weconnect-linkvars-yh5e9so5`, Nachweise unter `evidence/`.

## Offene Vorlagenprüfung vor Aktivierung

Der vorhandene lokale `editorjs_clean_inline_html()` entfernt `<a>`-Elemente samt Linkziel innerhalb von Editor-JSON und erhält nur deren Text. Das tritt im unveränderten Renderer und mit dem neuen Adapter gleich auf. Als Text eingesetzte URL-Variablen sowie HTML-Vorlagen werden aufgelöst. **Nicht als produktiver Fehler einer konkreten gespeicherten Vorlage nachgewiesen:** tatsächliche aktive Angebots-/Signaturvorlagen und die gesamte abschließende Mailaufbereitung lesend abgleichen. Betroffene eingebettete Links müssen vor Formularumschaltung geklärt und im bestehenden gemeinsamen Buttonstil nachgewiesen werden. Kein pauschaler Umbau des globalen Editors in diesem Paket.

## Upload und Rückweg

Nutzer lädt die Dateien aus dem normalen Projektordner hoch. Delta in dieser Reihenfolge:

1. `app/Tenancy/TenantOfferMailPortalContext.php` (neu)
2. `app/Services/OfferMailTemplateDataService.php` (bestehend)

Abhängigkeiten: bisheriges kumulatives Angebotsbackend-Paket; vollständiger Umfang und SHA-256 in `_manual/angebotsversand-backend-upload.json`. Tests und Dokumentation dienen dem Nachweis und benötigen keinen Laufzeitupload. Keine neue Migration, Einstellung oder Aktivierung. Den Pilot nicht aktivieren. Bestehende Formulare rufen den neuen Kontext noch nicht auf.

Vor Ersetzen den aktuellen Serverdienst sichern, Dateien vollständig austauschen. Rückweg: ausschließlich den gesicherten `OfferMailTemplateDataService.php` wiederherstellen; die unbenutzte neue Klasse darf liegen bleiben. Keine Datenbank, historischen PDFs, Links oder zwischenzeitlichen Betriebsdaten zurückspielen.
