# Angebotsportal: Ansprechpartnerbilder

Stand 06.10.2026: isoliert implementiert, native MariaDB- und HTTP-Prüfung erfolgreich, für Nutzerupload bereitgestellt. Kein Agent-Upload, keine produktive Aktivierung oder vollständige Portalabnahme.

## Erhaltener Ablauf und Mandantengrenze

Der bestehende Pfad `/angebot/contact-photo?token=…&id=…` bleibt bestehen. `PublicOfferAssetService` verwendet weiterhin `OfferContactAssignmentService::visibleContactByRole()` für die tatsächlich dargestellten Innendienst-/Kundenbetreuerkontakte. Reihenfolge, Aktivitätsprüfung und `show_on_pdf`-/`show_on_offer`-Verhalten bleiben erhalten. Weitere zugeordnete Kontakte, Disponenten oder beliebige Kontakt-IDs sind dadurch nicht öffentlich sichtbar. Bilddatei und MIME-Zuordnung bleiben unverändert; keine View-, CSS-, JavaScript- oder Layoutänderung.

Im bereits vorhandenen lokalen Mandantenpilot ersetzt eine konkrete Zugriffsprüfung die pauschale Bildsperre: `TenantPublicOfferAccess::find()` prüft die ausdrücklich registrierte und aktivierte alte Tokenbindung, Wenzel, Domain, Mandantenaktivität, Arbeitsbereich, Angebotsbezug, Tokenrotation und Papierkorb. Zusätzlich muss `TenantOfferAccess::contact()` den internen Kontakt für diesen Mandanten freigeben. Gemeinsame Unternehmen bleiben gemeinsam. Eine eventuell vorhandene Benutzer-/Sysadmin-Sitzung erweitert die öffentliche Tokenberechtigung nicht.

Die gesamte Bildberechtigung wird in einer eigenen, rein lesenden Repeatable-Read-Transaktion geprüft. Bestehende Fremdtransaktionen werden nicht übernommen oder beendet. Fehlende Kontaktfreigaben, ungültige oder strukturierte Parameter, fremde IDs und nicht verfügbare Bilddateien ergeben eine leere 404-Antwort. Die vorhandene realpath-Prüfung beschränkt Bilder weiterhin auf `storage/contacts/`, einschließlich Symlinkprüfung. Im Mandantenpfad gelten `no-store`, `no-referrer` und `noindex`; der bisherige Cache-Header außerhalb des Piloten bleibt erhalten.

## Nachweise

- Native MariaDB: `tests/tenant_public_offer_photos_mariadb_test.php` einschließlich bestehender öffentlicher Linkprüfung erfolgreich. Ausschließlich zufällig benannte synthetische Testdatenbank auf markierter lokaler Socket-Instanz; kein Produktivzugang, keine echten Nachrichten oder Angebotsänderungen.
- Neuer HTTP-Test startet kurz einen lokalen Server und ruft den tatsächlichen `PublicOfferAssetController::contactPhoto()` auf. Erfolgsfall prüft Bildbytes, MIME und Header; Negativfälle prüfen manipulierte Parameter, fremde Kontakte/Domain und Widerruf. Der Test ersetzt nur den Datenbank-Bootstrap; er ist keine vollständige Router-/Produktivabnahme.
- Positive und negative Serviceaufrufe verändern weder Daten noch Tabellen. Sichtbarkeit, Kontaktfreigabe, Kontoaktivität des Kontakts, Link-/Mandanten-/Arbeitsbereichssperre, Papierkorb, Rotation, gemeinsam genutzter Kunde, Fremdtransaktion, fehlende Tabelle, fehlende Datei und Pfadausbruch geprüft. Eine mandantenübergreifende Änderung des Angebots wird zusätzlich durch den bestehenden Fremdschlüssel verhindert.
- Bestehende Regressionen `portal_assets_notification_service_test.php` und `public_offer_assets_new_structure_test.php` erfolgreich. Sieben geänderte/neue PHP-Dateien syntaxgeprüft. Der SQLite-Altprüflauf enthält die bekannte abgefangene SHOW-Schemawarnung; die neue Mandantenprüfung läuft nativ auf MariaDB.
- Drei tatsächliche Serverdateien vor Umsetzung lesend vollständig abgeglichen: `PublicOfferAssetService.php`, `PublicOfferAssetController.php`, `OfferContactAssignmentService.php`; alle hashgleich zur Ausgangsbasis. Codeeditor jeweils ohne Speichern verlassen.
- Evidenz: `/private/tmp/weconnect-offer-portal-qw2_p35a/evidence/`. Keine Desktop-/Mobil- oder produktive Portalabnahme behauptet. Es wurde kein operatives Kundenportal geöffnet und kein Testklick mit Status-/Downloadfolgen ausgeführt.

## Upload und Betrieb

Zwei Laufzeitdateien in dieser Reihenfolge:

1. `app/Services/PublicOfferAssetService.php`
2. `app/Http/Controller/PublicOfferAssetController.php`

Beide liegen an ihren normalen Projektpfaden. Kumulatives Manifest: `_manual/angebotsversand-backend-upload.json` (49 Laufzeitdateien einschließlich bisheriger Pakete). Der Nutzer lädt hoch; das aktuelle Delta sind nur diese zwei Dateien. Keine SQL-Migration, keine neue Einstellung und keine Aktivierung. `OfferReadMode` bleibt unverändert auf lokalen Pilotbetrieb beschränkt; vorhandene Betriebsfreigaben nicht umstellen. Tests/Support-Router sind lokale Prüfmittel und keine öffentlichen Servertools. Vor Rücknahme nur diese Dateien gegen den dann aktuellen Stand vergleichen; keine Datenbank zurückspielen.

## Noch offen – OP-009

Nur der Bildzugriff ist in diesem Paket geschlossen. Download alter Tokenlinks samt bestehender Status-/Protokoll-/Erinnerungsfolgen, Kundenrückmeldungen samt Annahmearchiv und Benachrichtigungen, Portalvariablen sowie vollständige Bestandsansicht bleiben offen. Die reduzierte Pilotansicht wurde nicht als Ersatz freigegeben. Danach folgt der Anschluss des vollständigen bestehenden Versandformulars und die autorisierte Zielsystemabnahme. Priorität des Nutzers: Angebote vor anderen Bereichen.
