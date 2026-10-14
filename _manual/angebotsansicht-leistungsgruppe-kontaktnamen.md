# Angebotsansicht: Leistungsgruppenaktion und Ansprechpartner

Stand 08.10.2026: lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Noch nicht hochgeladen oder im Zielsystem abgenommen.

## Umfang

- In der Angebotsansicht entfällt „Empfohlener Ablauf“ einschließlich der fünf Schritte. Der bestehende Link „Leistungsgruppe hinzufügen“ steht stattdessen unter der Bausteinauswahl in „Baustein laden“. Der bisherige Link oberhalb der Bausteintabelle entfällt; der Hinweis zum Zuordnen von Bausteinen bleibt erhalten. Linkziel und bestehender neutraler Buttonstil bleiben gleich. Die Aktion erscheint weiterhin nur bei verfügbarer, bearbeitbarer Leistungsgruppenverwaltung; gesperrte und reine Leseansichten erhalten keine neue Aktion.
- Ansprechpartner des Kunden, Innendienst, Kundenbetreuer und Disponenten erscheinen in dieser Ansicht als „Nachname, Vorname“. Mehrere Personen innerhalb einer Karte werden alphabetisch nach Nachname und Vorname angezeigt. Gemeinsames Muster: `PersonNameService::listLabel()` und `sorted()` mit österreichischer Sortierung. Titel bleiben nach dem gemeinsamen Muster als Zusatz erhalten. Hauptansprechpartner-Markierung, Rollen, Abteilungen, Kontaktlinks und PDF-Hinweise bleiben an der jeweiligen Person. Gespeicherte Reihenfolgen, Zuordnungen, Stammdaten, PDFs und Versand werden nicht geändert.
- Bestehende Karten, Raster, Navigation, Rechte und Formulare bleiben erhalten. `page_back_action()` bleibt unverändert im gemeinsamen Kopf. Keine CSS-/JavaScript-Änderung, keine Migration, kein Schalter und keine neue Route.

## Upload und Rückweg

Genau drei Laufzeitdateien zusammen hochladen (Prüfsummen in `angebotsansicht-leistungsgruppe-kontaktnamen-upload.json`):

1. `app/Views/OfferContactCardRenderer.php`
2. `app/Views/offers/show.php`
3. `app/Views/offers/service-groups/toolbar.php`

Vor Upload die drei vorhandenen Dateien sichern und spätere Serveränderungen erhalten. `show.php` vor `toolbar.php` übertragen, damit während der kurzen Übergangsphase die Aktion erhalten bleibt. Rückweg über dieselben drei gesicherten Views; keine Datenbankwiederherstellung. `PersonNameService.php` ist im abgeglichenen Serverstand bereits vorhanden und gehört nicht zum Upload. Tests und Vorschauseiten nicht hochladen. Normales Neuladen lädt die serverseitige Darstellung; keine geänderten Assets zu versionieren.

## Prüfungen

- Produktive Angebotsansicht 658 lesend aufgenommen: bisheriger Link oberhalb der Bausteinliste, Ablaufhinweis in der rechten Karte, Kontaktkarten und Kopf-Rücksprung. Drei Views und gemeinsame Namensklasse vor Umsetzung und erneut vor Bereitstellung per rein lesendem SFTP-Abgleich identisch zum lokalen Ausgangsstand. Keine produktiven Daten gespeichert oder Nachrichten/PDFs ausgelöst.
- `offer_show_contacts_test.php` prüft die tatsächlich gerenderten Kontaktabschnitte: Reihenfolge einschließlich Umlauten und gleichem Nachnamen, einzelne und mehrere Kontakte, Hauptkontakt-Ersatzanzeige, Titel, verknüpfte Kontaktdaten, Kundenansichtsrecht, Hauptkontakt-/PDF-Markierungen, Leerzustand und HTML-Escaping.
- `offer_block_overview_test.php` prüft genau einen Link an der neuen Stelle mit unverändertem Angebotsbezug, entfernten Ablauftext sowie gesperrte, reine Lese-, leere und nicht verfügbare Gruppenansichten. Bestehende Bausteine, Aktionen und Rücksprung bleiben in der Regression erhalten. `person_name_lists_test.php` und `offer_block_overview_test.js` bestanden. PHP-Syntax der drei Views und des neuen Tests bestanden.
- Bestehender Test `offer_multiple_dispatchers_test.php` bricht bereits im unveränderten Projektstand an seiner überholten Quelltextannahme `return $stmt->fetchAll() ?: [];` ab; die Aufbereitung wird inzwischen an `OfferContactDepartmentService` delegiert. Dieser unabhängige Testdefekt wurde nicht umgebaut. Seine beiden erwarteten Anzeigetexte wurden dem beauftragten Namensformat angepasst. Der neue Verhaltenstest deckt die geänderte Kartenausgabe direkt ab. Keine Aussage über eine vollständig bestandene Gesamttestsuite.
- Isolierte synthetische Desktop-/Mobilvorschau (1440/390 px): gesamte Kontaktfläche mit vier Kundenkontakten, drei Disponenten, langem Funktionstext, Titel und Warnhinweis; mobile Ausgangsansicht gegengeprüft. Kartenraster und Kontaktinformationen erhalten, kein horizontaler Kontaktüberlauf. Button unter Bausteinauswahl und vorhandener Trennlinie visuell geprüft, 44 px hoch und bei 390 px vollständig lesbar. Gemeinsamer Kopf-Rücksprung mobil geprüft und in allen Renderzuständen genau einmal vorhanden. Keine fachlichen Schreibtests erforderlich, da nur die Anzeige geändert wird.
- Grafikrichtliniencheck ausgeführt: bestehende Hinweise auf große Radien in unberührten Notiz-/Ablehnungsdialogen von `show.php`; keine neue lokale Gestaltung. Diese Bereiche bleiben außerhalb des Auftrags. Keine pauschale Designkonformität behauptet.

Offen: Nach Nutzerupload die tatsächlich ausgelieferte Angebotsansicht normal neu laden und beide Änderungen einschließlich Linkziel und Desktop/Mobil prüfen. Die produktive Abnahme ist noch nicht erfolgt.
