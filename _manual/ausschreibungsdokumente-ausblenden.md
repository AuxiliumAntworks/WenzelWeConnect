# Ausschreibungsdokumente entfernen und historische Nachweise erhalten

Stand: 05.10.2026. Lokal isoliert geprüft und zum Nutzerupload vorbereitet. Noch nicht hochgeladen oder produktiv abgenommen.

## Verhalten

In einer zur Bearbeitung geöffneten Ausschreibung verhindert eine vergangene Freigabe das Entfernen eines Ergebnisdokuments nicht mehr. Die bestehende Aktion „Entfernen“ legt weiterhin ausschließlich einen Eintrag in `tenant_tender_document_removals` an. Dokumentdatensatz, Datei, Uploadnachweis und historische Freigabemanifeste/Entscheidungen bleiben unverändert. Die normale Rückmeldung lautet „Dokument entfernt.“; es erscheint kein technischer Hinweis auf das Ausblenden.

Normale Benutzer sehen entfernte Dateien nicht in den Dokumentlisten und können sie auch mit einem alten direkten Dokumentlink nicht herunterladen. Aktive globale Sysadmins sehen sie in den Dokumentansichten mit dem gemeinsamen neutralen `Ui::badge` „Ausgeblendet“ und können das Original einzeln öffnen. Die Prüfung verwendet `SysadminAccess::USER_SQL` im selben SQL-Abfragestand; gesperrte Konten, Rollenentzug und Superadmin ohne Sysadmin erhalten diese Sicht nicht. Technische Betriebsfreigaben, Mandanten-/Datensatzbezüge und gewählte Rollenansicht bleiben wirksam.

Die administrative Zusatzliste wird erst nach der Bildung aller aktiven Formularaktionen ergänzt. Operative Listen, Dokumentzähler, Voraussetzungen, neue Freigaben und Gruppen-ZIPs enthalten weiterhin ausschließlich aktive Dokumente. Bereits geschützte aktuelle Freigabe-/Abgabezustände bleiben gesperrt; zuerst den vorhandenen Ablauf „Zur Bearbeitung öffnen“ verwenden. Andere vorhandene Sperren für Versionsfolgen, Archivdokumente, Antwort-/Notiz-/Preisanfragebezüge bleiben bestehen. Kein Wiederherstellen-Button und keine automatische Ausblendung vorhandener Dateien.

Die Mailzuordnung kehrt für Ergebnisdokumente jetzt zu Schritt 5 zurück, für Originaldokumente unverändert zu Schritt 2.

## Upload und Rückweg

Die fünf Laufzeitdateien stehen in `ausschreibungsdokumente-ausblenden-upload.json` mit SHA-256. Gemeinsam hochladen: zuerst `app/Tenancy/TenantTenderDocuments.php`, danach die beiden Views `app/Views/tenancy/tender-documents-guide.php` und `tender-documents.php`, anschließend `app/Http/Controller/TenantTenderDocumentController.php` und `WeMailTenderResultController.php`. Keine Migration, neue Konfiguration oder CSS-/JavaScript-Datei erforderlich. Die vorhandene Entfernungstabelle wird wiederverwendet.

Vor Austausch Serverfassungen sichern und vergleichen; die lesende FTPS-Prüfung in dieser Sitzung scheiterte am Timeout. Lokal wurden die fünf Ausgangsdateien vor Übernahme erneut verglichen, um parallele Änderungen zu erhalten. Keine Serverdatei und keine operative Datei verändert.

Rückweg: ausschließlich die gesicherten fünf Programmdateien gemeinsam zurücknehmen. Entfernungseinträge, Originaldateien und historische Nachweise erhalten; keine Datenbankrücknahme. Im vorherigen Programmstand bleiben entfernte Dateien auch für Sysadmins ausgeblendet; die Daten bleiben erhalten.

## Nachweise und offene Abnahme

- `tests/tenant_customer_tenders_mariadb_test.php` einschließlich `tests/support/tenant_tender_hidden_document_cases.php`: vollständige Suite auf einer neuen, nur über Unix-Socket erreichbaren MariaDB 10.11 mit zufälliger synthetischer Testdatenbank bestanden. CLI-Aufruf mit `php -d output_buffering=1048576`; keine Produktivkonfiguration, kein externer Versand. Entfernen/erneutes Laden, historische Daten-/Dateigleichheit, Wiederholung, atomarer Fehlerfall, aktuelle Freigabesicherung, neue Freigabe ohne versteckte Datei, ZIP-Ausschluss, falscher Mandant, Sysadmin ohne Mitgliedschaft/Grants, Kontosperre und Rollenentzug geprüft.
- `tests/tender_hidden_documents_view_test.php`, `tests/wemail_tender_result_controller_test.php` und `tests/tender_document_upload_response_test.php` bestanden. Beide Dokumentansichten, leere/aktive/ausgeblendete/gemischte Listen, Rechtezustand und korrekte Rücksprünge berücksichtigt.
- PHP-Syntax aller fünf Laufzeitdateien und Design-System-Audit bestanden. Grafikprüfung ausgeführt; 458 bestehende repositoryweite Risikosignale, keine neuen Styles oder Designvarianten eingeführt.
- Lokale Browserprüfung der Schritt-5-Ansicht auf Desktop und 390 px: Badge, lange Dateinamen, leere normale Ansicht und gesamte Uploadfläche angesehen. Separate Dokumentansicht auf 1440 px und 390 px ebenfalls angesehen; sie hat bereits eine horizontal scrollende mobile Tabelle und ein anderes Uploadlayout. Diese bestehenden Layoutabweichungen wurden nicht umgebaut. Das gemeinsame Badge ist in beiden Ansichten lesbar.
- Offen: produktiver Serverdateiabgleich und Upload durch den Nutzer; danach normales Neuladen und lesende Kontrolle des Entfernen-Buttons bei Dokument 145. Produktive Abnahme von tatsächlichem Entfernen und Sysadmin-/Normalsicht nur mit einem konkret autorisierten Datensatz. In dieser Sitzung wurde Dokument 145 weder entfernt noch ausgeblendet.
