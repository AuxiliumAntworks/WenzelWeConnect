# Fracht-/Mautmatrix: fehlende Summenspalte im PDF

**Ergänzende Korrektur nach erneuter PDF-Meldung:** [Tatsächlicher PDF-Ersatzweg und Audit-Zeilenverweise; vier zusätzliche Upload-Dateien](frachtmatrix-paletten-maut-pdf-ersatzweg.md). Das folgende ursprüngliche Paket allein deckte diesen Pfad nicht ab.

28.10.2026 – lokal korrigiert und isoliert geprüft. Acht Laufzeitdateien im normalen Projektordner für den Nutzerupload bereitgestellt. Kein Online-Schreibzugriff; produktive Darstellung nach Upload noch offen.

## Belegte Ursache

Der geöffnete PDF-Aufruf gehört zu Angebot 806 (WEL26-00782). Lesende Prüfung des zugehörigen Tarifsets 133 und Angebotsmatrix-Snapshots 153: Der Matrixtyp ist jeweils leer, die vollständigen Formatmetadaten `version=3`, `kind=pallet_toll`, Komponenten Fracht/Maut und `price_basis=FP` sind vorhanden. Die acht betroffenen Serverdateien waren vor der Korrektur und beim abschließenden Abgleich identisch zum lokalen Ausgangsstand.

Die produktive Spalte `freight_tariff_sets.tariff_basis` erlaubt nur `PAL`, `LDM`, `KG`, `custom`. Der bisher verwendete Wert `PALLET_TOLL` wird im bestehenden nicht-strikten SQL-Modus in einen leeren ENUM-Wert umgewandelt. Genau dieses Verhalten wurde mit dem ursprünglichen ENUM in der isolierten MariaDB reproduziert. Dadurch wurde der allgemeine Zonenrenderer gewählt und die berechnete Gesamtspalte ausgelassen. Die bisherigen nativen Tests hatten die Spalte künstlich auf VARCHAR erweitert und diese Inkompatibilität nicht erfasst; diese Erweiterung ist entfernt.

## Korrektur

Die vorhandenen eindeutigen Formatmetadaten identifizieren die Matrix jetzt auch bei leerem oder `custom`-Typ. Allein passende Spaltennamen reichen ausdrücklich nicht aus. Neue Importe und Kopien verwenden den zulässigen Speicherwert `custom`; der interne Renderertyp bleibt `PALLET_TOLL`. Dieselbe Erkennung gilt in PDF-Aufbereitung, eingefrorenem Angebotsstand, Editor und Preisprüfung beim Speichern.

Jahres- und Tagespreis-PDF zeigen dadurch die bereits beauftragten vier Spalten **Lademittel | Fracht | Maut Inl. | Gesamt**. Alle 14 Zeilen einschließlich Komplettladung bleiben erhalten. Gesamt wird aus den gespeicherten Bestandteilen centgenau berechnet, ohne Multiplikation mit der Staffelmenge: unter anderem 21,84 €, 51,77 €, 87,27 € und 115,56 €. Gemeinsames Muster `pdf.table.numeric`: Preisüberschriften und Werte rechtsbündig, Gesamt fett. Bestehende Lademittelbezeichnungen, Legenden und übrige Gestaltung bleiben erhalten.

Keine Migration, Datenreparatur oder erneuter Import erforderlich. Bereits gespeicherte PDF-Dateien und Archive werden nicht überschrieben. Nach Upload eine neue PDF-Ausgabe öffnen/erzeugen; eine bereits heruntergeladene Datei ändert sich nicht.

## Uploadumfang

Diese acht Dateien gemeinsam an ihren vorhandenen relativen Pfaden hochladen:

- `app/Services/FreightMatrixPalletToll.php`
- `app/Services/FreightMatrixPalletTollStorage.php`
- `app/Services/FreightMatrixImportService.php`
- `app/Services/OfferFreightSaveService.php`
- `app/Services/FreightMatrixFormatService.php`
- `app/Services/OfferFreightPdfDataService.php`
- `app/Tenancy/TenantOfferPdfMatrices.php`
- `app/Views/offers/freight.php`

[Uploadmanifest mit SHA-256](nachweise/frachtmatrix-paletten-maut-pdf-20261028/upload-manifest.json). Tests und Nachweise sind nicht für den Server erforderlich. Vor Upload die acht vorhandenen Serverdateien sichern. Parallele Änderungen, insbesondere die Screenshotfunktion, sind kein Bestandteil dieses Korrekturpakets und wurden erhalten.

## Prüfungen und Grenzen

- Native Speicherung mit originalem ENUM: ursprüngliche sieben Zeilen, vollständige 14 Zeilen und reproduzierter leerer Alt-Typ bestanden. Import, Bearbeiten/Neuladen, Kopieren, Wiederholungsimport, Preisprüfung, gefälschte Matrixzuordnung, Angebots-/Bausteinisolation und atomarer Snapshot-Rollback geprüft.
- PDF-Prüfung für gespeicherte Typen `PALLET_TOLL`, `custom` und leer, jeweils Jahres-/Tagesvorlage: vier Spalten, 14 Zeilen, exakte Summen, rechtsbündige Preise, keine Zone-Präfixe und null Live-Datenbankabfragen. Unmarkierte benutzerdefinierte Matrix mit gleichen Spaltennamen bleibt im bisherigen Zonenformat. Nativer SimplePdf-Pfad ebenfalls abgedeckt.
- Gerenderte Jahres-/Tagesmatrix visuell geprüft. Beigefügte PDFs sind synthetische Matrixausschnitte, keine vollständigen produktiven Offerten. Der vorhandene PHP-8.5-Hinweis zu `SimplePdf::text()` bleibt unverändert.
- Parser, Vorschau-Berechtigungen, Formatnamen, KI-Entwurf, Importauswahl, Lademittel und Dock-Ansicht bestanden. Elf PHP-Syntaxprüfungen erfolgreich.
- Bestehende native Länder-/Paketmatrix-Regressionen bestanden. Eine dieser Testfixtures hat keine `audit_logs`-Tabelle und meldet zwei Audit-Warnungen; erfolgreiche Auditpersistenz ist durch diese Fixture nicht belegt.
- Zwei zusätzliche bestehende Länder-/IBC-PDF-Skripte sind wegen fehlender externer temporärer `prepared.json`-Fixtures nicht ausführbar; keine Erfolgsbehauptung für diese Skripte.
- Synthetischer Editor mit leerem Typ auf Desktop (1440 px) und Mobil (390 px) visuell geprüft: vier Spalten, bestehende mobile Zeilendarstellung und Kopf-Rücksprung erhalten. Die Editorfixture enthält zuvor testweise umgerechnete Preise und ist kein Preisnachweis der Nutzerquelle. Die PDF-Nachweise verwenden die vollständige Nutzerquelle.
- Keine neuen Routen oder Zugriffsrechte; bestehende Authentifizierung, Autorisierung, Kontext-/CSRF-Prüfungen, Transaktionen und Auditpfade erhalten. Keine neuen externen Aufrufe oder Abfragen je Matrixzeile. Beim Speichern wird die Metadatenspalte mit den bereits benötigten Typdaten gelesen; Schemaprüfung ausschließlich über den bestehenden requestbezogenen `DatabaseSchema`-Cache. Keine gemessene Performanceverbesserung behauptet.
- Sicherheits-/NIS2-Einordnung und betriebliche Zuständigkeiten aus dem ursprünglichen Arbeitspaket bleiben bestehen. Keine neue Konformitätsbehauptung. Keine Produktivangebote geändert, versendet oder freigegeben.

[Speicherprüfungen](nachweise/frachtmatrix-paletten-maut-pdf-20261028/storage.json), [Schema](nachweise/frachtmatrix-paletten-maut-pdf-20261028/column-type.json), [Jahresmatrix](nachweise/frachtmatrix-paletten-maut-pdf-20261028/annual.pdf), [Tagesmatrix](nachweise/frachtmatrix-paletten-maut-pdf-20261028/daily.pdf).

Abschlusskriterium für die offene produktive Abnahme: Nutzerupload der acht Dateien, danach neu erzeugte Jahres-/Tagesausgabe mit Gesamtspalte prüfen. Keine produktive Abnahme durch lokale Prüfungen ersetzt. Rückbau ohne Datenbankrestore; bereits gespeicherte `custom`-Matrizen und Metadaten erhalten. Ein Rückbau auf den Ausgangscode stellt die fehlerhafte allgemeine Darstellung wieder her.
