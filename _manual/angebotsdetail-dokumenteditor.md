# Dokumentdetail: bestätigter Editor und eindeutiger Rücksprung

Stand 16.10.2026: isoliert lokal geprüft, drei Laufzeitdateien im Projektordner zum Nutzerupload bereitgestellt. Kein Upload oder produktiver Schreib-/Versandtest durch den Agenten. Die tatsächlich ausgelieferte neue Oberfläche ist noch nicht abgenommen; die Angebots-Mandantenumschaltung bleibt gesperrt.

## Bestätigter Umfang

Nutzerentscheidungen vom 16.10.2026 umgesetzt: Ausschließlich die doppelte Aktion „Zur Übersicht“ unter „Ablage“ entfällt. Der vorhandene Rücksprung mit gleichem Ziel `/system/documents` und gleicher Beschriftung bleibt über `page_back_action()` im gemeinsamen Kopf erhalten. Kommentar und beide Nachrichtenfelder verwenden den bestehenden Angebots-E-Mail-Editor (Editor.js) und die gemeinsame Variablenauswahl. Vorhandene Aktionen, Statusbedingungen, Empfängerfelder, Prüfer-/Downloadhistorie und Dokumentinformationen bleiben erhalten.

Gemeinsame Muster: `page_back_action()`/Header, `editorjs-init.js`, `editor-variables.js`/CSS und `EditorVariableCatalogService`. Keine neue Editorabhängigkeit, keine neue externe Runtime-URL und keine CSS-/JavaScript-Änderung. Die bestehenden Assets werden bereits durch den gemeinsamen Layoutpfad geladen und mit Inhaltsversionen eingebunden; sie wurden einschließlich Editor-Bibliotheken gegen den Server abgeglichen.

`CustomerDocumentActionText` übernimmt ausschließlich ausdrücklich markierte neue Formulare. Editorabsätze, Zeilenumbrüche, Überschriften und verschachtelte Listen werden vor dem bestehenden Controllerablauf in Klartext überführt; nummerierte Listen behalten Nummern und Startwert, Checklisten ihren Zustand. Kommentare werden als Text gespeichert und aus der Datenbank wieder gelesen; bestehende Versand-/Verlaufsausgabe bleibt escaped. Alte offene Formulare ohne Marker behalten ihre bisherige Verarbeitung, einschließlich wörtlicher Variablen und JSON-Texte.

Die Variablenauswahl enthält nur durch die vorhandenen Dokument-Templatewerte belegte Angaben aus dem geöffneten Dokument, etwa Kunde, Ansprechpartner, Angebot, Dokumentnummer/-datum und Absenderunternehmen. PDF-Seitenumbrüche, nicht vorhandener Ort und Benutzer-/Signaturwerte ohne eindeutigen Eingabekontext werden nicht angeboten. Variablen werden einmalig nach der Textkonvertierung ersetzt; eingefügte Kundenwerte bleiben wörtlicher Text und werden nicht erneut als Variable oder HTML interpretiert. Unbekannte manuell eingegebene Platzhalter bleiben unverändert. Es entsteht keine neue Datenabfrage oder Erweiterung des zugänglichen Personenkreises.

Unbrauchbare Editorblöcke und leere neue externe Pflichtnachrichten werden vor Freigabe oder Transport abgewiesen. Der bestehende Controller verwendet weiterhin seine vorhandenen Status-/Empfänger-/CSRF-Prüfungen und Fehlerrückmeldung. Dieses Paket ändert keine Rechte und aktiviert keinen Mandantenpfad.

## Prüfungen und Grenzen

Nachweise unter `_docs/pruefnachweise/angebots-dokumenteditor/`:

- 24 Browserfälle mit echtem Chrome bei 1440 und 390 px: vollständige Ansicht für alle sechs Status, lange Inhalte, Upload-Dokument, initialisierte Editoren, Variablenauswahl, getrennte Freigabe-/Ablehnungsbuttons, interne/externe Nachrichten und leere Pflichtnachricht. Alle unveränderten Felddefinitionen, Optionen, Aktionen und historischen Texte vor/nachher verglichen; gemeinsamer Kopf pixelgleich. 16 vollständige Vorher-/Nachherbilder für die relevanten Formularzustände.
- 34 Prüfungen des echten Controllers mit synthetischer lokaler MariaDB: alte/neue Formulare, Kommentar speichern/wiederlesen und Historie, externe/interne Mailtexte und Empfänger sowie Fehler vor Statusänderung/Transport. Absenderanbieter und Mailtransport im Test abgefangen; keine Nachricht wurde versendet. Kein Nachweis eines vollständigen authentifizierten Mandanten-HTTP-Aufrufs.
- 19 Text-/Variablenprüfungen; bestehender Variablenkatalogtest und 40 signierte Dokumentformularprüfungen bestanden. Zehn PHP-Syntaxprüfungen und gezielte strenge Design-System-Prüfung bestanden. Grafikprüfung vorher/nachher mit denselben 468 bestehenden Risikosignalen, keine neuen Signale.
- Zehn Serverreferenzen vor der Änderung sowie diese und sieben gemeinsame Design-/Editorassets vor Übergabe ausschließlich lesend projektgleich abgeglichen.

Äußere Anwendungsnavigation und Anmeldung werden von der synthetischen Browservorschau nicht abgebildet. Produktive Abnahme nach Nutzerupload bleibt erforderlich: normales Neuladen, vollständige Initialisierung der drei Editorzustände, Desktop/Mobil, Anzeige und ein konkret autorisierter fachlicher Testfall; keine ungefragten Echtentscheidungen oder Nachrichten.

**Bestehende mobile Abweichung:** Die historische Prüfertabelle reicht bei 390 px über ihre sichtbare Kartenfläche; insbesondere der Zeitpunkt wird abgeschnitten. Vorher und nachher gleich. Kein Tabellenumbau im genehmigten Umfang; keine uneingeschränkte Layoutabnahme. Separates Abschlusskriterium: konkreten Tabellenumfang genehmigen lassen und danach historische Spalten vollständig mobil erreichbar machen, Desktopdarstellung und Zielstand erhalten. Die Editorflächen und der Kopf-Rücksprung sind lokal erreichbar und geprüft.

## Uploadreihenfolge und Rückweg

Exakte Prüfsummen und Reihenfolge: `angebotsdetail-dokumenteditor-upload.json`.

1. `app/Services/CustomerDocumentActionText.php` neu bereitstellen.
2. `app/Http/Controller/CustomerDocumentController.php` bereitstellen; er akzeptiert alte und neue Formulare.
3. `app/Views/documents/show.php` zuletzt bereitstellen.

Alle drei Dateien gehören zusammen. Keine Migration und keine Aktivierungseinstellung. Die unveränderten gemeinsamen Editor-/Designassets müssen vorhanden sein; ihr geprüfter Serverstand steht in den Nachweisen. Keine pauschalen Ordneruploads. Zwischenzeitliche Serveränderungen vor einem späteren Upload erneut vergleichen und betroffene Dateien sichern. Der Nutzer startet den Upload.

Kompatibler Rückweg bei einem Oberflächenproblem: nur die vorherige View wiederherstellen; Controlleradapter und neuer Dienst bleiben erhalten, damit bereits geöffnete Editorformulare weiterhin korrekt als Text verarbeitet werden. Ein sofortiges Zurücksetzen des Controllers auf einen Stand ohne Adapter kann aus noch offenen neuen Formularen rohe Editordaten speichern und ist deshalb kein geeigneter Rückweg. Keine Abmeldung oder Verlust offener Eingaben als Einführungsweg; keine Datenbankrücksicherung und kein Umschreiben historischer Kommentare.

## Mandantenarbeit und Betrieb

Die neue gemeinsame Datenmomentaufnahme und die vier transaktionalen Mandanten-Statusaktionen aus den Vorpaketen sind weiterhin nicht an die vollständige Detailroute angeschlossen. Ebenso offen: transaktionale Prüfanforderung, aktuelle Empfängerprüfung beim Schreiben, Bearbeiten/Wiederherstellen, dauerhafter interner/externer Versandschutz und öffentliche Datei-/PDF-Integrität. Die bestätigten Sysadmin- und Empfängerentscheidungen gelten weiter. Vorhandene Personenauswahl wird in diesem reinen Editor-/Rücksprungpaket nicht umgebaut.

NIS2-bezogener Nachweis im betroffenen Umfang: kompatible Einführung trotz offener Formulare, sichere Text-/HTML-Grenze, keine neue Abhängigkeit oder Secrets, Fehler vor Status-/Versandfolgen und geprüfter Rückweg. Berechtigungen, Geräteprüfung, Protokollierung und Backupverfahren bleiben unverändert. Quellenstand und rechtliche Einordnungsgrenzen vom 16.10.2026 in `angebotsdetail-dokumentfreigabe-widerruf.md`; Betriebszuständigkeiten und Vorfallprozesse in `07-sicherheit-und-notfall.md`. Keine neue rechtliche Einstufung oder NIS2-Konformitätsbehauptung.
