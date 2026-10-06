# Angebote: HTML-Mailvorbereitung mit Signatur und Fußzeile

Stand 06.10.2026: lokal mit synthetischen Daten geprüft und für den Nutzerupload bereitgestellt. Kein HTTP-Formular angeschlossen, keine Einstellung aktiviert, keine echte Nachricht gesendet.

## Umfang

`TenantOfferMailHtml::data(actor, tenant, offerId, mode)` erzeugt die vollständige HTML-Ausgabe der bestehenden Formularvorgaben für PDF-, Link- und internen Versand. Sie verwendet dieselbe frische, autorisierte Lesetransaktion wie `TenantOfferMailPreparation`. Rückgabe: Betreff, vollständiger Body, HTML-Kennzeichen und Kennzeichen für Portalvariablen in der allgemeinen Signatur. Keine Empfängerauswahl, Versandberechtigung für einen späteren Zeitpunkt oder Transportaktion wird daraus abgeleitet.

Reihenfolge wie im gelesenen produktiven `OfferMailRequestService` und `MailDeliveryService`: aufgelöste Klartextvorgabe des Formulars → bestehender HTML-Renderer → allgemeine Signatur → Versandkennzeichnung → gewählte Fußzeile → bestehender System-Mailrahmen. Leere/deaktivierte Signaturen, Logo-Priorität/-Maße, Vermeidung eines doppelten inline Firmenlogos, vorhandene Signaturmarkierung, ausgeschalteter Rahmen und Fußzeilenwahl behalten ihre bestehende Bedeutung. HTML und Editor-Signaturen verwenden die bestehenden Formatierer.

`MailSignatureService::render` und `append` stellen die bisherige Signaturdarstellung ohne erneute Datenbeschaffung bereit. Auch der Bestandsdienst verwendet diese identische Formatierung. Der neue Mandantenpfad nutzt die zuvor lesend erfassten Signatur-/Firmenvariablen; keine automatische Kontaktzuordnung oder Schemaanlage.

Ein tatsächlich gerenderter Portalplatzhalter in der Signatur benötigt zusätzlich zum jeweiligen Versandrecht `customer_link.open`, einschließlich einfacher/doppelter Punkt-/Unterstrich-Aliasse in HTML-Linkattributen. Die Prüfung nur über Klartext wäre unzureichend, weil dabei Linkziele entfallen können. Eine deaktivierte Signatur verlangt dieses Zusatzrecht nicht. Bestehende öffentliche Links werden ausschließlich gelesen; keine Tokenanlage. Der Bestandsrenderer für Editor-Inhalte bleibt unverändert.

Vor Aktivierung der mandantenbezogenen Mailgestaltung kann nur deren bestehender Eigentümer die globalen Gestaltungseinstellungen verwenden. Andere Mandanten benötigen die aktive vorhandene Mailkonfiguration. Firmen-/Signatur-/Fußzeilentexte werden im ausdrücklichen Mandantenkontext gelesen, nicht aus dem aktuellen Browserarbeitsbereich. Dieser Dienst aktiviert keine Konfiguration.

## Nachweise

Zwölf produktive Dateien vollständig lesend in Plesk gesichert und identisch zur Ausgangsbasis verglichen: acht Maildienste (`MailSignatureService`, `OfferMailTemplateService`, `OfferMailRequestService`, `MailDeliveryService`, `SystemMailTemplateService`, `MailFooterService`, `MailBadgeService`, `MailStyleService`), drei Renderer (`MailSignatureRenderer`, `SystemMailRenderer`, `MailFooterRenderer`) und `TenantOfferMailPreparation`. Beim erneuten Abgleich war eine parallele Erweiterung der Signaturvorschau bereits produktiv: optionale ungespeicherte Werte in `MailSignatureService` und Schriftgröße in `MailStyleService`. Diese Änderungen wurden erhalten, in die isolierte Kopie übernommen und mit den 39 Gesamtmailvergleichen sowie dem eigenen Vorschautest erneut geprüft. Die beiden geänderten Bestandsdateien vor Übergabe nochmals gegen diese aktuelle Basis verglichen. Kein Speichern im Servereditor.

`tests/tenant_offer_mail_html_mariadb_test.php` umfasst die bisherige Angebots-/Portal-/Vorlagen-/Signatur-/Klartextprüfung und 39 bytegleiche Gesamtmailvergleiche mit den gelesenen Bestandsdiensten. Sieben Signaturvarianten × drei Versandarten sowie drei Fußzeilenwahlen × zwei Rahmenzustände × drei Versandarten. Der echte `MailDeliveryService` übergibt die Referenz ausschließlich an einen Adapter im Arbeitsspeicher; kein SMTP/Graph/php-mail. Tabellen und Schemata vor/nach neuer HTML-Vorbereitung verglichen; zusätzliche Signatur-Linkrechte, deaktivierte Signatur, fremder Datensatz, Kontoentzug, Sysadmin ohne Mitgliedschaft und eigener zweiter Mandant geprüft. Die bestehende Mailvorlagenprüfung, die funktionale Signaturvorschau-Regressionsprüfung und acht PHP-Syntaxprüfungen bestanden.

Eine vollständige synthetische Vergleichsmail mit langer Überschrift, Mehrfachansprache, zwei Logos, Signaturlink und Fußzeile wurde im Browser visuell geprüft: Desktop 1800 × 802 sowie Mobil 390 × 844. Die Vorher-/Nachher-PNGs sind jeweils identisch; Mobilbreite/Scrollbreite jeweils 390 px. Es wurden dieselben bestehenden Renderer verwendet. Dies ist keine Outlook-/Mailclient-Abnahme und keine produktive Darstellungskontrolle. Nachweise: `/private/tmp/weconnect-mail-html-bkdrvl9k/evidence/`.

## Bereitstellung

Drei Laufzeitdateien, zusammen hochladen:

1. `app/Services/MailSignatureService.php`
2. `app/Tenancy/TenantOfferMailPreparation.php`
3. `app/Tenancy/TenantOfferMailHtml.php` (neu)

Die vorherigen Pakete bleiben Voraussetzung. Exakte Hashes und kumulative Uploadreihenfolge: `_manual/angebotsversand-backend-upload.json`. Der Nutzer startet den Upload. Keine Migration oder Aktivierung. Die Logo-Unterstützung und die parallele Signaturvorschau (`_manual/mail-signatur-vorschau-upload.json`, einschließlich der aktuellen `MailStyleService.php`) bleiben erhalten; dessen ältere `MailSignatureService.php` darf nicht über diesen gemeinsam geprüften Stand kopiert werden.

Rückweg: beide geänderten Bestandsdateien nach Prüfung zwischenzeitlicher Änderungen gemeinsam aus der gesicherten Ausgangsbasis wiederherstellen. Der unbenutzte HTML-Dienst kann verbleiben. Keine Datenbank-Rücksicherung.

## Offene Punkte und Abschlusskriterien – OP-008/OP-009

- Bearbeitete Nachrichten sind inzwischen lokal in die lesende HTML-Aufbereitung aufgenommen; Nachweise und Grenzen unter `angebotsversand-bearbeitete-nachrichten.md`. Die frische Prüfung unmittelbar an der Transportgrenze ist noch nicht angeschlossen. Anschließend bestehenden HTTP-Formularablauf, Empfänger/Absender, Rückantwort, Kopien, Anhänge, Archive und Fehlerbehandlung Ende zu Ende prüfen. Keine neue Versandroute aus diesem Teilnachweis aktivieren.
- Bestandsabweichung zur Richtlinie `_docs/grafik-und-designregeln.md`, „Links in E-Mails“: Ein einfacher Signatur-HTML-Link bleibt im bisherigen Ablauf ein normaler Textlink. Er wurde für Bestandsgleichheit unverändert übernommen. Vor separater Korrektur die konkreten betroffenen Vorlagen und die Umstellung auf das vorhandene Buttonmuster zur Freigabe vorlegen; kein allgemeiner Rendererumbau im Rahmen der Mandantenumstellung.
- Bekanntes Verhalten: eingebettete Editor-Linkziele können im bisherigen Renderer entfallen. Die tatsächlichen Signaturvorlagen vor Umschaltung darauf prüfen; keine eigenmächtige Umdeutung.
- Der gemeinsame Signatur-Renderer enthält weiterhin den festen Bildalternativtext „Wenzel“. Die eigene Firmen-/Logokonfiguration anderer Mandanten ist geprüft, dieser bestehende Alternativtext aber noch nicht umgestellt. Vor Freigabe weiterer Mandanten den Alternativtext an den Nachrichtenmandanten binden und die Gestaltung gezielt prüfen.
- Produktive Ausgabe, tatsächliche Mailclient-Darstellung und Empfang/Archiv bleiben offen; lokale Byte-/Bildgleichheit ersetzt diese Abnahme nicht.
