# Angebots-Matriximport: fehlende Zonenmodelle automatisch anlegen

Stand: 08.10.2026. Lokal geprüft und für den Nutzerupload bereitgestellt; Upload und produktive Abnahme offen.

Die Option „neu anlegen, wenn nicht gefunden“ samt POST-Auswertung, vorgeschalteter Aktivierungsprüfung und Entwurfswert entfällt im Excel-Import der Angebotsfrachtmatrix. Der vorhandene transaktionale Import sucht weiterhin ein passendes zentrales Modell anhand seiner bisherigen Standort-/PLZ-Logik und legt es andernfalls an. Alte bereits geöffnete Formulare funktionieren unabhängig vom früheren Checkboxwert. Sonstige Eingabeprüfungen, Importbestätigung, Zustands-/Berechtigungsprüfungen und Speicherwege sind unverändert. Kein Umbau der separaten zentralen Tarifmatrixverwaltung.

Der vorhandene Rücksprung „Zurück zum Angebot“ steht gemäß dem globalen Rücksprungauftrag über `page_back_action()` im gemeinsamen Seitenkopf; Ziel und Beschriftung bleiben erhalten. Der bisherige Hinweis auf die notwendige Checkbox wurde durch die tatsächliche automatische Zuordnung ersetzt. Keine CSS-/JS-Änderung und keine neue Asset-Version notwendig.

## Upload und Rückweg

Nur diese zwei Laufzeitdateien aus dem normalen Projektordner in dieser Reihenfolge hochladen:

1. `app/Services/OfferFreightSaveService.php`
2. `app/Views/offers/freight.php`

Vorher beide Serverdateien sichern. Service zuerst bereitstellen, damit die neue Ansicht nie auf die alte Checkboxpflicht trifft. Keine Migration oder zusätzliche Aktivierung. Die Dateien enthalten auch die bereits vorhandenen parallelen Projektänderungen; diese wurden erhalten. Die Paketliste steht in `zonenmodell-automatische-neuanlage-upload.json`. Ein Projekt-Gesamtupload wird dadurch nicht begrenzt.

Rückweg bei Bedarf: bisherige View zuerst, dann bisherigen Service wiederherstellen. Bereits neu angelegte Modelle bleiben gültige Katalogdaten; kein Datenbank-Restore oder Löschen dieser Modelle.

## Prüfungen

- Vor Umsetzung und unmittelbar vor Bereitstellung vier produktive Dateien ausschließlich lesend per SFTP mit dem lokalen Ausgangsstand verglichen: beide Uploaddateien sowie `FreightMatrixImportService` und `ZoneModelService`; identisch.
- Isolierte Arbeitskopie `/private/tmp/weconnect-zone-auto-20261008`; keine produktiven Schreibtests.
- Neuer Request-Regressionstest mit realem `OfferFreightSaveService`, synthetischer SQLite-Datenbank und isolierten Speicherpartnern: fehlender/alter/leerer Checkboxwert, automatische Neuanlage innerhalb der Transaktion, Rollback, erhaltene Rohdaten im Fehlerentwurf, ungültige Eingaben.
- Bestehender nativer MariaDB-Test ausschließlich in markierter, netzwerkloser synthetischer Datenbank: tatsächliche Neuanlage/Wiederverwendung, Speichern/Neuladen, 36 unveränderte Preise, PLZ-Zuordnungen, wiederholter Import und ungültige Daten. Testdatenbank anschließend entfernt.
- Syntax, Matrixservice-, Navigations- und Monolithauslagerungsregression bestanden.
- Tatsächlicher betroffener Viewabschnitt einschließlich vollständigem Importformular und gemeinsamer Headerausgabe in synthetischer Seitenhülle bei 1440 und 390 px vor/nach Änderung gerendert. Leere/befüllte Felder, langer Absenderort, gleiche Formularwerte und numerisch gleiche relative Positionen/Größen der übrigen Eingabefelder geprüft. Kein Seitenüberlauf; genau ein erreichbarer Rücksprung im Kopf. Screenshots im isolierten Arbeitsordner unter `visual/`.
- Design-Audit ausgeführt: 468 bestehende repositoryweite Risikosignale; keine neuen Styles ergänzt. Die vorhandene fünfspaltige Desktop-Einteilung, ältere Aktionsfläche und bestehende Importdarstellung wurden erhalten. Allgemeine Richtlinienkonformität wird nicht behauptet; ein umfassender Formular-/Editor-/Accordion-Umbau gehört nicht zu diesem Auftrag.

## Offene Abnahme

Nach Nutzerupload die tatsächlich ausgelieferte Seite normal neu laden und Desktop/Mobil prüfen: keine Checkbox, Rücksprung im Kopf, automatische Zuordnung/Neuanlage. Kein vollständig angemeldeter Produktivablauf oder erneuter Rollenmatrix-Test durchgeführt. Produktive Import-/Schreibtests nur mit konkret autorisiertem Testangebot. Die übrige Frachtmatrixseite außerhalb des geänderten Kopf-/Importbereichs wurde nicht neu visuell abgenommen.

Regression: `php tests/offer_freight_automatic_zone_test.php` und `node tests/offer_freight_automatic_zone_browser_test.js`. Für den optionalen Vorhervergleich `ZONE_BASELINE_ROOT` auf eine gesicherte Ausgangskopie setzen; Bilder optional über `ZONE_VISUAL_DIR`. Die native Speicherprüfung verwendet `tests/freight_matrix_europallet_storage_test.php` und deren dokumentierte lokale Testinstanz.
