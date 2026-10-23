# Kunden: Reiter für Zugangsarten

Stand 22.10.2026: lokal geprüft und im normalen Projektordner bereitgestellt. Nutzerupload und Prüfung des endgültigen Zielstands offen.

Unter **Kunde bearbeiten → Zugänge** erscheinen **Anfrageformular**, **Bestellformular**, **Dokumentbestellung** und **Preislisten**. Dokumentbestellung erscheint nur, wenn der zugehörige Dokumentzugang freigeschaltet und im aktuellen Kontext verfügbar ist. Die gemeinsame Komponente `wc-tabs` entspricht der bisherigen Kundenbearbeitung; mobil ist die Leiste horizontal scrollbar. Der aktive Reiter bleibt auch nach nachträglich geladenen Icons/Schriften sichtbar. Keine neuen Farben oder lokalen CSS-Regeln.

Formulare, Felder, Werte, Codes, Kopier-/Öffnen-Funktionen und fachliche Aktionen bleiben erhalten. Umschalten verwendet die vorhandenen DOM-Knoten und löst weder Datenbankabfragen noch externe Aufrufe aus. Formularwerte werden nicht im Browserstorage gespeichert. Ohne JavaScript sind alle Abschnitte sichtbar. Direkte Abschnittslinks, Browser-Zurück/Vorwärts, Tastatur (Pfeile, Pos1/Ende, Leertaste) und das Öffnen/Fokussieren fehlerhafter Felder berücksichtigen beide Reiterebenen. Rücksprung weiterhin einmal über `page_back_action()` im gemeinsamen Seitenkopf.

Erzeugen/Speichern von Anfrage- und Bestellcodes führt bei Erfolg und Fehler zum jeweiligen Reiter zurück. Dokumentzugangsaktionen verweisen direkt auf den Dokumentreiter. Preislisten-Ergebnisparameter öffnen den Preislistenreiter. Zugriffsschutz, Geräteprüfung, Berechtigungen, CSRF, Mandantengrenzen, Protokollierung und die zuvor geprüfte Transaktionslogik bleiben unverändert. Keine neuen Laufzeitdienste, Datenbankschemata oder rechtlichen Konformitätsbehauptungen.

## Upload

Für die Reiter allein wurden vier Dateien geändert:

- `app/Views/customers/form.php`
- `public/assets/admin/customer-form-tabs.js`
- `app/Http/Controller/CustomerController.php`
- `app/Http/Controller/TransportOrderAccessController.php`

**Der zuvor bereitgestellte eigenständige Dokumentzugang war bei der lesenden Zielaufnahme noch nicht sichtbar. Daher umfasst die gemeinsame Ergänzungs-Uploadliste jetzt 13 Dateien:**

- `app/Services/CustomerFormService.php`
- `app/Services/CustomerAccessService.php`
- `app/Views/customers/form.php`
- `app/Http/routes.php`
- `app/Services/TransportOrderAccess.php`
- `app/Services/TransportOrderDraft.php`
- `app/Services/TransportOrderSubmission.php`
- `app/Http/Controller/TransportOrderController.php`
- `app/Services/TransportOrderAccessManagement.php`
- `app/Http/Controller/TransportOrderAccessController.php`
- `app/Views/customers/document-order-access.php`
- `public/assets/admin/customer-form-tabs.js`
- `app/Http/Controller/CustomerController.php`

Alle Dateien liegen an diesen relativen Pfaden im normalen Projektordner. Zusammengehörigen Stand hochladen; keine `.env` überschreiben. Keine weitere Migration, keine neue Aktivierungsvariable. Migration 464 und die bestehende Dokumentfreischaltung bleiben bestehen. Das JavaScript wird über einen Inhalts-Hash in der URL geladen; normales Neuladen nach Upload muss die neue URL verwenden.

## Nachweise und Grenzen

Vor Umsetzung die aktuelle Kundenansicht im Zielsystem lesend aufgenommen; keine Kundencodes erzeugt oder Kundendaten geändert. Datei-/Hashvergleich per SFTP weiterhin nicht verfügbar. Vor Bereitstellung alle vier lokalen Ausgangshashes auf parallele Änderungen geprüft; finale PHP-/JS-Syntax und Übereinstimmung mit der isolierten Arbeitskopie bestätigt.

Lokale synthetische Browserprüfungen bestanden: neue Zugangsreiter bei 1440, 390 und 320 px, leere/befüllte Zugänge, Flag an/aus, Formularpayload unverändert, Tastatur, Direktlinks, Neuladen, History, Ergebnisreiter, sichtbarer aktiver Mobilreiter, Fokus bei Fehlern und Darstellung ohne JavaScript. Vollständige betroffene Desktop-/Mobilflächen mit langen Firmen-/Preislistennamen visuell geprüft. Bestehende Kundenformularprüfung bei vier Breiten/fünf Zuständen, Prüfung zum ersten ungültigen Formularfeld, PHP-Strukturtest und Dokumentcode-Ansichten ebenfalls bestanden. Tests: `customer_access_tabs_browser_test.cjs`, `customer_form_sections_browser_test.js`, `customer_form_invalid_reveal_test.js`, `customer_form_sections_test.php`, `transport_order_customer_link_browser_test.cjs`.

Screenshots: `tmp/customer-access-tabs-qa` in der isolierten Kopie `/private/tmp/weconnect-transport-orders-20261022/work`. Keine produktiven Schreib-/Versandtests. Zielprüfung nach Nutzerupload einschließlich tatsächlich geladener Assetversion und kompletter Darstellung steht aus. Die Bereitstellung ist keine produktive Abnahme.

Rückweg nur für die Reiter: die vier gesicherten Dateien vor dieser Änderung zusammen zurücknehmen; die vorherige Dokumentzugangslogik/Typtrennung behalten. Keine Datenbankänderung oder Rücksetzung erforderlich. Sicherung: `/private/tmp/weconnect-transport-orders-20261022/tabs-baseline`.
