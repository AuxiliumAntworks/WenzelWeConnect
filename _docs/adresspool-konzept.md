# WeConnect-Adressstamm mit Adresspool („Systemadressen“) – Konzept

Stand 23.11.2026. Paket 1 hochgeladen, Migration 530 angewendet, Pool-Läufe 21.11. und 22.11. erfolgreich; Umsatzzeilen ohne Kunde online 74.416 → 12.687 (lesend geprüft 23.11.2026). Paket 3 hochgeladen, Migration 532 angewendet (geprüft 23.11.2026, `_manual/adresspool-paket-3.md`). Nutzerentscheidung vom 21.11.2026, gilt für alle Mandanten (Wenzel, GlobalMind, WeCombi). Das Konzept ersetzt die Feldhoheit von Translogica aus `translogica-import-konzept.md` (TL überschreibt Name, Adressen, Niederlassungen, Zahlung; Feldsperre) und den automatischen Umbau von Hauptadresse und Niederlassung durch TL-Import (Paket E) und Shipping.net (Stufe 6). Umgesetzt ist bisher Paket 1 (Pool, Umsatzzuordnung, Abschaltung des Überschreibens).

## Zielbild

- **WeConnect führt den Adressstamm**: Unternehmen, Hauptadresse, Niederlassungen, Ansprechpartner. Kein Import überschreibt diese Daten.
- **Adresspool je Unternehmen („Systemadressen“)**: Alle Adressen aus Translogica und Shipping.net (ab 2022, wie bisher) werden dem WeConnect-Unternehmen zugeordnet und dort als Systemadressen gespiegelt.
- **Umsätze** hängen am Pooleintrag (Quelle + Quell-Adress-ID/Nummer + Mandant) und damit am Unternehmen, unabhängig davon, ob die Adresse übernommen wurde.
- **Übernahme**: Der Benutzer entscheidet, welche Systemadresse er als Niederlassung in den Stamm übernimmt, etwa für Angebote. Nur Stammadressen sind in Angeboten wählbar (wie heute).
- **Hinweise statt Überschreiben**: Abweichungen zu VIES, Änderungen in der Quelle und Vorschläge aus TL werden angezeigt und können übernommen werden.

## Entscheidungen 21.11.2026

| Nr. | Thema | Entscheidung |
| --- | --- | --- |
| 1 | VIES | VIES bestimmt die Hauptadresse nur bei der Neuanlage. Spätere VIES-Abweichungen sind Hinweise mit „Übernehmen“. |
| 2 | Ohne VIES-Adresse (DE/ES, ohne UID) | Hauptadresse aus dem Pooleintrag mit den meisten Rechnungen bzw. der FiBu-Adresse, sonst Kennzeichen „Abgleich offen“ |
| 3 | Unbekannte UID | Pooleintrag mit UID ohne WeConnect-Unternehmen legt automatisch ein Unternehmen an |
| 4 | Ohne UID / nicht zuordenbar | Unternehmen anlegen, für manuelle Prüfung kennzeichnen, gegen TL prüfen (siehe Nr. 9 und 17) |
| 5 | Infos aus TL | Name, Zahlungsziel/Skonto, Ansprechpartner nur als Vorschlag |
| 6 | Umfang | alles ab 2022 wie bisher (TL: verrechnet ab 01.01.2022; SN: `HasSalesVolumeSince2022`) |
| 7 | Mandanten | alle Mandanten; Stamm und Pool gemeinsam, TL-Nummer und Umsatz je Mandant |
| 8 | Name bei Neuanlage | VIES-Registername bei gültiger UID, sonst TL-Name |
| 9 | „Gegen TL prüfen“ | bestehende WeConnect-Hauptadressen gegen TL prüfen und Abweichungen anzeigen (Hinweis, kein Überschreiben) |
| 10 | Feldsperre | entfällt; Stammdaten in WeConnect wieder bearbeitbar |
| 11 | Bestand | bisherige Importergebnisse bleiben unverändert, keine Rücknahme |
| 13 | Adressen ohne Zuordnung | Adressen, die in WeConnect nicht vorkommen, werden importiert (Pool + Unternehmen nach Nr. 3/4) |
| 14 | Hauptadresse bei Import | VIES-Prüfung: VIES-Adresse = Hauptadresse, alle anderen Adressen = Systemadressen; gilt gleich für TL und Shipping.net (Unternehmen nicht in WeConnect per UID → neu anlegen) |
| 15 | Umfang TL-Pool | zusätzlich zu Nr. 6 alle TL-Auftraggeber mit Aufträgen ab 01.01.2022, auch ohne eigene Rechnung |
| 16 | Hinweis TL-Abweichung | Vergleich mit der TL-Hauptadresse je zugeordneter TL-Nummer (je Mandant); Schreibweise ausgeglichen wie VIES-Regel; Anzeige als Hinweiskarte, Status in „Systemadressen“ und Filter in der Kundenliste (Entwurf zur Designfreigabe) |
| 17 | Adressen ohne UID | keine automatische Zuordnung über Quellnummern (auch nicht SN-`DebitorAccountNumber`); Prüfung erforderlich |
| 18 | Laufende Importe | ab sofort keine TL-Importläufe und keinen SN-Abgleich starten; Rückbau des Überschreibens wird vorgezogen und mit Paket 1 ausgeliefert |
| 19 | Neuanlage ohne UID | anlegen mit Kennzeichen „manuelle Prüfung“; das Unternehmen ist für Angebote gesperrt, bis es manuell korrigiert und ergänzt wurde (Freigabekriterium siehe offene Frage 1); mögliche TL-Treffer als Hinweis, keine automatische Zuordnung (Nr. 17) |
| 20 | TL-Daten bei Neuanlage | Zahlungsziel/Skonto aus TL werden bei der Neuanlage übernommen, danach nur Vorschlag (wie Nr. 1 für VIES). Ansprechpartner nicht (Nr. 24) |
| 21 | Ansprechpartner Bestand | ersetzt durch Nr. 24; Abweichungen bei verknüpften Ansprechpartnern weiter als „Übernehmen / Ablehnen“; kein automatisches Auffüllen mehr (Nr. 24) |
| 24 | Systemansprechpartner | Ansprechpartner aus TL werden nicht direkt importiert, auch nicht bei Neuanlage. Sie werden wie die Adressen gespiegelt („Systemansprechpartner“) und im Unternehmen manuell übernommen; auch leere Felder verknüpfter Ansprechpartner nur manuell (Nutzer 21.11.2026). Shipping.net liefert keine Ansprechpartner (nur Telefon/E-Mail der Adresse). Bereits importierte Ansprechpartner bleiben (Nr. 11) |
| 22 | VIES ausstehend | Neuanlage wartet auf die VIES-Antwort; Pooleintrag „VIES ausstehend“ (ersetzt TL-Entscheidung 26 „vorläufig mit TL-Adresse“) |
| 23 | TL-Hinweis | nur Information (was in TL zu korrigieren ist), kein Button „Übernehmen“ |
| 12 | Oberfläche | Block „Systemadressen“ wie beschrieben als Grundlage für den Entwurf (Designfreigabe des Entwurfs folgt) |

## Ist-Stand (geprüft 21.11.2026)

Geprüft per Server-Hashabgleich und lesender Datenbankabfrage, nicht aus Manifesten:

- **TL-Import online und benutzt**: Pakete A, B/C, E, Kontakt-Abweichungen, Umsatzimport, Feldsperre (`TranslogicaFieldLock`); Migrationen 526–529 angewendet. 17 Importläufe (19.–20.11.2026: Unstrittig, Neu, Einzeln, Ändern). Protokoll: 2.704 Unternehmen angelegt, 212 Unternehmen geändert, 169 Mandantenbeziehungen (Zahlung) geändert, 9.500 Ansprechpartner angelegt, 253 Adressen angelegt, 6 geändert.
- **Bestand**: 3.528 Unternehmen, 757 Adressen, 10.012 Ansprechpartner.
- **Zuordnungen** `customer_external_ids` (aktiv): TL Wenzel 3.563 (588 mit Adresse), GlobalMind 307, WeCombi 23; Shipping.net 347; CAS-Altbestand 897.
- **Umsatz**: `revenue_facts` 317.903 Zeilen, davon **74.416 ohne Kundenzuordnung**. Die Zuordnung läuft über `customer_external_ids.external_address_id` (TL-AddressID).
- **Unzugeordnete Umsätze** (21.11.2026): 74.416 Zeilen (Wenzel 59.189 / 60,1 Mio. €, GlobalMind 659 / 0,9 Mio. €, WeCombi 14.568 / 9,8 Mio. €) an 857 TL-Adressen. Der Umsatz hängt am TL-Auftraggeber (`Order.CustomerAddressID`), der Abgleich liest verrechnete Adressen. Von den 857: 684 seit 2022 selbst verrechnet (im Abgleichsumfang, aber nicht importiert), 173 nur Auftraggeber ohne eigene Rechnung; 855 mit TL-Kundennummer; 204 mit UID eines vorhandenen WeConnect-Unternehmens (96 Unternehmen), 640 mit unbekannter UID, 13 ohne UID.
- **TL-Adressabgleich** läuft nur manuell über die Importläufe; im Code ist kein täglicher automatischer Adressimport registriert. Der Umsatzimport läuft täglich um 1:00.
- **Shipping.net-Abgleich**: noch kein Lauf (`shippingnet_address_runs` = 0). Fünf SN-Dateien am Server (Upload 21.11.2026 06:42) entsprechen weder dem lokalen Stand (geändert 07:06) noch HEAD; `ShippingnetLeadingSourceLinks.php` fehlt am Server. Paralleler Zwischenstand, vor jedem SN-Paket zu klären.
- **Monatliche UID-Prüfung**: Adressübernahme erfolgt als Benutzeraktion je Prüfzeile; passt zu Entscheidung 1.

## Datenmodell (Vorschlag)

**Neue Tabelle `customer_source_addresses`** (Pool, Migration):
- Quelle (`translogica` / `shippingnet`), Mandant, Quell-Adress-ID bzw. SN-Nummer, Quell-Kundennummer (TL-Nr.)
- gespiegelte Werte: Name, Name 2, Straße, PLZ, Ort, Land, UID, Matchcode, Rolle in der Quelle (Haupt-/Niederlassung, FiBu), Rechnungen/Umsatz seit 2022
- `customer_id` (Zuordnung), `customer_address_id` (übernommen als), Inhalts-Hash, `source_changed_at`, `seen_at`, `missing_since`, Kennzeichen „manuelle Prüfung“
- eindeutig je Quelle + Mandant + Quell-Adress-ID

`customer_external_ids` bleibt für vorhandene Funktionen unverändert (Regel „TL-Nummer je Mandant nur an einer Adresse aktiv“ bleibt). Die Umsatzzuordnung liest zusätzlich den Pool: Hat eine TL-Auftraggeberadresse keine Zuordnung in `customer_external_ids`, gilt das Unternehmen des Pooleintrags. Der tägliche Umsatzlauf ordnet am Ende alle Aufträge neu zu, dadurch greift eine neue Poolzuordnung ohne Sonderlauf.

Alternative: Adressfelder direkt an `customer_external_ids`. Weniger Tabellen, mischt aber Zuordnung und Spiegel und kollidiert mit vorhandenen Eindeutigkeitsregeln. Nicht empfohlen.

## Abläufe

1. **Spiegeln**: TL (Worker, ab 2022 verrechnet) und SN (Dateieingang) schreiben nur in den Pool. Geänderte Quellwerte setzen `source_changed_at`; verschwundene Adressen `missing_since`. Der Stamm bleibt unverändert.
1a. **Systemansprechpartner**: Ansprechpartner aus TL werden je Unternehmen gespiegelt (über die zugeordneten TL-Adressen) und im Reiter „Ansprechpartner“ als Block „Systemansprechpartner“ zur manuellen Übernahme angeboten; Status „übernommen als …“ / „nicht übernommen“ / „in TL geändert“ (Entwurf zur Designfreigabe).
2. **Zuordnen**, in dieser Reihenfolge:
   1. vorhandene Zuordnung
   2. gleiche UID
   3. sonst Neuanlage; ohne UID mit Kennzeichen „manuelle Prüfung“ (Nr. 17)
3. **Neuanlage**: Hauptadresse nach Entscheidung 1/2, Name nach Entscheidung 8; Kennzeichen „manuelle Prüfung“ bei fehlender UID oder ohne eindeutige Zuordnung.
4. **Hinweise**: VIES ≠ Hauptadresse; TL-Adresse ≠ WeConnect-Hauptadresse (Entscheidung 16); übernommene Systemadresse in der Quelle geändert; TL-Vorschläge (Name, Zahlung je Mandant, Ansprechpartner) mit „Übernehmen / Ablehnen“. Für Ansprechpartner gibt es das Muster bereits (`customer_contact_tl_differences`).
5. **Übernehmen**: Systemadresse → neue Niederlassung (oder Zuordnung zu einer vorhandenen Stammadresse), Verknüpfung bleibt.

## Designfreigabe Paket 3 (Nutzer 23.11.2026)

Entwurf `_manual/nachweise/adresspool-paket-3-entwurf-20261121/` freigegeben:

| Nr. | Punkt | Entscheidung |
| --- | --- | --- |
| P3-1 | Aufbau | Block „Systemadressen“ bzw. „Systemansprechpartner“ unter der bestehenden Tabelle in derselben Karte; Hinweise (TL, VIES) als Warnhinweis oberhalb; Quelle und Nummer in einer Spalte |
| P3-2 | „Übernehmen“ | öffnet das bestehende Formular „Adresse anlegen“ bzw. „Ansprechpartner anlegen“ vorbefüllt; Benutzer speichert; danach verknüpft |
| P3-3 | „Zuordnen“ | Verknüpfung mit vorhandener WeConnect-Adresse per Livesuche; zusätzlich automatisch (Nutzer 23.11.2026): Pooleintrag mit der UID des Unternehmens, dessen Adresse normalisiert mit der Haupt- oder einer Niederlassungsadresse übereinstimmt, wird beim Pool-Lauf mit dieser Adresse verknüpft; keine Änderung, keine Anlage; Rest bleibt „Nicht übernommen“ mit manuellem „Zuordnen“ |
| P3-3b | Systemansprechpartner automatisch | Nutzer 23.11.2026: automatische Verknüpfung, wenn die E-Mail (ohne Groß-/Kleinschreibung) bei genau einem Ansprechpartner des Unternehmens gleich ist; nur Verknüpfung, keine Änderung/Anlage |
| P3-3c | „Zuordnen“ bei verknüpften Zeilen | Nutzer 23.11.2026: ja, bei allen nicht entfernten Systemadressen (Korrektur falscher automatischer Verknüpfungen) |
| P3-4 | Geänderte übernommene Adresse | „Übernehmen“ aktualisiert nur die verknüpfte Niederlassung, auf Klick über dasselbe vorbefüllte Formular |
| P3-5 | Umsatzspalte | nur mit Recht `revenue.view` |
| P3-6 | Viele Einträge | Hauptadresse zuerst, dann Umsatz absteigend; erste 10, darunter „Alle N anzeigen“ |
| P3-7 | Rechte | Übernehmen/Zuordnen mit „Kunden bearbeiten“; Ansehen für alle, die den Reiter sehen |

## Oberfläche „Systemadressen“ (Vorschlag, Designfreigabe erforderlich)

Im Reiter „Adressen“ der Unternehmensseite unterhalb der bestehenden Adresstabelle ein eigener Block „Systemadressen“ im selben Kartenmuster. Die bestehende Tabelle bleibt unverändert.

| Spalte | Inhalt |
| --- | --- |
| Quelle | Badge „Translogica“ / „Shipping.net“ + Mandant |
| Nummer | TL-Nummer bzw. SN-Kundennummer |
| Adresse | Name, Straße, PLZ Ort, Land (ausgeschrieben) |
| Rolle | Rolle in der Quelle (Hauptadresse, Niederlassung, Rechnungsadresse) |
| Umsatz | Rechnungen bzw. Umsatz seit 2022 |
| Status | „Übernommen als …“ (Link) / „nicht übernommen“ / „In Quelle geändert“ / „In Quelle entfernt“ |
| Aktion | „Als Niederlassung übernehmen“, „Einer Adresse zuordnen“, „Änderung übernehmen“ |

Hinweise (VIES, TL-Vorschläge) als Karte oberhalb der Adressen, analog zur Ansprechpartner-Abweichung. Vor der Umsetzung: `_docs/grafik-und-designregeln.md` prüfen, Entwurf Desktop/Mobil zur Freigabe vorlegen.

## Auswirkungen auf vorhandene Funktionen

| Funktion (online) | Künftig |
| --- | --- |
| `TranslogicaImportWriter`: Überschreiben von Name, Adresse, Zahlung | entfällt; nur Pool + Neuanlage + Vorschläge |
| Stufen „Ändern“ / „VIES abweichend“ (Paket E), Niederlassungsübernahme | entfallen |
| `TranslogicaFieldLock` (Feldsperre) | entfällt (Entscheidung 10) |
| SN Stufe 6 (Nummer umhängen, VIES-Hauptadresse) | entfällt; SN-Adressen werden Systemadressen |
| `ShippingnetViesNameService` (VIES-Name nach Lauf) | nur noch bei Neuanlage |
| TL-Ansprechpartner: automatisches Anlegen im Import | entfällt; manuelle Übernahme im Unternehmen (Nr. 24) |
| TL-Ansprechpartner-Abweichungen | „Übernehmen / Ablehnen“ bleibt |
| SN Stufe 3 (neue Adresse → automatische Niederlassung) | entfällt; neue Adresse wird Systemadresse |
| TL-Stufen „Unstrittig“/„Neu“ (Name/Zahlung überschreiben, TL-Adresse als Hauptadresse) | ersetzt durch Neuanlage aus dem Pool (Nr. 14, 20, 22) |
| Monatliche UID-Prüfung | bleibt (Übernahme durch Benutzer) |

Bis zur Umsetzung keine weiteren Importläufe der Stufe „Ändern“ starten, da sie den Stamm überschreiben.

## Übergang Bestand

- Die angelegten Unternehmen und bisherigen Änderungen bleiben unverändert (keine Rücknahme, Entscheidung 11).
- Erstbefüllung des Pools aus TL und SN, Zuordnung über vorhandene `customer_external_ids`, dann UID.
- Ziel und Messgröße: Umsatzzeilen ohne Kundenzuordnung (heute 74.416) sinken.

## Pakete (Reihenfolge)

1. Migration Pool + TL-Spiegel + Zuordnung + Umsatzzuordnung (ohne Oberfläche, ohne Stammänderung) + Rückbau des Überschreibens (Nr. 18) – bereitgestellt 21.11.2026; Rückbau SN Stufen 3/5/6 folgt mit Paket 2
2. SN-Spiegel in den Pool – bereitgestellt 23.11.2026 (Migration 533, `_manual/adresspool-paket-2.md`); Entscheidungen 23.11.2026: automatisch je neuer Datei im Eingang, schreibender SN-Abgleich abgeschaltet, Mandant per Einstellung (Startwert Wenzel), nur `HasSalesVolumeSince2022 = true`, „Übernehmen“ bleibt vorbefülltes Formular; Ergänzung 23.11.2026: alle bestehenden Verknüpfungen (TL und SN) werden über die Systemadressen abgebildet (Status „Übernommen“ mit der verknüpften Adresse, ohne Adresse → Hauptadresse; Rang manuell > Verknüpfung > automatisch), verknüpfte SN-Zeilen immer im Pool
3. Oberfläche „Systemadressen“ + Übernehmen/Zuordnen + automatische Verknüpfung – bereitgestellt 23.11.2026; Hinweiskarten TL/VIES mit Paket 4
4. Neuanlage aus dem Pool + Kennzeichen „manuelle Prüfung“ + Hinweise/Vorschläge – 4a (Neuanlage, Prüfkennzeichen, Angebotssperre) bereitgestellt 23.11.2026, Migration 534; 4b (Hinweiskarten TL/VIES, Kundenlistenfilter „Adressabgleich“, Designfreigabe Filter 23.11.2026) bereitgestellt 23.11.2026, Migration 535
5. (in Paket 1 vorgezogen)

## Entscheidungen Paket 4 (Nutzer 23.11.2026)

Mengen online (lesend 23.11.2026): 1.356 in WeConnect unbekannte UIDs (TL 672, SN 744, überschneidend; AT 756, FR 134, DE 116, SI 84, IT 73 …) und 181 Adressen ohne UID (TL 10, SN 171) → rund 1.500 Neuanlagen bei heute etwa 3.500 Unternehmen.


| Nr. | Punkt | Entscheidung |
| --- | --- | --- |
| P4-1 | Freigabe ohne UID (offene Frage 1) | Button „Prüfung abgeschlossen“ auf der Unternehmensseite (Recht „Kunden bearbeiten“, protokolliert mit Benutzer und Zeit); zusätzlich automatisch freigegeben, sobald eine per VIES gültige UID eingetragen ist |
| P4-3 | Start der Neuanlage | nach dem Upload ausgeschaltet; lesende Vorschau (Name, UID, Land, Quelle, VIES-Hauptadresse) zur Stichprobenprüfung durch den Nutzer; Einschalten per kleiner Migration; danach automatisch im Pool-Lauf |
| P4-4 | Gruppierung ohne UID | ein Unternehmen je TL-Nummer und Mandant bzw. je SN-Kundennummer; weitere Adressen derselben Nummer werden Systemadressen; keine Zusammenführung zwischen TL und SN; Kennzeichen „Prüfung erforderlich“ |
| P4-5 | UID ungültig / ohne VIES-Adresse | ungültige UID → „Prüfung erforderlich“ (gesperrt wie ohne UID); gültige UID ohne VIES-Adresse (DE/ES) → nicht gesperrt, Hauptadresse aus dem Pool (Nr. 2); nur bei unklarer Hauptadresse Kennzeichen „Abgleich offen“ (nicht gesperrt) |
| P4-6 | Darstellung Prüfung | gelber Warnhinweis unter dem Seitenkopf über den Reitern mit Grund und Button „Prüfung abgeschlossen“ rechts (uk-alert, wie Hinweiskarten); nach Freigabe ausgeblendet (Designfreigabe 23.11.2026) |
| P4-7 | Name aus VIES (Vorschau TL) | VIES-Name ganz in Großbuchstaben oder ungarische Mehrwertsteuergruppe („Áfa csoport / VAT Group“) → Name aus der Quelle (Nutzer 23.11.2026) |
| P4-8 | Drittland ohne UID | nicht gesperrt; Kennzeichen „Drittland ohne UID“ (Abgleich offen), im Kundenlistenfilter auswählbar zur Klärung durch den Fachbereich |
| P4-9 | UID laut VIES ungültig | bleibt gesperrt (P4-5); im Kundenlistenfilter einzeln auswählbar zur Klärung durch den Fachbereich |
| P4-10 | VIES-Adresszerlegung | FR: Zusatz vor der Straße („ZONE INDUSTRIELLE NORD, RUE …“) → Adresszusatz; SI: doppelter Ort am Straßenende entfernen, führende Nullen der Hausnummer streichen (022 → 22) |
| P4-11 | Postfach als Hauptadresse | nicht gesperrt; Kennzeichen „Postfach als Hauptadresse“ (Abgleich offen), filterbar |
| P4-12 | TL-Zuordnungsart 2 | Unternehmen als Firma anlegen (nicht Privatperson) |
| P4-13 | DE-Postleitzahl vierstellig | führende 0 ergänzen (4509 → 04509) |
| P4-14 | Umfang beim Einschalten | zunächst nur Gruppen mit Translogica-Adresse (Einstellung „Quellen der Neuanlage“ = translogica); Shipping.net später nach eigener Prüfung zuschaltbar |
| P4-2 | Wirkung der Sperre | Unternehmen bleibt in der Livesuche auswählbar mit Kennzeichen „Prüfung erforderlich“; beim Anlegen eines Angebots rote Feldmarkierung mit Meldung und Link zur Unternehmensseite; bestehende Angebote unberührt |

## Offene Fragen

1. ~~**Freigabe für Angebote bei Unternehmen ohne UID** (Nr. 19)~~ – entschieden 23.11.2026 (P4-1/P4-2). Ursprünglich: Wann gilt „manuell korrigiert und ergänzt“? Vorschlag: ausdrückliche Aktion „Prüfung abgeschlossen“ auf der Unternehmensseite (Recht „Kunden bearbeiten“, protokolliert); zusätzlich automatisch, sobald eine gültige UID eingetragen ist.
