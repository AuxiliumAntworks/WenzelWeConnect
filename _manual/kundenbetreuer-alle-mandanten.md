# Kundenübersicht: Karte „Kundenbetreuer“ aller Mandanten (25.11.2026)

Nutzerauftrag 25.11.2026: In der Kundenansicht (`/system/customers/show?id=…`, Reiter „Übersicht“) eine Karte mit den Kundenbetreuern aller Mandanten ausgeben.

## Entscheidungen (Nutzer 25.11.2026)

- Sichtbarkeit: Alle Benutzer mit Zugriff auf die Kundenseite (`customers.view`) sehen die Kundenbetreuer aller Mandanten. Für dieses Feld wird die Mandantentrennung damit bewusst aufgehoben.
- Platzierung: eigene neue Karte im Übersichts-Raster. „Zuständigkeit Angebote“ bleibt unverändert. Die Karte steht am Ende des Rasters, so behalten alle bestehenden Karten ihre Position.
- Inhalt: nur Mandanten mit hinterlegtem Kundenbetreuer. Je Zeile Name, darunter E-Mail (ersatzweise Telefon/Mobil), rechts der Mandantenname. Ohne Eintrag erscheint „Kein Kundenbetreuer hinterlegt.“
- Mandantenumfang: alle Mandanten, gleiche Ausgabe in jedem Arbeitsmandanten. Gemeinsamer Code in `customers/show`, keine mandantenspezifischen Zweige.

## Technik

- `App\Services\CustomerTenantSalesContactsService::forCustomer()`: eine Abfrage über `customer_tenant_relations` ⋈ `app_tenants` ⋈ `wenzel_contacts` (Primärschlüssel `tenant_id, customer_id`), sortiert nach Mandanten-ID. Schemaprüfung über `DatabaseSchema::cachedTableExists`. Fehlende Tabellen oder ein Fehler führen zu einer leeren Liste, die Seite bleibt erreichbar.
- Ist-Prüfung Produktion (lesend, 25.11.2026): Für Wenzel stimmen `customers.default_sales_contact_id` und `customer_tenant_relations` überein (491 = 491, 0 Abweichungen). Deshalb ist die Mandantentabelle die einheitliche Quelle.
- Keine Migration, keine Route, keine Rechteänderung. Darstellung mit dem bestehenden Listenmuster der Karte „Systemnummern“ (`w-dashboard-list`), kein neues CSS.

## Prüfungen

- `php tests/customer_tenant_sales_contacts_test.php`: grün (Filter, Reihenfolge, Kontaktersatz, fremder Kunde, leere Liste, fehlende Tabellen, Verdrahtung).
- `composer check`: grün. `php -l` für alle geänderten Dateien.
- `tests/customer_show_new_structure_test.php`: rot, auch im unveränderten Stand. Er erwartet die Kundendetail-Route ohne `tenantReady`-Parameter `true`, der schon in HEAD steht.
- Visuell: Kartenbereich mit echtem View-Code und den echten Stylesheets (UIkit, admin-pro.css, wc-design-system.css) bei 1400 px und 390 px gerendert, für die Zustände befüllt, lange Namen/Adressen und leer. Kein horizontales Überlaufen, Umbruch korrekt. Nachweise: `_manual/nachweise/kundenbetreuer-alle-mandanten-20261125/`.
- Nicht geprüft: vollständiger Seitenaufruf mit Anmeldung und Datenbank. Die gemeinsame lokale MariaDB-Instanz ist durch die Bereinigung von `/private/tmp` beschädigt und wurde nicht repariert. Ebenfalls offen: das Zielsystem nach dem Upload.

## Upload

Manifest `_manual/kundenbetreuer-alle-mandanten-upload.json`. Sicherung: `../WeConnect-Sicherungen/20261125-kundenbetreuer-alle-mandanten/`.
