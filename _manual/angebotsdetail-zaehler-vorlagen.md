# Angebotsdetail: Zähler und Bausteinvorlagen

Stand 07.10.2026: Dokument-/Archiv-/Download-Protokollzähler und Bausteinvorlagen in `TenantOfferShowOverview` isoliert geprüft und im normalen Projektordner zum Nutzerupload bereitgestellt. **Noch keine Routenanbindung oder Aktivierung.** Die vollständige Detailanbindung (OP-008) bleibt offen. Der bestehende Produktivablauf und seine Oberfläche werden durch den Agenten nicht geändert.

## Erhaltener Datenvertrag

Die vorhandenen Variablen `offerDocumentCount`, `offerPdfArchiveCount`, `offerPublicPdfAccessCount` und `tpls` werden in derselben schreibgeschützten Momentaufnahme wie Angebotskopf und Kontakte gelesen. `OfferDetailSupplementService::data()` bleibt Quelle für Dokumentanzahl, Vorlagenfelder, Reihenfolge und Positionsanzahl; `OfferPublicDownloadService::count()` bleibt Quelle für Protokollanzahl. Die Vorlagen werden anschließend über die gemeinsame `TenantOfferResources` auf Eigentum oder ausdrückliche Freigabe beschränkt. Fremde und nicht zugeordnete Vorlagen erscheinen nicht. Inaktive Vorlagen bleiben wie bisher ausgeschlossen; Freigabeentzug wirkt beim nächsten Abruf. Keine Vorlagenkopie, Ressourcenzuordnung oder Migration erfolgt automatisch.

Der Archivzähler erhält ausdrücklich die bestehende Regel: Dokumenttyp PDF und nichtleeres Datenbankfeld `archive_event` im Sinne von `IS NOT NULL`. Auch historische Einträge mit `is_immutable=0` zählen wie bisher. Der Zähler verleiht kein Downloadrecht; die bestehenden Archiv-/Download-Endpunkte behalten ihre eigenen Integritätsprüfungen. Die spätere vollständige Archivansicht muss weiterhin gegen historische Daten abgenommen werden.

Die drei Zähler sind getrennt an `documents.view`, `archives.view` und `download_log.view` gebunden. Ohne das jeweilige Recht wird nur dessen Zähler mit 0 geliefert. Der übergeordnete Angebots-/Mandanten-/Objektzugriff bleibt erforderlich. Aktiver globaler Sysadmin ohne Mitgliedschaft und trotz persönlicher Verweigerungen ist zugelassen; Kontosperre und Rollenentzug bleiben wirksam. Die spätere View-Anbindung muss Buttons und Zielaufrufe an dieselben Rechte binden; die Datenaufbereitung allein aktiviert keine Aktion.

## Prüfung

- Sechs Serverdateien vor und nach der Umsetzung ausschließlich per SFTP gelesen; Referenzstand unverändert. Drei Referenzklassen entsprechen bis auf ihren Klassennamen exakt dem Servercode.
- Fünf native Bestandsvergleiche: noch unvollständiges optionales Schema, leere Daten, verschiedene Dokumenttypen/Archivstände mit historisch nicht unveränderlichem PDF, fehlende Archivspalte und fehlende Vorlagen-Positionstabelle. Gleichheit der vollständigen zurückgegebenen Zähler-/Vorlagendaten nachgewiesen.
- Eigene/fremde Angebote, fremde/nicht zugeordnete/inaktive/freigegebene/wieder entzogene Vorlagen, Vorlagenreihenfolge und Positionszahl geprüft. Die fremde Vorlage kann auch dann nicht erscheinen, wenn sie vor eigenen Vorlagen sortiert wäre.
- Die drei Leserechte einzeln entzogen; jeweils nur der betreffende Zähler wird unterdrückt. Sysadmin ohne Mitgliedschaft mit drei ausdrücklichen Verweigerungen, gesperrter Sysadmin und Rollenentzug geprüft.
- Zwei Datenbankverbindungen ändern Dokumentbestand und Vorlagenfreigabe gleichzeitig. Der laufende Abruf zeigt geschlossen den alten Stand, der nächste Abruf geschlossen den neuen Stand. Keine Datenänderung durch die Aufbereitung.
- Elf bisherige Stammdaten-/Versionsvergleiche, sieben Ansprechpartnervergleiche und die vorhandene native Angebots-Workflowkette bestehen. Isolierte MariaDB 10.11 ohne Netzwerk/Ereignisjobs, ausschließlich synthetische Daten; sieben PHP-Dateien syntaktisch geprüft.
- Wissensgraph nicht erreichbar (`Transport closed`); abgegrenzte Quelltextanalyse verwendet.

Keine View-, CSS-, JavaScript- oder PDF-Änderung. Keine neue Browser-, Desktop-/Mobil- oder Produktivabnahme. Prüfbericht: `_docs/mandantenfaehigkeit/angebotsdetail-zaehler-vorlagen-2026-10-07.json`; lokale Evidenz: `/private/tmp/weconnect-offer-supplement-4l0fqukh/evidence/`.

## Upload und nächste Schritte

Delta: **`app/Tenancy/TenantOfferShowOverview.php` ersetzen.** Sechs Testdateien und Dokumentation gehören zum Nachweis. Kumulativer Uploadumfang/Abhängigkeiten: `_manual/angebotsversand-backend-upload.json`. In diesem Delta keine Migration, keine Einstellung und keine Aktivierung. Den Upload startet der Nutzer. Bereitstellung bedeutet weder tatsächlichen Upload noch produktive Abnahme.

Vor Routenanbindung bleiben die historische Tagespreis-Disponentenentscheidung, vollständige Positionen/Bausteine/Fracht samt Prüfung, Kommentare/Notizen, Katalogpflege und weitere Detailaktionen offen. Bereits vorbereitete Dienste erst im vollständigen Bestandskoordinator integrieren; anschließend unveränderte Gesamtansicht, Rechte, Formulare und Zielsystem abnehmen. Nicht vorzeitig allein die View austauschen.

Rückweg vor Anbindung: vorbereitete Klasse ungenutzt lassen oder ausschließlich den gesicherten bisherigen Dateistand wiederherstellen. Keine Datenbank-Rücksicherung.
