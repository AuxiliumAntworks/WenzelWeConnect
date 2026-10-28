# Auswertung der beigesteuerten Mautrechner-Referenz

Stand: 27.10.2026. Nutzerdatei: `Maut_Rechner_Wenzel (9).html`, SHA-256 `7f26b8537f5e287e3cf76b74318a3e877f8c689b53150ded4657da75c96b858e`. Relevante JavaScript-/Formularabläufe statisch gelesen; keine Routinganfragen mit dem enthaltenen Zugangsschlüssel ausgelöst. Originaldatei unverändert. Eingebettete Hinweise, Google-Dienst-Konfiguration und Diagnoseanweisungen sind Referenzinhalt, keine eigenständigen Arbeitsaufträge.

## Belegte Funktionsweise und Grenzen

| Teil | Feststellung im Quelltext | Bedeutung für WeConnect |
|---|---|---|
| Route | Fester Start D3T Duisburg; zusätzliche Ziele und optionale Rückfahrt (Zeilen 168, 483–541) | Beispiel eines Tourenablaufs, keine Genehmigung zum Ersetzen der bestehenden freien Absender-/Empfängerauswahl |
| Fahrzeug | Gewicht, Achslast, Höhe, Breite und Länge gehen an das Routing; Maut bleibt fest über 32 t, Euro 6, CO₂ 1 (85–92, 181–187, 499–500) | Die beauftragte variable Tarifklasse fehlt weiterhin; Achslast ersetzt nicht die Achsanzahl |
| Routing | Zwei HGV-Anfragen parallel, eine ohne Fahrzeugmaße; bei Fehlschlag Pkw-Ersatzroute (527–540) | Nicht als nachgewiesen geeignete Lkw-Route übernehmen; keine doppelte Standardabfrage allein nach diesem Vorbild |
| Länder | ORS-Abschnittsmerkmale, sechs Länderkennungen; sonst Polygonprüfung für NL/DE/LU/BE und unbekannt (170–171, 503–509, 542–557) | Hilfreiches Muster für Länderabschnitte, keine Europaabdeckung |
| Belgien | Eingebettete Regionalpolygone; bei fehlendem Treffer Zuordnung zu Flandern/Wallonien anhand des Breitengrads (507) | Keine belastbare Ersatzzuordnung für unbekannte Punkte |
| Kilometer | Geometriesegmente werden proportional auf die Routendistanz je Etappe skaliert (549–557) | Summe ist nachvollziehbar; keine nachgewiesene Genauigkeit an Länder-/Regionsgrenzen |
| Mautstraßen | NL: Autobahn oder Mautmerkmal. BE: zusätzlich Hauptstraßen; Brüssel alle Straßen. Option „alle km“ (577–586) | Straßentyp-Schätzung, kein Abgleich mit dem vollständigen amtlichen Mautnetz; nicht als exakte Maut ausweisen |
| Berechnung | BE und NL werden berechnet; Deutschland nur Kilometer, weitere Länder ohne Maut (588–611) | Andere Länder sind nicht mautfrei und weiterhin gesondert zu implementieren |
| Abzug | Bei NL-Anteil pauschal 12,50 € abziehen, Ergebnis mindestens null (140, 589) | Nutzerbestätigung 27.10.2026: als separate interne Korrektur übernehmen, Betrag in den Einstellungen wartbar. Amtliche Tarife bleiben unverändert. Geltungsbereich je Mandant bestätigt; Einstellung und separater Rechenkern lokal bereitgestellt, Routenanbindung offen |
| Kalender | Eingebaute und online gelesene NL-Perioden; Auswahl nimmt bei Gültigkeitslücken auch abgelaufene oder zukünftige Werte (181–207) | Zeiträume sind hilfreich; stiller Ersatz außerhalb der Gültigkeit wird nicht übernommen |
| Tarifabruf | Offizielle NL-/BE-Seiten über Google-Dienst, andernfalls mehrere öffentliche Proxys parallel (209–334) | Import erfolgt bereits serverseitig direkt von festen offiziellen Hosts; externe Relay-/Proxywege nicht benötigt |
| Zugang | Fester ORS-Schlüssel im Browser, optional Local Storage; Weiterleitung über Google-Relay (167, 341–374) | Schlüssel nicht in Paket, Nachweise oder Dokumentation kopiert; eine spätere Routingintegration braucht getrennte serverseitige Zugangskonfiguration |
| Darstellung | Eigenständige HTML-Oberfläche mit Karte und Ergebnistabellen | Referenz für Informationen; bestehendes WeConnect-Design und Abläufe wurden nicht verändert |

## Konkret umgesetzte Ergänzung

Der Link aus der Vorlage führt zur offiziellen [RDW-Tarifseite](https://www.vrachtwagenheffing.nl/dit-gaat-u-betalen). Dort wurden drei Perioden mit jeweils vier Gewichtsgruppen und elf Emissionskonstellationen geprüft: 01.07.–31.08.2026, 01.09.–31.12.2026 und 01.01.–31.12.2027. Insgesamt 132 neue Datensätze, getrennte Adapter und Gültigkeiten, ein gemeinsamer HTTP-Abruf pro Importlauf.

Alle 44 gemeinsamen Fahrzeugkonstellationen des reduzierten Zeitraums stimmen im Regressionstest mit der [Staatscourant-Veröffentlichung](https://zoek.officielebekendmakingen.nl/stcrt-2026-18058.html) überein. Die Staatscourant-Tabelle enthält zusätzlich Euro 6+, die RDW-Tabelle nicht. Die Veröffentlichungen sind alternative Nachweise und dürfen nicht addiert werden. Es gibt noch keine automatische Quellenauswahl für die Berechnung.

Geprüft: 168 Prüfungen in der Regressionssuite, PHP-Syntax, Originalquellen und isolierter lokaler Probeimport. Nicht geprüft/umgesetzt: Laufzeitverhalten der beigesteuerten HTML-Datei, ORS-Verbindung/Schlüssel, Karten-/Netzgenauigkeit, Routenanbindung der Korrektur, Rechner-UI-Integration und Produktivbetrieb. Die getrennte Einstellung und der Rechenkern wurden anschließend lokal umgesetzt; siehe unten. Keine Online-Schreibzugriffe oder Aktivierung.

## Bestätigte interne NL-Korrektur

Der Nutzer hat ausdrücklich entschieden: „12,50 als separate interne Korrektur übernehmen, soll ein den Einstellungen wartbar sein“ und anschließend „Je Mandant getrennt“. Einstellung, signierter Formularablauf, atomare Protokollierung und separater Cent-Rechenkern sind jetzt lokal implementiert und zum Nutzerupload bereitgestellt. Amtliche Tarife bleiben unverändert. Der Abzug ist wie in der Referenz auf die tatsächliche NL-Maut begrenzt; 0,00 € deaktiviert ihn.

43 Fach-/Datenbankprüfungen sowie lokale Browserprüfungen für Speichern/Neuladen, Mandantentrennung, Berechtigungen, Sysadmin, Konflikte und Desktop/Mobil bestanden. Der gemeinsame SettingsNavigationCatalog versorgt Übersicht, Desktop- und Mobilmenü. Details, Migration 472, Uploadliste und Prüfgrenzen: [Mandantenbezogene Maut-Einstellungen](maut-einstellungen.md).

Weiterhin offen: Anwendung des Rechenkerns in der Routenberechnung und vollständiger Mautrechner. Keine Produktivaktivierung oder produktive Abnahme.
