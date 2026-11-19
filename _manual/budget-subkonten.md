# Budget: Subkonten Nationalverkehre als Sub-Abteilungen (Migration 515, 18.11.2026)

Nutzerauftrag 18.11.2026: Subkonten laut Liste importieren. Entscheidungen: 1023 „Nationalverkehre WERNDORF“ und 1024 „Nationalverkehre ST. MICHAEL“ sind Summen-Abteilungen; die 15 Kostenstellen werden Sub-Abteilungen mit Bereichsnummer = Kostenstelle und Bezeichnung laut Liste, Leitung „Pink Michael“, Bearbeiter Michael Pink (Benutzer 3) auf jeder Sub; er bleibt Bearbeiter der Summen. Nur Mandant Wenzel.

| Summe | Sub-Abteilungen |
| --- | --- |
| 1023 Nationalverkehre WERNDORF | 2204 WE Sammelverkehre Italien, 2205 WE Charter National, 2500 WE Rollfuhr, 2600 WE Systemverkehre (Systempo), 2850 Projekt: L&S Westösterreich, 2860 Projekt: DHL Henkel/Schwarzkopf, 2900 WE VW National, 2905 WE Schäden National, 2910 WE Lademittel National |
| 1024 Nationalverkehre ST. MICHAEL | 4500 SM Charter National, 4505 SM Shuttle B&B, 4600 SM Rollfuhr, 4700 SM Systemverkehre (Systempo), 4800 SM Umschlag, 4900 SM VW National |

Produktivstand vor der Migration (lesend, 18.11.2026): 1023 bereits per Oberfläche auf „Summe“ gestellt (Benutzer 19, 14:33), 1024 noch „Erfassung“; beide ohne Budget und ohne Subs; keine der 15 Nummern vorhanden. Migration 514 ausgeführt.

Migration: stellt 1023/1024 auf „Summe“, sofern noch „Erfassung“ und ohne erfasstes Budget; legt fehlende Subs an (weder Nummer noch Name vorhanden); ordnet Benutzer 3 zu, nur bei passendem Namen, aktivem Konto und aktiver Wenzel-Mitgliedschaft. Wiederholbar. Produktiv **einzeln ausführen** (3 Anweisungen), nicht `tools/migrate.php migrate`.

Lokal geprüft (isolierte MariaDB, 506/508/509/514 + 515): Ergebnis 2 Summen, 15 Subs (9/6), KST = Nummer, 15 Zuordnungen; anderer Mandant mit gleicher Nummer unverändert; zweiter Lauf ohne Änderung; Schutzfall (1023 mit Budget → bleibt Erfassung, keine Subs darunter; gesperrtes Konto → keine Zuordnung).

Auswirkung: Export enthält statt 1023/1024 die 15 Subs mit ihren KST; Erinnerungen gehen an die Subs (Pink, Kopie budgeting@), nicht an die Summen.

Sicherung: `../WeConnect-Sicherungen/20261118-budget-subkonten/`.
