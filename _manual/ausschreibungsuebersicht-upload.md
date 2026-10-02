# Ausschreibungsübersicht – Upload und Abnahme

Stand: 02.10.2026. Lokal implementiert und geprüft, an den vorgesehenen Pfaden im normalen Projektordner bereitgestellt. Upload durch den Nutzer; noch nicht produktiv abgenommen. Entwicklungs-/Prüfpaket und Sicherungen: `/private/tmp/weconnect-tender-overview-pdf-20261002/`.

## Uploadumfang

Nur die folgenden 14 Laufzeitdateien und die Migration gehören zum Feature. `routes.php` und `detail-guide-overview.php` enthalten bereits andere Änderungen im lokalen Projekt; deren aktuellen Serverstand vor einem Upload abgleichen und parallele Arbeit erhalten. Kein pauschaler Projektupload als Teil dieses Auftrags.

- `app/Tenancy/TenantTenderOverview.php`
- `app/Http/routes.php`
- `app/Http/Controller/TenantTenderOverviewController.php`
- `app/Views/TenderOverviewPdfRenderer.php`
- `app/Views/tenders/detail-guide-overview.php`
- `app/Views/tenders/pdf/overview-styles.php`
- `app/Views/tenders/pdf/overview.php`
- `app/Services/TenderOverviewPdfService.php`
- `app/Services/TenderOverviewTimeline.php`
- `app/Services/TenderOverviewMessage.php`
- `app/Tenancy/TenantTenderOverviewDelivery.php`
- `app/Views/tenancy/tender-overview-export.php`
- `public/assets/admin/tender-overview.js`
- `public/assets/admin/tender-overview.css`

- `_database/migrations/374_tender_overview_deliveries.sql`

Handbuch: dieses Dokument, `ausschreibungsworkflow.md` und `CHANGELOG.md`. Regressionen liegen unter `tests/` und sind keine produktiven Einstiegspunkte. Keine Änderung an `vendor/`, `.env`, globalen Styles oder `public/index.php`.

## Vorbereitung und Aktivierung

1. Vorhandene Serverdateien der beiden Bestandsdateien sichern und erneut mit dem vorgesehenen Stand abgleichen. Der lesende FTPS-Abgleich konnte in dieser Sitzung wegen Datenverbindungs-Timeouts nicht abgeschlossen werden. Lokale Paralleländerungen wurden beim Paketabgleich erhalten.
2. Migration `374_tender_overview_deliveries.sql` gezielt auf der vorgesehenen Datenbank ausführen. Sie legt ausschließlich die Versandprotokoll-Tabelle mit `CREATE TABLE IF NOT EXISTS` an, verändert keine bestehenden Fachdaten und wurde wiederholt getestet. Bestehende offene Migrationen nicht ungeprüft mit ausführen. Beim allgemeinen Migrationsrunner vorher `php tools/migrate.php status` und `php tools/migrate.php migrate --dry-run` prüfen.
3. Laufzeitdateien als zusammengehörigen Stand hochladen. Voraussetzungen sind der bereits aktivierte mandantenbezogene Ausschreibungsablauf, die bestehenden Dokument-/Freigabe-/Abgabedienste, mPDF/FPDI/QR-Bibliotheken, gültige Mandanten-Einstiegsdomain sowie Grund-/Mandantendesign. Keine neuen Bibliotheken oder externen Dienste. Der bereits vorhandene Editor.js mit `editorjs-init.js`, `editor-variables.js/.css` und `EditorVariableCatalogService` wird verwendet; diese gemeinsamen Bestandsdateien werden durch das Paket nicht geändert.
4. Interner Versand nutzt ausschließlich die vorhandenen Maileinstellungen des Mandanten; kein globaler Ersatztransport. Ohne Protokolltabelle bleibt der Versand gesperrt, der reine PDF-Export ist davon unabhängig. `APP_ENV=local` sperrt echte Transporte.
5. Nach normalem Neuladen Aktionsfläche und Formulare im Zielsystem auf Desktop und Mobil prüfen; CSS-/JS-URLs müssen einen aktuellen Inhalts-Hash tragen. PDF mit leeren/gefüllten Bereichen und optionalem Anhang visuell prüfen, QR-Ziel kontrollieren. Operative Freigabe-/Abgabestände bleiben unverändert. Ein produktiver Versandtest benötigt einen konkret autorisierten synthetischen Fall und festgelegte Empfänger; er wurde hier nicht ausgeführt.

## Bedienung und Grenzen

- „PDF“: gewünschte PDF-Dokumente markieren und „PDF erstellen“ wählen. Ohne Auswahl enthält die Datei nur die Übersicht. Alle Dokumente werden mit Version und Aktualität aufgelistet; entfernte oder fremde Dokumente werden ausgeschlossen.
- „Intern senden“: berechtigte interne Benutzer per Livesuche wählen, Betreff/Nachricht im vorhandenen WeConnect-Mail-Editor ergänzen und gegebenenfalls PDF-Dokumente markieren. Über „Variablen“ lassen sich Ausschreibungsnummer, Titel, Kunde, Status, Frist, Dokumentanzahl und Dokumentliste einfügen. Höchstens 10.000 Nachrichtentextzeichen nach Auflösung; bis zu 100.000 Zeichen für die serialisierte Editorstruktur. Höchstens 20 Empfänger. Der Transport übernimmt die vorhandene Absender-/Archiv-BCC-Konfiguration des Mandanten.
- Anhänge: höchstens 100 ausgewählte PDFs, zusammen 32 MiB, insgesamt höchstens 500 Seiten; für E-Mail höchstens 20 MiB fertige PDF. Bestehende Dateiprüfungen und die Einzeldokumentgrenze gelten weiter. Verschlüsselte, defekte oder vom vorhandenen PDF-Importer nicht unterstützte Dateien brechen die komplette Erzeugung mit einem Hinweis ab. Quellseiten behalten Format/Ausrichtung und erhalten keine überlagernde Kopf-/Fußzeile. Die Seitenzählung der Übersicht bezieht sich auf die Übersicht; Quellseiten behalten ihren Inhalt.
- „Ausgang ungeklärt“: vor erneutem Versand das Ergebnis im tatsächlichen Transport/Protokoll prüfen. Ein ungeklärter Versuch kann mit Begründung als versendet oder nicht versendet geklärt werden; ein dauerhaft laufender Versuch erst nach 15 Minuten. Ein Timeout beweist nicht, dass keine Nachricht zugestellt wurde. Automatische Wiederholungen sind bewusst ausgeschlossen.
- Versandhistorie zeigt die letzten 30 Versuche mit Status, Empfängern, Betreff, Akteur und Klärungsgrund. Protokoll speichert außerdem Formularbezug, Dokument-IDs und PDF-Prüfsumme; keine zusätzliche historische PDF-Datei wird abgelegt.

## Rückweg und offene Abnahme

Bei einem Rückweg ausschließlich die beiden eigenen Ergänzungen in den Bestandsdateien zurücknehmen und die neuen Einstiegspunkte entfernen; zwischenzeitliche Paralleländerungen erhalten. Die additive Versandtabelle mit ihren Nachweisen behalten. Kein Datenbank-Restore, keine Rücknahme fachlicher Ausschreibungsdaten.

Offen: erfolgreicher Serverdateiabgleich, Nutzerupload, gezielte Migration, tatsächlich ausgelieferte Desktop-/Mobilansichten und PDF-Ausgabe sowie – erst nach konkreter Autorisierung – produktiver Testversand. Lokal bestandene Tests ersetzen diese Abnahme nicht.
