# Globale Firmenauswahl

Stand: 21.09.2026. Die Firmenauswahl ist eine Livesuche im Stil der Lead-Erfassung. Die verbindliche Vorgabe steht auch in `AGENTS.md`.

## Bedienung

Firmenname, Kundennummer oder Ort eingeben und einen Treffer auswählen. Treffer zeigen Firmenkürzel, Name und verfügbare Zusatzdaten; die gewählte Firma wird farblich markiert. Pfeiltasten und Enter wählen aus, Escape schließt die Liste. Über das Kreuz lässt sich die Zuordnung entfernen. Freitext allein ersetzt keine Firmenzuordnung.

Die interne Transportanfrage ist unter **Tools → Interne Transportanfrage** erreichbar. Ein Firmenwechsel entfernt die bisherige Kontaktzuordnung; Ansprechpartner und Kundenadresse beziehen sich anschließend auf die neu gewählte Firma.

## Gemeinsame Komponente und Integration

`app/Admin/Layout.php` lädt `public/assets/admin/company-picker.js` und `company-picker.css` zentral und mit dateibasierten Cache-Versionen. `WenzelCompanyPicker.mount()` verbindet ein sichtbares Suchfeld mit dem vorhandenen ID-Feld oder Select. Bestehende Suchendpunkte, Zugriffsrechte und fachliche Rückrufe bleiben maßgeblich. Die Komponente verwirft überholte Such- und Detailantworten, behandelt Ladefehler und setzt native `change`-Ereignisse für abhängige Felder ab.

Umgestellt sind interne Transportanfragen, Muttergesellschaft, Umsatzzuordnung/-filter, Logistikübernahme, Adresskarten, WeMail-Zuordnung, Ausschreibungskunden, Spot-Preisanfragen und Shippingnet-Firmenzuordnung, Dokumente sowie die Firmenwahl bei neuen Ansprechpartnern/Adressen und beim Lead-Mail-/Outlook-Ablauf. Bestehende Angebots-/Portal-Picker verwenden die gemeinsame Gestaltung; Lead-Picker bleiben die gestalterische Referenz.

Verbleibende einfache Kunden- und Anbieter-Selects werden zentral mit einer Livesuche über ihre bereits zulässigen Optionen versehen. Dazu gehören Berichtsfilter, Abgleichkandidaten und anbietende Unternehmen. Diese Suche erweitert den Datenumfang nicht. Gesperrte Optionen bleiben ausgeschlossen; deaktivierte Felder bleiben deaktiviert. Ohne JavaScript bleiben native Selects als Rückfall erhalten.

Für weitere Formulare keine neuen Suchbuttons oder eigenen Firmendropdowns entwickeln. `mount({input, value, search, initial, onSelect, onClear})` verwenden; bei zusätzlichem Detailabruf optional `resolve`. Suchfunktionen nehmen Suchtext und AbortSignal entgegen. Externe Änderungen an einem Select lösen `change` aus; direkte Änderungen an einem versteckten ID-Feld und seinem Suchtext werden anschließend mit `input.companyPicker.sync()` in der Anzeige übernommen.

## Auslieferung und Prüfung

Die Ausschreibungsfreigabe (`/system/tenders/approval-workflow`) verbindet seit 30.09.2026 die wiederhergestellten sichtbaren Ansprechpartnerkarten mit der gemeinsamen Livesuche. `tender-approval.js` markiert Suchtreffer in denselben Checkboxkarten; Abwählen entfernt den Prüfer aus der Formularauswahl. Name und E-Mail sind durchsuchbar. Kandidaten kommen weiterhin ausschließlich aus `TenantTenderApproval::people()`; alte Kontakt-E-Mail-Adressen und Standardempfänger werden nicht als zusätzliche Freigabeberechtigte übernommen. Ohne JavaScript bleiben die sichtbaren Checkboxen bedienbar, die serverseitige Auswahlprüfung bleibt verbindlich.

Für diese Wiederherstellung `TenantTenderApprovalController.php`, beide Views `tenancy/tender-approval.php`/`tender-approval-history.php` und `public/assets/admin/tender-approval.css`/`.js` gemeinsam ausliefern. Die View verwendet Assetversion `20260930-1`; die vorhandenen zentralen Company-Picker-Assets bleiben Voraussetzung. Keine Migration oder Betriebsaktivierung. „Zur Freigabe senden“ startet weiterhin nur die interne Freigaberunde; es reaktiviert keinen alten Mailversand. Die Oberfläche weist ausdrücklich darauf hin, dass kein Versand erfolgt.

Layout, gemeinsame Assets und die geänderten Formular-Assets/Views gemeinsam ausliefern. Keine Datenbankmigration und keine neuen externen Dienste. Die geänderten einzelnen JavaScript-Einstiege besitzen erhöhte Cache-Versionen. Ein isolierter Upload nur der Views ist nicht ausreichend, da die gemeinsame JavaScript-Komponente benötigt wird.

Regressionen: `company_picker_browser_test.js` prüft Tastatur, Freitextvalidierung, Sonderzeichen, überholte Antworten, lokale Kandidaten, Reset und Desktop/Mobil. `company_picker_integrations_browser_test.js` prüft die tatsächlichen Formularskripte mit isolierten Daten. Die bestehenden Browserprüfungen für interne Transportanfragen, WeMail, Shippingnet, Adresskarten, Angebotskontakte und Portale prüfen die fachlichen Abhängigkeiten weiter. Browserprüfungen verwenden lokale Fixtures und erzeugen keine produktiven Datensätze.

## Kunden-Ansprechpartner und interne Empfänger

Seit 21.09.2026 gilt derselbe Livesuche-Standard auch für Kunden-Ansprechpartner, interne Wenzel-Ansprechpartner, Empfänger und Verantwortliche. Bestehende native Einzelauswahlen werden zentral ergänzt; bereits vorhandene spezialisierte Livesuchen bleiben erhalten. Die Suche berücksichtigt Namen und verfügbare E-Mail-, Telefon- und Funktionsangaben. Gesperrte Optionen werden nicht angeboten; Berechtigungen und Empfängerumfang bleiben unverändert.

In der internen Transportanfrage ist die Kontaktsuche erst nach Wahl eines Kunden mit verfügbaren Kontakten aktiv. Ein Firmenwechsel leert die Kontaktauswahl, ein Entfernen des Kontakts stellt die allgemeinen Kundenkontaktdaten wieder her. Der interne Empfänger bleibt der verantwortliche Bearbeiter des Anfrage-Leads. Die generierten Suchfelder senden keine zusätzlichen Werte; die ursprünglichen ID-Felder bleiben maßgeblich. Leere Zuordnungen behalten die ursprüngliche Bedeutung (`0` oder leer); Pflichtauswahlen bleiben Pflichtfelder. Aktualisierte Kontaktlisten und deaktivierte Felder werden automatisch in der Livesuche nachgeführt.

Prüfung: `contact_picker_browser_test.js` und `internal_transport_request_browser_test.js` testen Suche nach E-Mail, Tastaturwahl, zugelassene Kontakte, Firmenwechsel, Entfernen, Pflichtfelder, Formularwerte und Desktop-/Mobilansicht. Layout und gemeinsame Assets sowie das aktualisierte interne Formular gemeinsam ausliefern.

## Länder-Livesuche

Einzelne Länderauswahlen verwenden global `country-select.js`: erkannte Feldnamen sind `country`, `country_code` sowie Präfixe und verschachtelte Formularnamen (z. B. `pickup_country`, `stops[0][country_code]`). Abweichende Namen mit `data-country-select="1"` markieren. Bestehende Länderoptionen bleiben maßgeblich; gesperrte Optionen sind nicht auswählbar. Die Suche unterstützt Namen, Codes, Umlaute, Pfeiltasten, Enter und Escape. Pflichtfelder, deaktivierte Felder, Formularreset und dynamisch eingefügte Auswahlen werden berücksichtigt. Programmatische Wertänderungen müssen wie bei nativen abhängigen Feldern ein `change`-Ereignis auslösen. Mehrfachauswahlen behalten ihre bestehende Oberfläche.

Regression: `tests/country_picker_browser_test.js`, `tests/offer_spot_country_options_browser_test.js` und `tests/internal_transport_request_browser_test.js`. Layout und `country-select.js`, `admin-pro.css` gemeinsam ausliefern.

Bei befüllten Unternehmens-Suchfeldern wird die Lupe global ausgeblendet und der linke Innenabstand reduziert. Leeren stellt die Lupe wieder her; dies gilt auch für vorausgewählte Unternehmen und die spezialisierten Suchfelder.
