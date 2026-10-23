# Kundendokumenteditor: doppelte Variablenbedienung entfernt

Stand 20.10.2026: Lokal geprüft und im Projektordner für den Nutzerupload bereitgestellt; noch nicht auf dem Zielsystem geprüft.

## Änderung und Bestandsschutz

Unter dem Brieftexteditor sind die neun separaten Variablenbuttons und der lange Hinweis zu verfügbaren Variablen entfernt. Die gemeinsame Schaltfläche „{ } Variablen“ in Jodit bleibt über `EditorVariableCatalogService::attributes('document')` und `WenzelEditorVariables.jodit` angebunden. Variablenkatalog, gespeicherter Brieftext, PDF-Ersetzung, Tabelle, Quellcode, Anlagen, Formularaktionen, Berechtigungen und Dokumentversionen bleiben unverändert. Der zu den entfernten Buttons gehörende Klickcode ist entfernt; keine zusätzliche Runtime-Datei wird benötigt.

Die beauftragte Entfernung entspricht dem bestehenden Muster aus `_docs/grafik-und-designregeln.md`, Abschnitt „Textarea-Felder: Editor und Variablenauswahl“: Editor und genau eine Variablenauswahl bleiben vorhanden. Rücksprung über `page_back_action()` im gemeinsamen Seitenkopf bleibt erhalten. Keine Änderung am übrigen Design.

## Prüfung und Übergabe

- Server-View vor der Änderung lesend mit dem Projektstand verglichen: SHA-256 `5ade2dd0fc476213ad5be0cb81dba0ec28b71670f9ca399fbf91ce91baa8d9d7` (20.10.2026, 10:40 UTC). Keine produktive Schreibprüfung.
- Isolierter Browser mit synthetischem Brief: Die zusätzliche Buttonleiste und der Hinweis fehlen, die Jodit-Schaltfläche ist einmal vorhanden und öffnet den Katalog mit 35 Variablen. `{document.number}` wurde an der Cursorposition eingefügt, gespeichert und neu geladen. Der Brieftext und die Tabellen blieben erhalten.
- Desktop und 390-px-Mobilansicht visuell geprüft; kein zusätzlicher Seitenüberlauf. „Zurück zur Übersicht“ steht jeweils einmal im Kopf. PHP-Syntax und `git diff --check` bestanden.
- Der ältere Sammeltest `tests/customer_document_tool_test.php` stoppt weiterhin an der unveränderten Erwartung eines Leads-Dokumentmenüs. Seine Editor-Erwartungen wurden auf die verbleibende gemeinsame Variablenauswahl angepasst; die isolierte Browserprüfung belegt diese Funktion. Dieser unabhängige Menübefund ist keine Abnahme des Sammeltests.

**Uploadumfang:** Nur `app/Views/documents/edit.php` an seinem relativen Pfad hochladen. Kein SQL und keine Aktivierung; normales Neuladen genügt. Vor Upload den Serverstand der View erneut vergleichen und die bisherige Datei sichern. Rückweg: gesicherte View wiederherstellen. Kein vollständiger Projektordner-Upload wegen paralleler Änderungen. Produktive Darstellung und Bedienung nach Upload noch prüfen; vorhandenes Dokument 29 wurde vom Agenten nicht geändert.

Keine neuen Eingaben, externen Aufrufe, Datenbank- oder Dateizugriffe im Ablauf. Die bestehenden Sicherheits-, Mandanten- und Integritätsprüfungen bleiben unverändert. Im betroffenen Umfang wurden UI-Integrität und Funktion geprüft; daraus folgt keine Aussage über eine NIS2-Konformität. Betriebs- und Meldeprozesse stehen in `_manual/07-sicherheit-und-notfall.md`.
