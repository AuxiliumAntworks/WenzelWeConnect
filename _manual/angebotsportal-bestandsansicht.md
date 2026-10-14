# Angebotsportal – bestehende Ansicht und Rückmeldeformular im Mandantenpfad

Stand 06.10.2026: lokal angeschlossen, geprüft und für Nutzerupload bereitgestellt. Kein Agenten-Upload, keine produktive Aktivierung und keine produktive Fachabnahme. Der technische Angebotsmodus bleibt durch `OfferReadMode` auf `APP_ENV=local` begrenzt; keine Flags geändert. Dieses Paket ermöglicht GET und POST innerhalb des bereits eingeschalteten lokalen Wenzel-Pilots. Die vollständige Angebotsumstellung ist damit noch nicht fertig.

## Umsetzung

Für bestehende 48-stellige Kundenlinks verwendet `TenantPublicOfferController` jetzt die unveränderte produktive View `offers/public-portal` und den unveränderten `OfferPortalRenderer`. Keine Ersatzansicht, Feldumstellung, neue Pflichtangabe, Editorwahl oder Änderung an CSS/JS/PDF-Layouts. Firmen-/Angebotstitel, Daten, Status, beide Downloads, Kundenkontakt, Innendienst/Kundenbetreuer, Formfelder, Aktionsreihenfolge sowie Erfolg-/Fehlermeldungen bleiben erhalten. Angenommene Angebote zeigen wie bisher ihren Abschluss statt weiterer Formularaktionen. Der eigene Dokumentenlink über `link=` behält seinen bisherigen getrennten GET-Ablauf; daraus wird keine Kundenentscheidungsfreigabe.

`TenantOfferPublicPortal` erfasst ausschließlich den gültigen Bearer, Angebotsmandanten und dazugehörigen Kunden in einer lesenden Transaktion. Gemeinsame Unternehmens-/Ansprechpartnerstammdaten bleiben gemeinsam. Ein Kundenkontakt muss zum Angebotskunden gehören. Interne Kontakte folgen derselben sichtbaren Rollenauswahl wie im Bestand und benötigen die bestehende Mandantenfreigabe; ein verborgener oder fremder Kontakt wird nicht durch einen anderen Kontakt ersetzt. Die gemeinsame Seitenaufbereitung erhält optional die bereits geprüften Kontakte; der bestehende Wenzel-Aufruf bleibt kompatibel. Keine Sitzung oder Sysadmin-Rolle erweitert die öffentliche Freigabe.

POST verwendet die bestehende CSRF-Sitzung, die ursprünglichen Feldnamen und denselben Redirect `/angebot?token=…&done=…` beziehungsweise `error=…`. Verarbeitung über `TenantOfferCustomerResponse`: erneut gesperrte Linkprüfung, atomare Entscheidung/Historie, nach Commit reale Annahme-PDF-Archivierung und mandantenbezogene Benachrichtigung. Formularwerte für Angebot/Mandant werden nicht als Zugriffsnachweis verwendet. Widersprüchliche Query-/Formulartokens, gemischte Dokumenten-/Tokenlinks, falsche Domain und widerrufene offene Formulare werden abgewiesen. Fehlende Begründung schreibt keine Entscheidung. Die Annahme-Wiederholung dupliziert weder Archiv noch Mails.

## Nachweise

Sechs Testprogramme erfolgreich. Vollständige native MariaDB-Regression einschließlich tatsächlichem HTTP-Server, Formularsession/CSRF, Fehlerredirect, Änderungswunsch, Ablehnung, Annahme, echtem PDF-Renderer/Archivwriter und im Speicher beziehungsweise in synthetischer Testtabelle abgefangenen Mails. Gesonderter nativer Parallelannahme-/Widerrufstest ebenfalls erfolgreich. Neun PHP-Syntaxprüfungen. Das ältere, fest an die lokale Vollinstallation auf Port 8088 gebundene HTTP-Skript wurde an den neuen Erwartungsstand angepasst und syntaxgeprüft; funktionaler HTTP-Nachweis erfolgt durch den neuen vollständigen, wegwerfbaren Testaufbau.

16 vollständige HTML-Vergleiche mit der Bestandsaufbereitung: gesendet, in Prüfung, angenommen und abgelehnt, jeweils normal, Begründungsfehler, Speicherfehler und Erfolgsmeldung. Bytegleich. Sichtbare, leere, ausgeblendete und mandantenfremde Kontakte, Kundenkontakt-Zugehörigkeit und Unternehmens-Fallback geprüft. Lesender Aufruf lässt Angebote/Historie unverändert. Native Negativtests für ungültige Tokens/Parameter, falsche Domain, CSRF, Widerruf und erneute Annahme.

Vorher/Nachher im Browser bei 1440 und 390 Pixeln: pixelgleich. Lange Unternehmens-/Kontaktnamen, gefüllte/fehlende Kontakte sowie angenommener Zustand visuell geprüft. Desktop-Eingaben für Name/Mail fluchten; Mobilansicht einspaltig, kein horizontaler Überlauf. Gemeinsames Muster ist ausdrücklich die vorhandene öffentliche Portal-View mit UIkit und `w-public-*`. View, Renderer und Assets wurden nicht geändert; kein neues Cache-Busting nötig. Grafikscanner ausgeführt: bestehende Hinweise, keine neue Darstellung im Änderungspaket.

**Offene Darstellungsgrenze:** In der isolierten Referenz erscheint die Beschriftung des oberen Downloadbuttons dunkel auf transparentem/dunklem Hintergrund (`--primary` in dieser Vorschau nicht gesetzt); außerdem ist das verwendete lokale Ersatzlogo nicht der nachgewiesene aktive Produktivassetstand. Beide Erscheinungen sind vor/nach der Umstellung identisch. Deshalb keine uneingeschränkte visuelle Freigabe. Vor produktiver Aktivierung den bestehenden vollständigen Seiten-/Assetkontext vergleichen und Abweichungen konkret klären. Keine ungefragte Designkorrektur vorgenommen. Diese Punkte stehen auch in OP-009.

Sechs produktive Quelldateien im Plesk-Editor lesend verglichen; die beiden geänderten Bestandsdateien unmittelbar vor Bereitstellung erneut unverändert. Kein Speichern in Plesk. Nachweise und Bilder: `/private/tmp/weconnect-portal-3i9ph5e4/evidence/` (`native-portal.log`, `native-responses.log`, `visual-comparison.json`, `server-readonly.json`, `validation.json`).

## Nutzerupload

Drei Laufzeitdateien dieses Deltas, in dieser Reihenfolge:

1. `app/Services/OfferPublicPortalService.php`
2. `app/Tenancy/TenantOfferPublicPortal.php`
3. `app/Http/Controller/TenantPublicOfferController.php`

Voraussetzung sind die vorherigen vollständigen PDF-/Download-/Archiv-/Benachrichtigungspakete. Kumulativen Umfang und Reihenfolge in `_manual/angebotsversand-backend-upload.json` verwenden. Keine neue Migration, Einstellung, Freigabe oder Aktivierung. Der Nutzer startet den Upload. Bestehende Zieldateien vorher sichern; spätere parallele Serveränderungen berücksichtigen. Der normale produktive Wenzel-Ablauf bleibt auf seinem bestehenden Controllerweg.

Rückweg ausschließlich für dieses Delta: zuerst den bisherigen `TenantPublicOfferController` zurücknehmen (lokal wieder reduzierte Ansicht/gesperrter POST), danach bei Bedarf die vorherige gemeinsame Seitenaufbereitung. Die unbenutzte neue Klasse kann liegen bleiben. Keine Datenbank/Historie/PDF-Dateien zurückspielen; bereits gespeicherte Entscheidungen oder zugestellte Mails nicht zurücknehmen.

## Offen vor Aktivierung

OP-009 bleibt für echte Portal-Linkvariablen/Vorlagenanschluss, vollständigen produktiven Seiten-/Assetabgleich einschließlich Downloadbutton/Logo sowie die autorisierte Zielsystemabnahme offen. OP-008 betrifft weiterhin das vorhandene Versandformular und übrige Versandarten. Kein operatives Angebot zu Testzwecken verändern, keine Echtmail ohne den konkret freigegebenen Testfall. Als nächstes die bisher unterdrückten Portal-URLs in der Mailvorbereitung explizit mandantengebunden herstellen, ohne beim Lesen Tokens anzulegen oder widerrufene Links zu reaktivieren.
