# Fracht-/Mautmatrix: Importzeile „komplett“

**Aktueller PDF-Nachtrag:** [Korrektur der fehlenden Gesamtspalte und Uploadumfang (acht Dateien)](frachtmatrix-paletten-maut-pdf.md). Der persistente Typ ist jetzt `custom` mit eindeutigen Formatmetadaten. Die ursprüngliche Testabweichung vom produktiven ENUM ist dort berichtigt.

28.10.2026 – lokal korrigiert, isoliert geprüft und im normalen Projektordner bereitgestellt. Nicht hochgeladen oder produktiv abgenommen.

## Ursache und Korrektur

Die vollständige Nutzertabelle enthält 13 nummerierte Staffeln und „komplett“. Mit dem tatsächlich ausgelieferten, zum lokalen Stand hashgleichen Parser ließ sich die Meldung **„Zeile 15: Vier Spalten und eine Palettenanzahl wie ‚1 Pal.‘ erforderlich.“** exakt reproduzieren. Die bisherige neue Formaterkennung war auf nummerierte Palettenzeilen beschränkt.

Die Erkennung verwendet jetzt die vorhandene Komplettladungsdefinition aus `FreightMatrixShipmentTierService`. „komplett“ und „Komplettladung“ werden unabhängig von Groß-/Kleinschreibung angenommen und einheitlich als **Komplettladung** gespeichert. Keine Palettenanzahl wird erfunden: der bestehende technische Mengenmarker ist 0, die Angebotsposition bleibt mit quantity=1 unverändert. Komplettladung wird nach den nummerierten Staffeln eingeordnet. Doppelte Komplettladungszeilen und „0 Pal.“ bleiben unzulässig.

Fracht und Maut bleiben unverändert; Gesamt wird wie vereinbart berechnet. In der vollständigen Quelle werden drei Summen korrigiert: 1 Pal. **21,84 €**, 5 Pal. **51,77 €**, 12 Pal. **87,27 €**. Komplettladung: **107,89 € + 7,67 € = 115,56 €**. Keine Änderung der bestätigten Preisbasis, der vorhandenen Benutzeroberfläche oder des PDF-Layouts.

## Prüfungen

- Exakte vollständige Quelle als `tests/fixtures/freight_matrix_pallet_toll_complete.tsv`: 14 Zeilen, 28 gespeicherte Komponenten, drei korrigierte Quellsummen. Bekannte Texteingabe/KI-Vorschau ohne externen Modellaufruf, Schreibweisen, Duplikate und ungültige Mengen geprüft.
- Originale sieben und neue 14 Zeilen auf der eigenen netzwerklosen MariaDB: Import, Speichern/Neuladen, Kopieren, Wiederholungsimport, Angebotssnapshots und vollständiger Rollback bei provoziertem Snapshotfehler bestanden. Andere Angebote/Bausteine unverändert.
- Komplettladung nach Neuladen/Materialisierung und im PDF-Datensatz mit 115,56 € am Ende. Bestehendes Neu-Nummerieren und Preisumrechnen ändern ihre Bezeichnung, Mengenmarker und Preise nicht.
- Beide PDF-Vorlagenauswahlen mit 14 Zeilen geprüft und gerenderte Matrixausschnitte visuell geprüft; kein Zugriff auf aktuelle Tarifdaten. PDF-Nachweise sind synthetische Ausschnitte, keine produktiven Offerten. Unveränderter PHP-8.5-Hinweis aus `SimplePdf::text()` beim nativen Rückfallrenderer.
- Ursprüngliche Parser-/PDF-Prüfungen, Vorschau-Berechtigungsprüfung, Palettenstaffeln und Lademittelanzeige ebenfalls bestanden. Fünf PHP-Syntaxprüfungen erfolgreich.
- Kein neues Schema, keine zusätzliche Datenbankabfrage oder externe Anfrage. Bestehende Größenlimits, Berechtigungen, CSRF-/Kontextprüfungen, Transaktionen und Auditpfade unverändert. Sicherheits-/NIS2-Einordnung und betriebliche Zuständigkeiten aus dem ursprünglichen Arbeitspaket bleiben bestehen; keine neue Konformitätsbehauptung.

## Uploadumfang

Ausschließlich diese **zwei Laufzeitdateien** am bestehenden Pfad hochladen:

- `app/Services/FreightMatrixPalletToll.php`
- `app/Services/FreightMatrixPalletTollStorage.php`

[SHA-256-Uploadmanifest](nachweise/frachtmatrix-paletten-maut-komplett-20261028/upload-manifest.json), [Speicherprüfungen](nachweise/frachtmatrix-paletten-maut-komplett-20261028/storage.json), [weitere Prüfungen](nachweise/frachtmatrix-paletten-maut-komplett-20261028/tests.json), [Jahresmatrix](nachweise/frachtmatrix-paletten-maut-komplett-20261028/annual.pdf), [Tagesmatrix](nachweise/frachtmatrix-paletten-maut-komplett-20261028/daily.pdf).

Keine Migration oder zusätzliche Aktivierung. Vor Upload bestehende Dateien sichern und das Paar gemeinsam übertragen. Der vorherige Stand wurde unmittelbar vor Bereitstellung erneut lesend mit dem Server verglichen. Parallele Änderungen, insbesondere die Screenshotfunktion, sind nicht Teil dieses Pakets und wurden erhalten.

Nach Nutzerupload Import mit der vollständigen Tabelle im gewünschten Angebotsbaustein wiederholen. Kein produktiver Import/Schreibtest durch den Agenten; produktive Funktionsabnahme bleibt offen. Kein Datenbankrestore: bei Rückbau nach bereits gespeicherter Komplettladung bestehende Zeilen und die bisherige Lesefähigkeit erhalten.
