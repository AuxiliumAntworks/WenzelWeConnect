# Teilladung Lade- und Entladezeiten – 05.10.2026

Status: lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Noch nicht hochgeladen oder produktiv abgenommen.

## Änderung und Umfang

Neu angelegte Stückgut-/Teilladung-Relationen erhalten je Abhol-/Zustelladresse dieselben optionalen mehrzeiligen Zeitfelder wie Komplettladung. Die dynamische Adressvorlage verwendet dafür die bestehende View `offers/price-request-address-hours`. Beschriftungen, Gestaltung und Speicherformat bleiben gleich. Bereits geladene Teilladung-Relationen verwendeten die gemeinsame Komponente zuvor bereits. Keine Änderung von PDF, Berechtigungen, Komplettladung oder Geschäftsregeln.

Ausdrückliche Nutzerentscheidung am 05.10.2026: „Genau so wie in Komplettladung“. Für diese Zeitfelder gilt damit die bestätigte Ausnahme von der Editor-/Variablenauswahlvorgabe; `data-editorjs="off"` bleibt wie bei Komplettladung bestehen. Das bestehende Komplettladung-Feldmuster bleibt einschließlich seiner Anordnung erhalten.

## Upload

Einzige geänderte Laufzeitdatei: `app/Views/offers/block-edit.php`. Bestehende Abhängigkeit: `app/Views/offers/price-request-address-hours.php` (bereits für Komplettladung eingesetzt, unverändert). Keine Migration, kein Aktivierungsschalter und keine geänderten externen CSS-/JS-Assets. Die geänderte Vorlage wird direkt mit dem PHP-Dokument ausgeliefert.

Vor Upload Serverdatei sichern und zwischenzeitliche Änderungen vergleichen; vollständig übertragen und möglichst atomar ersetzen. Der ausgelieferte Teilladung-JavaScript-Abschnitt wurde lesend geprüft und zeigte die fehlenden Zeitfelder. Ein vollständiger FTPS-Dateiabgleich war wegen fehlgeschlagener Zertifikatsprüfung nicht möglich; die Prüfung wurde nicht umgangen. Lokale Ausgangsdatei vor Bereitstellung unverändert, parallele Änderungen im Projekt erhalten.

Nach dem Nutzerupload normales Neuladen, neue Teilladung-Relation und weitere Abhol-/Zustelladresse auf Desktop/Mobil lesend kontrollieren. Produktives Speichern nur an einem ausdrücklich freigegebenen Testfall. Rückweg über die gesicherte PHP-Datei; gespeicherte Zeiten bleiben im vorhandenen JSON-Format erhalten, kein Datenbank-Restore.

## Prüfungen

- PHP-Syntax; bestehende Angebotsbaustein-Struktur-, Fracht-SPOT- und Adresszeitenregressionen erfolgreich.
- Neue Regression der gerenderten dynamischen Teilladung-Vorlage: beide Zeitfelder, eindeutige Feldnamen, weitere Stopps und gleiche Textarea-Konfiguration wie Komplettladung.
- Neuer isolierter SQLite-Snapshot-Test über den vorhandenen POST-Normalisierer und Gruppierung: Teilladung, Stückgut, Komplettladung, mehrere Stopps, leere/mehrzeilige Angaben und Sonderzeichen bleiben erhalten. Kein vollständiger produktiver Controller-/Berechtigungstest.
- Lokale Browserprüfung bei 1440 und 390 px: neue Relation, Leerzustand, mehrzeilige Zeiten, lange Firmenbezeichnung, zusätzliche Abholstelle, Duplizieren und korrekte Feldzuordnung. Gesamte Formularfläche visuell angesehen, Zeitfelder ohne Überlagerung oder horizontalen Überlauf. Formular-POST mit fachlich befüllter Relation und erneute Anzeige erhält beide Zeiten. Die Testfixture nutzt den vorhandenen Normalisierer; produktive Daten wurden nicht geändert.
- Design-System-Audit erfolgreich. Grafikcheck: 467 Risikosignale im Gesamtbestand; keine neuen Styles ergänzt. Keine pauschale Konformitätsaussage für unberührte Bestandsbereiche.

Offen: Server-Dateiabgleich sowie tatsächlich ausgelieferte Desktop-/Mobilansicht nach Nutzerupload. Abschlusskriterium: beide Felder auch bei neu hinzugefügter Teilladung-Relation vorhanden; Speichern/Wiederladen an freigegebenem Testfall bestätigt.
