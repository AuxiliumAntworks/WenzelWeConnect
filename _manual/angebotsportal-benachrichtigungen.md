**Fortschreibung 06.10.2026:** Bestehende Portalansicht und öffentlicher Formularanschluss inzwischen im lokalen Pilot integriert und geprüft. Keine produktive Aktivierung; aktuelle Grenzen und Uploadumfang: [Bestandsansicht](angebotsportal-bestandsansicht.md).

# Angebotsportal – Benachrichtigungen nach Kundenentscheidungen

Stand 06.10.2026: lokal geprüft und für Nutzerupload bereitgestellt. Nicht hochgeladen, nicht aktiviert und nicht produktiv abgenommen. Dieses Paket schließt den Benachrichtigungsadapter von OP-009; vollständige Portalansicht, Portalvariablen und öffentlicher POST-Anschluss bleiben offen.

## Verhalten und Bestandsschutz

`TenantOfferCustomerResponse` führt nach der gemeinsamen Entscheidungstransaktion zuerst die reale Annahme-Archivierung und anschließend standardmäßig `TenantOfferCustomerNotification` aus. Benachrichtigung ausschließlich anhand der gespeicherten Aktions-ID mit passendem Angebots-/Mandantenbezug; kein Sitzungsbenutzer als öffentlicher Akteur. Bereits angenommene Angebote lösen wie bisher keine erneute Benachrichtigung oder Archivierung aus. Ablehnung und Änderungswunsch behalten ihre bisherigen Wiederholregeln.

Empfängerauswahl und Mailinhalt verwenden dieselbe Bestandsimplementierung: Innendienst, bei fehlender gültiger Innendienstadresse tatsächlicher Ersteller, zusätzlich Kundenbetreuer; nur bei Annahme Tagespreis-Disponent beziehungsweise bisherige Disponentenkontakte. Opt-out oder fehlende Mandantenfreigabe erzeugen keinen neuen Ersatzempfänger. Persönliche Präferenzen werden vor der Deduplizierung gemeinsamer Adressen ausgewertet. Interne Kontakte benötigen ihre bestehende Mandantenfreigabe; Benutzeradressen den aktuellen Angebotslesezugriff. Aktiver globaler Sysadmin wird durch die gemeinsame Berechtigungsprüfung ohne Mitgliedschaft zugelassen, Rollenentzug und Kontosperre bleiben wirksam. Kontakt-/Adress-/Auswahländerungen werden vor den einzelnen Sendungen erneut geprüft.

Absender, Transport und Vorlagen stammen aus dem Angebotsmandanten. Vorlagenkontext wird auch bei Fehlern wiederhergestellt; ein abweichender globaler PDO-Kontext wird abgewiesen. Vor Aktivierung der Vorlagenbindungen ist ausschließlich dem ausdrücklich primären Wenzel-Mandanten der bestehende globale Vorlagenbestand erlaubt. Kein Rückfall auf ein fremdes Postfach. Antwortadresse bleibt die gültige Kundenadresse, sonst die Mandanten-Absenderadresse. Wie bisher kein CC/BCC und insbesondere kein zusätzliches Archiv-BCC für diese internen Benachrichtigungen. Betreff, Text und HTML bleiben erhalten; interne Angebotslinks tragen zusätzlich den Mandanten. Der bestehende öffentliche PDF-Link wird nur aufgenommen, wenn seine aktuelle Freigabe noch gültig ist. Widerrufene Links werden weder versendet noch neu angelegt/freigeschaltet. Eine interne Benachrichtigung über die bereits gespeicherte Entscheidung bleibt möglich.

Archivfehler oder ein Fehler bei einem einzelnen Empfänger rollen die Kundenentscheidung nicht zurück und verhindern nicht die übrigen vorgesehenen Benachrichtigungen. Wie im Bestand erfolgt der Versand nach dem Commit, ohne Datenbanksperre während des Transports. Es gibt in diesem Paket keine neue Warteschlange, automatische Wiederholung oder Garantie nach Prozessabbruch. Diagnose enthält Mandant/Angebot/Aktions-ID und Fehlerklasse, keine Tokens oder Mailinhalte.

## Nachweise

Sieben Testprogramme erfolgreich, darunter die vollständige native synthetische MariaDB-Angebotsregression mit realem PDF-Download, Annahme-Archiv, tatsächlichem PDF-Renderer/Archivwriter und neuem Standard-Mailadapter. Alle Mails wurden im Speicher abgefangen. 14 vollständige Text-/HTML-Ausgaben für Annahme, Ablehnung und Änderungswunsch mit eingefrorenem Produktivcode verglichen: identischer Betreff, Inhalt, Format und Empfängerfolge bis auf den ausdrücklichen Mandantenparameter der internen Adresse. Präferenzen, gemeinsame Postfächer, Erstellerfallback, Mandanten-/Kontaktfreigaben, Live-Sysadmin/Rollenentzug, Linkwiderruf, Transportfehler und Wiederholschutz geprüft. Neun PHP-Dateien syntaxgeprüft. Keine Änderung an Weboberfläche, CSS, PDF-Inhalten oder Layouts; keine neue visuelle oder produktive Abnahme behauptet.

Fünf Serverreferenzen vollständig im Plesk-Editor gelesen und ohne Speichern verlassen. Die drei geänderten produktiven Bestandsdienste vor Übergabe erneut unverändert abgeglichen. Der zuletzt vorbereitete `TenantOfferCustomerResponse` und Annahme-Archivadapter waren im Serververzeichnis noch nicht vorhanden; der kumulative Upload muss ihre Voraussetzungen enthalten. Nachweise: `/private/tmp/weconnect-response-notify-8hgv8dy_/evidence`.

## Upload und Rückweg

Nutzer lädt hoch. Fünf Laufzeitdateien dieses Deltas, in dieser Reihenfolge:

1. `app/Services/OfferContactDefaultService.php`
2. `app/Services/OfferSpotDispatcherService.php`
3. `app/Services/OfferPortalNotificationService.php`
4. `app/Tenancy/TenantOfferCustomerNotification.php`
5. `app/Tenancy/TenantOfferCustomerResponse.php`

Die ersten beiden Dienste ergänzen nur einen expliziten lesenden Aufruf ohne globalen Autorcache beziehungsweise ohne Schemaänderung; bestehende Aufrufe bleiben kompatibel. Der dritte Dienst stellt Bestandsauswahl und -inhalt gemeinsam bereit. Vorhandene kumulative Archiv-/PDF-/Portalvoraussetzungen gemäß `_manual/angebotsversand-backend-upload.json` mit hochladen; dieses Delta allein ersetzt kein fehlendes Vorgängerpaket. Keine neue Migration, kein neues Secret, keine neue Einstellung und keine Aktivierung. Pilot und öffentlicher POST bleiben ausgeschaltet.

Vor dem Nutzerupload bestehende Zieldateien sichern und zwischenzeitliche Serveränderungen berücksichtigen. Bei Rücknahme zuerst `TenantOfferCustomerResponse` auf seinen gesicherten Stand, danach die drei gemeinsamen Dienste nur gemeinsam auf ihre gesicherten Stände zurücksetzen; die dann unbenutzte neue Klasse kann liegen bleiben. Keine Datenbank und keine historischen Dateien zurückspielen. Bereits zugestellte Mails sind nicht rückholbar; deswegen erfolgt keine produktive Versandprüfung in diesem Paket.

## Offen

OP-009: vollständige bisherige Portalansicht und Linkvariablen an den Mandantenweg anbinden; danach den bisherigen POST-Aufruf einschließlich CSRF/Bedienablauf anschließen und vollständig vergleichen. Erst anschließend bestehendes Versandformular und autorisierte Zielsystemabnahme. Kein operatives Angebot zu Testzwecken ändern. OP-008 (übrige Versandarten, Formular-/Vorlagenparität) bleibt bestehen.
