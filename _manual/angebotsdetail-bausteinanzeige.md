# Angebotsdetail: Bausteinanzeige und Nummerierung

Stand 07.10.2026: Die vollständige Datenprojektion der geladenen Bausteine (`blockInstances`) einschließlich sichtbarer Nummerierung und Reihenfolge ist im vorbereiteten `TenantOfferShowOverview` isoliert geprüft. **Noch keine Routenanbindung oder Aktivierung.** Die auswählbare Einzelbausteinbibliothek und die allgemeine Vollständigkeitsprüfung stehen weiter aus; die vollständige Angebotsseite ist noch nicht abgenommen.

## Verhalten

Die bestehenden SQL-Felder/Aliase der Bausteinanzeige, Aktivierungsfilter und beide historischen Editorschema-Varianten bleiben erhalten. Gespeicherte Inhalte werden weder ersetzt noch neu aus Bibliotheksdaten erstellt. Gelöschte Bibliothekseinträge lassen die bisherige Anzeige gespeicherter Instanzen mit leeren Bibliotheksaliasen bestehen; vorhandene Bibliothekseinträge benötigen Eigentum oder ausdrückliche Mandantenfreigabe. Inaktive Bibliothekseinträge bleiben für ihre gespeicherten Instanzen wie bisher lesbar.

`OfferBlockOrderingService::prepareInstances()` und `sortInstances()` erhalten einen optionalen ausdrücklichen `OfferStructureLayout`. `OfferStructureService::adminNumberMapForSuperblock()` erhält denselben optionalen Kontext. Ohne diesen Parameter bleibt der bisherige Aufrufweg erhalten. Die neue Bausteinanzeige übergibt ausschließlich vorher autorisierte Regeln; die Nummerierung ruft dadurch keine globale Regelpflege auf. Nummerierung, Gruppenzuordnung, historische Kindlisten, Sortierung, Deckblatt-/Einleitungsausnahmen und Karten-/Tabelleninhalt bleiben beim vorhandenen Algorithmus.

Die zuvor private Regelaufbereitung aus `TenantOfferAutomaticStructure` wurde unverändert in `TenantOfferStructureRules` übernommen und wird von Pflege und Anzeige gemeinsam verwendet. Ihr neuer öffentlicher Abruf verlangt eine bestehende Transaktion. Sie normalisiert Hierarchie und Reihenfolge nur im Speicher und erhält historische Standardrückfälle ausschließlich für ausdrücklich zugeordnete Regeln. Ein fehlender Grant darf keine globalen Standardrechte erzeugen. Die automatische Strukturpflege bleibt an ihr bestehendes Bearbeitungsrecht und ihre Sperr-/Transaktionsprüfungen gebunden.

Die Bausteinanzeige liefert `blocksReady`, `blockEditorReady`, `blockTemplatesReady` und `blockErrors`. Nicht freigegebene Bibliotheks-/Strukturbezüge führen zu einem Abschnittsfehler und keiner teilweise offengelegten Bausteinliste. Die spätere Seitenkoordination muss `blockErrors` in den bestehenden Abschnittsfehlerweg aufnehmen; keine Sendefähigkeit aus bloßer Anzeigenbereitschaft ableiten.

## Nachweis

- Acht aktuelle Serverdateien ausschließlich per SFTP vor/nachher gelesen. Sieben Referenzen blieben unverändert. `TenantOfferShowOverview` wurde zwischenzeitlich vom früheren Zähler-/Vorlagenstand auf exakt den bereits bereitgestellten Positionsstand aktualisiert; abschließender Serverhash entspricht der Arbeitsbasis dieses Pakets. Keine fremde Änderung überschrieben, kein Upload durch den Agenten.
- Neun native Vergleiche der vollständigen Bausteinprojektion und der Nummern-/Gruppenabbildung: leer, Standard mit mehreren Überbausteinen, historische Kindlisten, veralteter fremder Parent-Verweis ohne fremde Datenübernahme, manuelle Rangfolgen, gelöschte Bibliotheksquelle, inaktive Bibliotheksquelle, inaktive eigene Standardregel und älteres Editorschema. Gespeicherte Inhalte/Nummern sowie Regel-/Katalogtabellen bleiben beim neuen Lesen unverändert.
- Zwei zusätzlich eingefrorene Referenzklassen entsprechen bis auf den Klassennamen dem Servercode. Vollständige Nummernabbildung einschließlich Beschriftungen sowie altes Standardsortierverhalten verglichen.
- Bibliotheks- und Strukturregel-Eigentum, ausdrückliche Freigabe und Entzug geprüft. Keine ungeprüften globalen Regeln als Ersatz.
- Gleichzeitige Änderung von Angebotsinhalt und Bibliotheksname über eine zweite Datenbankverbindung: aktueller Abruf geschlossen alt, nächster Abruf geschlossen neu. Sysadmin ohne Mitgliedschaft, Kontosperre und Rollenentzug geprüft.
- Die automatische Strukturpflege besteht weiterhin neun native Bestandsvergleiche einschließlich Rollback/Freigabeentzug. Fünf zusätzliche Testprogramme für Sortierung, Nummerierung, Hierarchie, Kontaktgruppen und PDF-Struktur bestehen. Die vorhandenen elf Kopf-/Versions-, sieben Kontakt-, fünf Zähler-/Vorlagen- und acht Positionsvergleiche sowie Angebots-Workflowkette bestehen ebenfalls.
- Zehn PHP-Dateien syntaktisch geprüft. Ausschließlich eigene socketgebundene MariaDB 10.11 ohne Ereignisjobs und synthetische Daten. Wissensgraph wegen `Transport closed` nicht verfügbar; abgegrenzte Quelltextanalyse verwendet.

Keine View/CSS/JS/Formular-/PDF-Layoutänderung. Daten-/Algorithmusgleichheit ist keine vollständige Browser-/Desktop-/Mobil-/Produktivabnahme. Prüfbericht: `_docs/mandantenfaehigkeit/angebotsdetail-bausteinanzeige-2026-10-07.json`; Evidenz: `/private/tmp/weconnect-offer-blocks-mz788o4q/evidence/`.

## Nutzerupload

Die fünf zusammengehörigen Laufzeitdateien liegen an ihren vorgesehenen Pfaden im normalen Projektordner. In dieser Reihenfolge bereitstellen:

1. `app/Tenancy/TenantOfferStructureRules.php` – neuer gemeinsamer Regel-Leser.
2. `app/Services/OfferStructureService.php` – optionaler ausdrücklicher Strukturkontext.
3. `app/Services/OfferBlockOrderingService.php` – Weitergabe dieses Kontexts.
4. `app/Tenancy/TenantOfferAutomaticStructure.php` – verwendet den gemeinsamen Regel-Leser.
5. `app/Tenancy/TenantOfferShowOverview.php` – vorhandener Gesamtstand einschließlich vorherigem Positionspaket und Bausteinprojektion.

Fünf Testdateien und Dokumentation gehören zum Nachweis. Kumulative Abhängigkeiten/Hashes: `_manual/angebotsversand-backend-upload.json`. Keine Migration/Einstellung/Aktivierung in diesem Delta. Die vorhandenen Standardaufrufe der gemeinsamen Dienste sind weiterhin gültig; die vorbereitete Vollansicht bleibt unangeschlossen. Den Upload startet der Nutzer. Bereitstellung ist keine Bestätigung eines Uploads oder produktiver Abnahme.

Rückweg vor Anbindung: vorherigen zusammengehörigen Codebestand wiederherstellen; neue Klasse zunächst liegen lassen, bis kein vorbereiteter Dienst mehr darauf verweist. Keine Datenbank-Rücksicherung.

## Weiter offen

Einzelbausteinauswahl und Kandidaten der Prüfhilfe unter Mandantenfreigabe, vollständige Checkliste mit Bibliotheksdefaults/Einstellungen, Kommentare/Notizen, Pflegeaktionen und abschließende Seiten-/Aktionsanbindung. Historische Disponentenentscheidung bleibt beim Nutzer angefragt. Vor Gesamtaktivierung vorhandene Desktop-/Mobilansicht, Formulare, Freigabe-/Versandbedingungen und parallele Bearbeitung prüfen.
