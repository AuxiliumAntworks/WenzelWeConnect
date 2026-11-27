# Kundenanschreiben: Button „Intern senden“ auf der Bearbeitungsseite (26.11.2026)

## Auftrag und Entscheidungen (Nutzer, 26.11.2026)

- Auf `/system/documents/edit` gibt es einen Button „Intern senden“.
- Verhalten: Der Button speichert den Entwurf wie „Speichern“ und öffnet danach die Detailseite direkt am vorhandenen Formular „Intern senden“ (`/system/documents/show?id=…#document-send-internal`). Es gibt kein zweites Versandformular, und es wird nie ein ungespeicherter Stand versendet.
- Nur bei bestehenden Anschreiben, also nicht beim Neuanlegen.
- Mandantenumfang: alle Mandanten (gemeinsamer Code, Mandanten- und Wenzel-Bestandspfad).

## Umsetzung

- `app/Views/documents/edit.php`: Button in der vorhandenen Aktionsleiste vor „Speichern“ (`save_action=save_internal`, Sekundärbutton, Icon `mail`). Er erscheint nur, wenn das Dokument existiert, bearbeitet werden darf und das Recht `documents.send.internal` besteht. Im Mandantenpfad ist das `documentCanSendInternal`, im Bestandspfad ist der Button wie das Formular auf der Detailseite immer sichtbar.
- `app/Tenancy/TenantCustomerDocumentPages.php`: Ermittelt `documentCanSendInternal` mit der vorhandenen Prüfung `TenantCustomerDocumentAccess::document(…,'documents.send.internal')`, wie bei `documents.download`.
- `app/Http/Controller/TenantCustomerDocumentController.php` und `CustomerDocumentController.php`: Nach erfolgreichem Speichern mit `save_internal` erfolgt eine Weiterleitung auf die Detailseite mit `saved=1` und dem Anker `#document-send-internal`. Prüfung, Versionierung und Konfliktschutz des Speicherns bleiben unverändert. Schlägt das Speichern fehl, bleibt die Bearbeitungsseite mit den Eingaben offen.
- `app/Views/documents/show.php`: Nur das Sprungziel `id="document-send-internal"` am vorhandenen Formular wurde ergänzt.
- Keine Migration, keine Einstellung, keine neue Route. Der Versand selbst und seine Rechte sind unverändert.

## Prüfung (lokal, isolierte Arbeitskopie und eigene MariaDB)

- `tests/tenant_customer_document_completion_mariadb_test.php` mit `DOCUMENT_COMPLETION_HTTP=1`: Ausgangsstand 111 HTTP-Prüfungen grün, neuer Stand 116 grün. Die 5 neuen Prüfungen: Button vorhanden, Speichern und Weiterleitung mit Anker, Anker auf der Detailseite, Button ohne Recht ausgeblendet, Button bei Neuanlage nicht vorhanden.
- Statische Tests (`customer_document_*`, `monolith_growth_guard`, Router- und Mandanten-Routen) liefern vorher und nachher identische Ergebnisse. Bereits im Ausgangsstand rot sind: `customer_document_tool_test.php` (ältere Invariante), `customer_document_send_action_test.php` und die Router-Tests (brauchen eine Datenbank), `monolith_growth_guard_test.php`.
- Sichtprüfung bei 1440 px und 390 px: Der Button reiht sich in die Aktionsleiste ein, alle Buttons sind 44 px hoch, es gibt keinen horizontalen Überlauf, und „Zurück zur Übersicht“ bleibt im Kopf. Der Sprung auf der Detailseite landet über einen echten HTTP-Server in 6 von 6 Läufen am Formular. Nachweise: `_manual/nachweise/dokument-intern-senden-button-20261126/`.
- `tests/customer_document_completion_browser_test.cjs` vergleicht die Geometrie der Bearbeitungsseite mit dem alten Stand und weicht durch den gewollten Button jetzt ab.

## Offen

- Upload durch den Nutzer und Prüfung im Zielsystem bei Mandant 1, Dokument 42.
