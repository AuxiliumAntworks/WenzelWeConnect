# Frachtprüfung: Angebote 3, 6 und 16

Aktueller Stand 29.09.2026: Die Preis- und Zeilenkorrektur für Angebot 3 sowie die identische Matrixübernahme nach Angebot 166 sind nach ausdrücklicher Nutzerfreigabe produktiv abgeschlossen. Beide Einzelläufe melden 55 vollständige Positionen und keine offenen Frachtstandbefunde. Die frühere Freigabesperre ist aufgehoben. Die anschließend bestätigten Kopfparameter sind ebenfalls angeglichen: 0–900 kg, 180 cm, nicht stapelbar (siehe Abschluss unten).

Fortschreibung: Angebot 6 ist nun ebenfalls datenbankseitig bereinigt: 20 aktuelle Positionen vollständig, 55 ältere Positionen in einem eigenen inaktiven Baustein erhalten. Die PDF-Ausgabekorrektur ist produktiv bereitgestellt und nachgeprüft: vollständiges 4×5-Preisraster, unveränderte 20 Preise, acht Seiten und kein Editor-JSON mehr in der Matrixbeschreibung. Die Frachtmatrix-Prüfung für Angebot 6 ist damit abgeschlossen. Der aktuelle Web-Gesamtlauf umfasst 596 Angebote und meldet vier fehlende Matrixstände in den Entwürfen 209/210/430; Details im letzten Abschnitt.


Erstdiagnose: 29.09.2026 (vor der unten dokumentierten Reparatur von Angebot 16). Geprüft wurden die produktiven gespeicherten Daten mit SELECT-Abfragen in einer Nur-Lese-Transaktion und die aktuell erzeugten PDFs. Keine Recovery-Schreibausführung, keine Preisänderung und keine Umklassifizierung historischer Positionen in diesem Arbeitspaket. Die PDF-Aufrufe sind keine Prüfung früher versandter oder archivierter PDF-Dateien.

## Ergebnisse der Erstdiagnose (historisch)

| Angebot | Gespeicherte Daten | Aktuelle PDF-Ausgabe | Offener Schritt |
| --- | --- | --- | --- |
| [3 / AN26-00002](https://weconnect.wenzel-logistics.com/system/offers/show?id=3) | 55 Positionen, fünf Zonen, keine `price_row_id`. Matrix 4 in Baustein 87 besitzt keine Zeilen oder Zellen. 55 verwaiste Zellen haben dieselben Quellzonen, liegen aber jeweils 3,00 EUR über den Positionspreisen; Beispiel 38,44 gegenüber 41,44 EUR. | Acht Seiten; Abschnitt 1.2 enthält Zonenköpfe, aber keine Preiszeilen. | Fachlich verbindlichen Preisstand bestimmen. Danach Wiederaufbau der Zeilen aus belegten historischen Angaben entwickeln und testen. |
| [16 / AN26-00015](https://weconnect.wenzel-logistics.com/system/offers/show?id=16) | 55 Positionen, fünf Zonen, keine `price_row_id`. Matrix 5 in Baustein 446 besitzt keine Zeilen oder Zellen. Alle 55 verwaisten Zellpreise stimmen mit ihren Positionspreisen überein. | Acht Seiten; Abschnitt 1.2 enthält Zonenköpfe, aber keine Preiszeilen. | Technische Wiederherstellung ohne Preisänderung vorbereiten. Die fehlenden Zeilenbezüge sind vom bestehenden Recovery-Verfahren noch nicht sicher rekonstruierbar. |
| [6 / AN26-00005](https://weconnect.wenzel-logistics.com/system/offers/show?id=6) | Baustein 184 enthält 55 Positionen zu Tarif 1 ohne Quellzeilenbezug sowie 20 Positionen zu Tarif 7 mit vier Quellzeilen. Matrix 37 / Tarif 1 ist leer; Matrix 38 / Tarif 7 enthält vier Zeilen und 20 Zellen. | Acht Seiten; Abschnitt 1.2 zeigt vier Preiszeilen (1, 2, 3 Paletten und WP), fünf Zonen und als ersten Preis 67,72 EUR. | Bestätigen, ob dieser PDF-Stand fachlich gilt oder zusätzlich der andere Tarifstand benötigt wird. Die 55 zusätzlichen Positionen bleiben bis dahin ungeklärt. |

## Technische Abgrenzung

Bei 3 und 16 unterscheiden sich außerdem die gespeicherten Zellbeschriftungen (z. B. `Zone 1`) von den Positionstexten (`Zone 1 · 1 PAL · FP`). Das ist nicht mit dem bereits korrigierten Fall gleichzusetzen, bei dem eine gültige aktuelle Zelle mit exakt passendem Positionstext vorliegt. Hier fehlen die aktuellen Zeilen und Zellverknüpfungen vollständig.

Bei 16 enthält `from_text` für unterschiedliche Palettenzahlen dieselbe allgemeine Beschreibung. Eine Gruppierung allein nach diesem Text würde fachlich verschiedene Zeilen zusammenfassen. Auch `pallet_count=0` darf bei einer Rekonstruktion nicht als beliebige Palettenzahl behandelt werden: Eine eigene historische WP-Zeile muss erhalten bleiben. Die alten Zell-Zeilenbezüge sind vorhanden, die dazugehörigen Zeilendatensätze jedoch nicht. Ob diese Bezüge zusammen mit den gespeicherten Positionstexten eine eindeutige vollständige Rekonstruktion erlauben, muss vor Freischaltung im Recovery-Service durch Regressionen nachgewiesen werden.

Bei 6 bevorzugt `OfferFreightPdfDataService::customerMatrixId()` einen direkt zum Baustein gespeicherten Matrixstand nach `updated_at DESC, id DESC`. `OfferFreightSnapshotRecoveryService::selectMatrices()` priorisiert ebenfalls den direkten Matrixstand. Der Tarifverweis in `data_json` allein beweist deshalb nicht, welcher historische Stand fachlich gewollt ist. Das Vorhandensein der 20 PDF-Preise rechtfertigt weder das Löschen der übrigen 55 Positionen noch ihre automatische Einstufung als inaktiv.

## Abnahme für eine spätere Reparatur

Vor einem gezielten Schreiblauf je Angebot eine geschützte vollständige Einzelfallsicherung erstellen. Für 3 den ausdrücklich festgelegten Preisstand verwenden und die abweichenden historischen Werte nachvollziehbar erhalten. Für 16 Preis, Währung und Zonenbezug jeder übernommenen Zelle exakt erhalten. Keine fehlenden Preise, Zeilen oder Zonen aus heutigen globalen Tarifen ableiten.

Die Tests müssen insbesondere die Trennung gleicher Beschreibungstexte nach belegter Zeilenidentität, die WP-Zeile, doppelte oder widersprüchliche Zellbezüge, abweichende Preise und den zweiten unveränderten Prüflauf abdecken. Anschließend Angebot, Positionen und Matrixdaten mit der Sicherung vergleichen und das neu erzeugte PDF auf sämtliche erwarteten Zeilen und Zonen prüfen. Bis dahin bleiben die bisherigen 165 Positionsbefunde und fünf Objektbefunde offen; die Untersuchung senkt keine Befundzahl.

## Fortschreibung: getesteter Wiederherstellungsweg für fehlende Quellzeilen

Die lokale Implementierung enthält jetzt `OfferFreightLegacyRowRecovery`. Der Planer akzeptiert ausschließlich einen leeren ausgewählten Matrixstand mit einem vollständig belegten historischen Raster aus mindestens zwei Zeilen und zwei Zonen. Er prüft identische Angebots-, Baustein- und Tarifzuordnung, genau eine alte Zelle je Position, einen gemeinsamen alten Matrixbezug, eindeutige alte Zeilenbezüge und vollständige identische Zonensätze je Zeile. Preis, Währung, Zonen-ID, Zonennummer und die gespeicherte Beschriftungsfamilie müssen widerspruchsfrei sein. Die Zeilenbezeichnung wird ausschließlich aus dem gespeicherten Positionstext `Zone N · … · FP` übernommen; PAL-Anzahl beziehungsweise WP müssen zum Positionswert passen. Aktuelle globale Tarife werden nicht gelesen.

Der Recovery-Service legt bei einem belegten Plan nur die fehlenden Angebotsmatrixzeilen an und übernimmt die vorhandenen Zellen durch Änderung ihrer Matrix-/Zeilenverknüpfung. Quellzeilen-IDs bleiben NULL. WP wird mit Palettenzahl 0 eigenständig gespeichert. Die nachfolgende Zuordnungsprüfung erkennt diese rekonstruierte Beschriftung; eine fehlende Palettenzahl dient nicht mehr als Platzhalter für beliebige andere Zeilen.

Isolierte MariaDB-Regression bestanden: vollständiges Raster mit gleichen allgemeinen Beschreibungstexten, WP zwischen zwei Palettenzeilen, unveränderte Positionen und Zellwerte, Ablehnung von Preis-/Währungs-/Zonen-/Tarifwidersprüchen, vermischten Altständen, fehlenden Zellverknüpfungen und abweichenden Mengen oder Beschriftungen. Wiederholte Prüf- und Schreibläufe bleiben unverändert. Sysadmin-Prüfseite und Anzeige-Regressionen ebenfalls bestanden.

## Produktivabschluss Angebot 16

Angebot 16 (AN26-00015) produktiv abgeschlossen: Elf fehlende Matrixzeilen angelegt, 55 vorhandene historische Zellen zugeordnet, keine neuen Preiszellen erzeugt. Der unmittelbare Sicherungsvergleich bestätigt unveränderte Angebots-, Baustein-, Positions- und Matrixkopfdaten sowie unveränderte Preise, Währungen, Zonen und Positionsbezüge aller 55 Zellen. Die unabhängige Nachprüfung meldet 55 vollständige Positionen und 0 offene oder reparierbare Befunde. Das neu erzeugte achtseitige PDF zeigt auf Seite 2 wieder alle elf Preiszeilen einschließlich WP mit fünf Zonen. Der bereits zuvor vorhandene rohe JSON-Text oberhalb der Matrix ist ein separater Darstellungsbefund und wurde durch diese Datenreparatur nicht verändert.

Der anschließende produktive Nur-Lese-Gesamtlauf umfasst 591 Angebote, 35 aktive Matrixbausteine und 3.767 Positionen: 1.735 vollständig, 1.922 inaktiv-historisch, 110 manuell zu prüfen, 0 exakt reparierbar und 0 fehlende Matrix-Mandantenzuordnungen. Sechs Angebote bleiben offen: 3 und 6 mit jeweils 55 Positionsbefunden sowie 166/209/210/430 mit zusammen fünf objektbezogenen fehlenden Matrixständen. Für 3 und 6 stehen die fachlichen Entscheidungen weiterhin aus. Kein globaler Schreiblauf.

## Fortschreibung: Angebot 3 als bestätigte Quelle für Angebot 166

Am 29.09.2026 hat der Nutzer Angebot 3 als identische Frachtmatrix für Angebot 166 benannt und den Abschlag von 3,00 EUR ausdrücklich als korrekten Palettentausch-Abschlag bestätigt. Die Herkunft ist unabhängig belegt: Auditereignis `offer.duplicated`, ID 2697681, vom 22.07.2026 15:10:27 verweist für Angebot 166 auf `source_id=3`.

In `offer_freight_price_adjustments` enthält Datensatz 1 für Angebot 3 / Baustein 87 / Tarif 1 die Änderung `zone_amount=-3.00` für Zonen-IDs und Zonennummern 1–5 vom 16.06.2026 11:08:06. Alle 55 alten Zellpreise liegen genau 3,00 EUR über den gespeicherten Positionsnettopreisen. Der bestätigte Abschlag ist bereits in `net_price` enthalten und darf bei der Übernahme nicht nochmals abgezogen werden. Angebot 3 und 166 sowie Matrix 4 gehören Mandant 1.

Die lesende strukturelle Vorprüfung hat jedoch einen zusätzlichen, vom Preisabschlag unabhängigen Widerspruch aufgedeckt und die Rekonstruktion abgelehnt:

| Positionen | Gespeicherte Anzahl / Ausgangstext | Gespeicherter Zieltext | Zone 1 netto | Alter Zeilenbezug |
| --- | --- | --- | --- | --- |
| 730–734 | 9 / 9 EUP | WP · FP | 17,96 EUR | 76067 |
| 735–739 | 10 / 10 EUP | 9 PAL · FP | 20,89 EUR | 76073 |
| 740–744 | 0 / WP | 10 PAL · FP | 19,43 EUR | 76079 |

Die historischen Matrixzeilen selbst fehlen. Die gezielte Abfrage von `change_logs` für diese drei Zeilen-IDs lieferte keinen Originalnachweis. Eine fachliche Bestätigung der Zuordnung nach Zieltext wurde deshalb angefragt. Bis zur Antwort keine Angebotsdatenänderung, keine Umdeutung der 15 Positionen und keine Übernahme nach Angebot 166. Die übrigen 40 Positionen belegen konsistent 1–8 Paletten. Die allgemeine automatische Wiederherstellung bleibt bewusst unverändert und lehnt widersprüchliche Mengen/Beschriftungen ab.

Angebot 3 wurde einschließlich Preisänderung, sämtlicher Bausteine und verwaister Zellen geschützt außerhalb des Webroots gesichert: `private/offer-recovery-backups/offer-3-before-20260929-121306.json`; SHA-256 `b5ac847c75d3f02fb580e76d2dfcf7a77c6354f3c02c2de2eba196c5d51e553f`. Die Sicherung wurde durch erneutes Hashen geprüft. Die spätere Anwendung benötigt eine frische Sicherung und erneute Prüfung unter Transaktionssperren.

Auch Zielangebot 166 wurde gesichert: `private/offer-recovery-backups/offer-166-before-20260929-121338.json`; SHA-256 `4b509fb2599d8da12459a9cbceac3febbe40ab71718cf41dddd45b58a0b3054f7`. Die geprüfte Sicherung enthält das Angebot und 23 Bausteine; Positions-, Matrix-, Zeilen-, Zell- und Preisänderungsbestand sind leer.

## Nutzerbild und anschließender Korrekturhinweis

Das anschließend bereitgestellte Matrixbild zeigt für Zone 1: 9 Paletten = 17,96 EUR, 10 Paletten = 20,89 EUR, WP = 19,43 EUR. Dies entspricht den gespeicherten Mengen-/Ausgangstexten, nicht den widersprüchlichen Zieltexten. Der Nutzer hat unmittelbar danach jedoch ausdrücklich „9 Pal. ist ein Fehler“ ergänzt. Deshalb ist das Bild **keine abschließend bestätigte Wiederherstellungsvorlage**. Offen ist, ob die Zeilenbezeichnung oder die fünf Preise zu korrigieren sind; die konkrete Korrektur wurde angefragt. Keine Werte oder Beschriftungen wurden geändert und keine Matrix wurde kopiert.

Der ergänzende Nur-Lese-Abgleich bestätigt für Matrix 4 die Bildparameter Gewicht 0–600 kg, Höhe 150 cm und stapelbar `ja`. Auch `route_label` folgt bei den drei strittigen Zeilen den gespeicherten Mengen (9 EUP, 10 EUP, WP). Dies löst den ausdrücklichen fachlichen Fehlerhinweis nicht auf. Der bestätigte Palettentausch-Abschlag von 3,00 EUR bleibt davon unabhängig gültig.

## Abschließend vorgegebene Preise und vorbereiteter Schreiblauf

Der Nutzer hat den Fehler als Preisfehler eingegrenzt und anschließend die vollständige Ausgangspreismatrix mit der ausdrücklichen Anweisung geliefert, je Preisfeld noch 3,00 EUR abzuziehen. Diese letzte Vorlage ersetzt die zuvor angefragten Zuordnungen. Daraus ergeben sich folgende Nettowerte:

| Paletten | Zone 1 | Zone 2 | Zone 3 | Zone 4 | Zone 5 |
| --- | ---: | ---: | ---: | ---: | ---: |
| 1 | 38,44 | 44,78 | 56,96 | 63,79 | 69,64 |
| 2 | 36,00 | 42,34 | 54,53 | 60,86 | 66,71 |
| 3 | 33,56 | 39,90 | 52,09 | 57,94 | 63,79 |
| 4 | 31,13 | 37,46 | 49,65 | 55,01 | 60,86 |
| 5 | 28,69 | 35,03 | 47,21 | 52,09 | 57,94 |
| 6 | 26,74 | 32,59 | 44,78 | 49,16 | 55,01 |
| 7 | 24,79 | 30,15 | 42,34 | 46,24 | 52,09 |
| 8 | 22,84 | 27,71 | 39,90 | 43,80 | 49,65 |
| 9 | 20,89 | 25,76 | 37,46 | 41,36 | 47,21 |
| 10 | 19,43 | 24,30 | 35,03 | 39,41 | 45,26 |
| WP | 17,96 | 22,84 | 33,08 | 40,46 | 43,31 |

Alle Werte in EUR. Insbesondere WP / Zone 4 beträgt nach der letzten Nutzervorlage 43,46 − 3,00 = 40,46 EUR. Die Beschriftung der gelieferten Preisquelle (EWP / 0–800 kg) wird nicht als Auftrag zur Änderung der vorhandenen Angebotsparameter interpretiert. Angebot 3 behält EUP, 0–600 kg, 150 cm und stapelbar ja.

Die produktive Nur-Lese-Vorprüfung des gezielt vorbereiteten Ablaufs war erfolgreich (`READ_ONLY_CHECK_OK`): 55 Preise, vollständiges Raster mit elf Zeilen und fünf Zonen, genau 15 erforderliche Positionsänderungen. Die ersten 40 Positionen bleiben unverändert. Geplante Korrekturen in Angebot 3 / Baustein 87:

- Positionen 730–734: Preise gemäß Zeile 9; `to_text` von WP auf 9 PAL korrigieren.
- Positionen 735–739: Preise gemäß Zeile 10; `to_text` von 9 PAL auf 10 PAL korrigieren.
- Positionen 740–744: Preise gemäß WP; `to_text` von 10 PAL auf WP korrigieren.
- `net_total` jeweils aus unveränderter Menge und bestätigtem Nettopreis berechnen. Palettenzahl, Ausgangstext, Route, Sortierung und alle übrigen Positionsfelder bleiben unverändert.
- In Matrix 4 elf fehlende Zeilen und 55 neue Preiszellen aus diesen bestätigten Angaben anlegen. Alte verwaiste Preiszellen bleiben unverändert erhalten.
- Mit bestehendem `OfferFreightCloneService` die vollständige gespeicherte Matrix einschließlich Positionen und Abschlagshistorie ausschließlich nach Angebot 166 / Baustein 2352 kopieren. Beide Angebote gehören Mandant 1; Zielbestände müssen weiterhin leer sein.

Der vorbereitete Schreiblauf prüft alle Voraussetzungen erneut unter Transaktionssperren, schreibt vorher eine hashgeprüfte Sicherung außerhalb des Webroots und vergleicht vor Commit sämtliche alten Datensätze auf ausschließlich erlaubte Änderungen. Er verlangt außerdem identische Raster und Preise in Quelle und Ziel. Die unabhängigen Recovery-Prüfläufe und die PDF-Abnahme sind nach Anwendung noch auszuführen.

**Status: nicht angewendet.** Die automatische Freigabeprüfung hat den angeforderten Schreiblauf abgelehnt, weil sie die zusätzlichen Beschriftungskorrekturen und die Matrixkopie nicht als eindeutig freigegeben bewertet. Explizite Bestätigung für genau den oben beschriebenen Umfang ist erforderlich. Kein Umgehungsversuch, keine Angebotsdatenänderung und keine Senkung der offenen Befundzahlen. Der allgemeine Recovery-Service wurde nicht verändert.

## Produktivabschluss Angebote 3 und 166 nach ausdrücklicher Freigabe

Der Nutzer hat den konkreten Umfang mit „ja, korrigieren“ ausdrücklich bestätigt. Daraufhin wurde der zuvor beschriebene Schreiblauf am 29.09.2026 um 12:26 UTC erfolgreich in einer gemeinsamen Transaktion abgeschlossen. Die automatische Freigabeprüfung hat diese Ausführung zugelassen.

Unmittelbare, hashgeprüfte Sicherung vor der Anwendung: `private/offer-recovery-backups/offers-3-166-before-confirmed-matrix-20260929-122606.json`; SHA-256 `79212a96ee861bd243ee3f4d3a3929901d53a03f9f2f2533066f3e2bba2d8106`.

In Angebot 3 wurden genau 15 Positionen hinsichtlich `net_price`, `net_total` und widersprüchlichem `to_text` berichtigt. Alle anderen bestehenden Datensätze und Positionsfelder wurden vor Commit vollständig mit der Sicherung verglichen und bleiben unverändert. Elf Zeilen und 55 neue Zellen wurden in Matrix 4 ergänzt. Alle 55 alten verwaisten Zellen blieben unverändert erhalten. Nach Angebot 166 wurden 55 Positionen, ein Matrixkopf, elf Zeilen, 55 Preiszellen und die vorhandene Abschlagshistorie kopiert. Der interne Gleichheitsvergleich bestätigt dieselben Zeilen, Zonen, Preise, Währungen, Mengen und Summen in Quelle und Ziel. Die Nettopreise entsprechen vollständig der zuletzt vorgegebenen Ausgangsmatrix minus 3,00 EUR je Feld; kein doppelter Abschlag.

Die unabhängige produktive Nur-Lese-Prüfung (`OfferFreightSnapshotRecoveryService::run(false, id)`) meldet für **beide** Angebote jeweils 55 gescannte und vollständige Positionen, 0 reparierbare Positionen, 0 manuelle Befunde, 0 fehlende Mandantenzuordnungen und leere Befundlisten. Ein neuer globaler Gesamtbericht wurde in diesem Arbeitspaket nicht ausgeführt; ältere Gesamtzahlen sind deshalb historisch.

Die neu erzeugten PDFs zu Angebot 3 / AN26-00002 und Angebot 166 / AN26-00165 umfassen jeweils acht Seiten. Seite 2 zeigt in beiden Fällen das vollständige Raster mit elf Zeilen und fünf Zonen, einschließlich der korrigierten letzten drei Zeilen. Alle 55 dargestellten Preise wurden mit der bestätigten Preistabelle verglichen. Vorhandene Versandarchive wurden weder ersetzt noch erneut versendet.

### Separater offener Befund: PDF-Kopfparameter

Beide aktuellen PDFs zeigen im Frachtkopf „Europalette 120 × 80 cm, Gewicht: 0–900 kg; Palettenhöhe: 180 cm, Stapelbar: Nein“. Der unveränderte gespeicherte Matrixkopf enthält dagegen Gewicht 0–600 kg, Höhe 150 cm und stapelbar `ja`. Die Preisvorlage des Nutzers trägt wiederum eine andere Tarifbeschreibung und wurde ausdrücklich als Preisquelle behandelt. Die Herkunft beziehungsweise fachliche Priorität dieser Kopfparameter ist noch zu klären; in diesem Datenkorrekturlauf wurden sie nicht geändert. Die erfolgreiche Preis-/Zeilenprüfung ist keine Abnahme dieser abweichenden Kopfparameter.

## Abschluss der Kopfparameter

Der Nutzer hat die PDF-Angaben **0–900 kg, 180 cm, nicht stapelbar** ausdrücklich als richtig bestätigt. Daraufhin wurden die gespeicherten Matrixköpfe von Angebot 3 und 166 ebenfalls auf `weight_to_kg=900.00`, `height_cm=180.00`, `stackable=nein` angeglichen; `weight_from_kg=0.00` bleibt bestehen. Der vor Commit ausgeführte vollständige Datensatzvergleich bestätigt ausschließlich diese drei Feldänderungen. Preise, Positionen und andere Kopfparameter bleiben unverändert. Die oben beschriebene Abweichung der Kopfparameter ist damit geklärt und geschlossen.

Vorherige hashgeprüfte Kopfsicherung: `private/offer-recovery-backups/offers-3-166-heads-before-20260929-122946.json`; SHA-256 `5d7aad63367acd2ac61fd1e8a4c9349309abbc8a4ea7382dacebad702279afa`. Der Vorgang wurde transaktional abgeschlossen. Die PDF-Kopfangaben wurden bereits visuell bestätigt; Datenbestand und PDF stimmen nun überein.

## 29.09.2026 – Erneute produktive Gesamtprüfung nach Abschluss 3/166

Die Sysadmin-Prüfseite wurde ausdrücklich neu geladen und der ausschließlich lesende Gesamtlauf erneut ausgeführt: **592 Angebote**, **35 aktive Frachtblöcke**, **3.822 Positionen**, davon **1.845 vollständig**, **1.922 inaktiv-historisch** und **55 manuell zu prüfen**. Keine exakt reparierbaren Positionen, keine veralteten Tarifzeilenverweise und keine fehlenden Matrix-Mandantenzuordnungen. Die Angebote 3 und 166 haben keine offenen Befunde mehr.

Es bleiben genau vier Angebote mit Prüfbedarf:

| Angebot | Befund | Nächste fachliche Entscheidung |
| --- | --- | --- |
| 6 / AN26-00005 / Fliesen Bagaric | 55 `tariff_snapshot_mismatch`; aktuelle Matrix mit 20 Preisen und zusätzlich älterer Tarifstand | Bestätigen, ob die aktuelle PDF-Matrix (1/2/3 Paletten und WP, fünf Zonen, erster Preis 67,72 EUR) gelten und der ältere Stand nur historisch erhalten bleiben soll. Entscheidung angefragt. |
| 209 / AN26-00208 / Walstead Leykam | Zwei `missing_matrix_snapshot`, Bausteine 2969/2978 | Preisquelle festlegen oder ausdrücklich entscheiden, ob diese leeren Matrixbausteine benötigt werden. |
| 210 / AN26-00209 / Walstead Leykam | Ein `missing_matrix_snapshot`, Baustein 2986 | Preisquelle beziehungsweise Verwendungszweck des leeren Bausteins festlegen. |
| 430 / WEL26-00424 / Deftrans | Ein `missing_matrix_snapshot`, Baustein 5084 | Preisquelle beziehungsweise Verwendungszweck des leeren Bausteins festlegen. |

Die 55 Positionsbefunde und vier Objektbefunde werden getrennt gezählt. In diesem Arbeitspaket keine Datenänderung, keine automatische Umklassifizierung des älteren Tarifstands und keine Deaktivierung leerer Entwurfsbausteine. Eine zusätzliche Audit-Herkunftsprüfung der drei Entwürfe konnte wegen nicht zuverlässig erreichbarer Terminaleingabe noch nicht ausgeführt werden; eine Kopiervorlage ist damit weiterhin nicht belegt. Der bestätigte Preisstand der Angebote 3/166 ist keine allgemeine Preisfreigabe für andere Kundenangebote.


## 29.09.2026 – Angebot 6: aktuellen und historischen Tarifstand getrennt

Nach Fortsetzung des vorgeschlagenen Vorgehens durch den Nutzer wurde die Trennung produktiv transaktional angewendet. Baustein 184 bleibt aktiv und enthält unverändert Matrix 38 / Tarif 7 „Kapfenberg * 5 Zonen“ mit vier Zeilen, 20 Preiszellen und 20 Tarifpositionen. Seine Auswahl `freight_tariff_set_id` wurde von 1 auf 7 berichtigt; die übrigen Formularwerte bleiben erhalten.

Die 55 zusätzlichen Tarif-1-Positionen und der leere Matrixkopf 37 wurden ausschließlich dem neuen **inaktiven Baustein 8410**, „Historischer Tarifstand - EUP / Oesterreich“, zugeordnet. Preise, Mengen, übrige Positionsfelder sowie bestehende Matrixzeilen und Preiszellen bleiben unverändert. Alle bestehenden Datensätze wurden vor Commit gegen die Sicherung auf ausschließlich erlaubte Zuordnungsänderungen geprüft. Es wurde nichts gelöscht, kein Versand ausgelöst und kein bestehendes Versandarchiv ersetzt.

Unmittelbare hashgeprüfte Sicherung vor dem Schreiblauf: `private/offer-recovery-backups/offer-6-before-history-split-20260929-124324.json`; SHA-256 `8bf04f66a1394d9db46f1688bac091d41b68de03832c919efc0957ac07ded97b`. Ergebnis: `COMMITTED archive_block=8410 historical_lines=55 active_lines=20 old_prices_rows_cells_unchanged=yes`.

Der historische Matrixkopf 37 hat weiterhin keine Zeilen oder Preiszellen. Der Baustein dient dem Erhalt des Altbestands, ist jedoch **nicht zur ungeprüften Reaktivierung geeignet**. Vor einer späteren Verwendung ist dessen Matrix separat aus belegten Quellen wiederherzustellen und fachlich abzunehmen. Die Einordnung als inaktiv erfolgt über den vorhandenen Bausteinstatus; der Recovery-Service wurde hierfür nicht verändert.

Der unabhängige Nur-Lese-Einzellauf für Angebot 6 bestätigt 75 gescannte Positionen: 20 vollständig, 55 inaktiv, 0 reparierbar, 0 manuell zu prüfen, 0 fehlende Matrix-Mandantenzuordnungen und keine Befunde. Die 20 aktiven Nettopreise sind unverändert:

| Paletten | Zone 1 | Zone 2 | Zone 3 | Zone 4 | Zone 5 |
| --- | ---: | ---: | ---: | ---: | ---: |
| 1 | 67,72 | 75,07 | 84,75 | 92,12 | 99,11 |
| 2 | 66,04 | 73,19 | 82,64 | 89,82 | 96,64 |
| 3 | 63,21 | 70,06 | 79,11 | 85,97 | 92,50 |
| WP | 54,17 | 60,04 | 67,80 | 73,69 | 79,29 |

**PDF-Abnahme nach Änderung noch offen:** Der Aufruf `/system/offers/pdf?id=6` wurde zur Anmeldung umgeleitet. Nach Auswahl der bestehenden Microsoft-Anmeldung war die Browsersteuerung nicht mehr erreichbar. Die frühere Sichtprüfung der achtseitigen PDF und der Datenvergleich ersetzen keine abschließende Sichtprüfung nach dieser Änderung. Auch die Web-Prüfseite wurde danach nicht erfolgreich aktualisiert.

### Neuer produktiver Gesamtstand und verbleibende Entwürfe

Der unabhängig ausgeführte lesende Service-Gesamtlauf bestätigt **592 Angebote, 35 aktive Frachtblöcke, 3.822 Positionen: 1.845 vollständig, 1.977 inaktiv-historisch, 0 manuell zu prüfen, 0 reparierbar und 0 fehlende Matrix-Mandantenzuordnungen**. Damit sind alle 55 bisherigen `tariff_snapshot_mismatch`-Befunde geschlossen. Es verbleiben genau vier Objektbefunde `missing_matrix_snapshot` in drei Angeboten:

- Angebot 209 / AN26-00208: Bausteine 2969 und 2978.
- Angebot 210 / AN26-00209: Baustein 2986.
- Angebot 430 / WEL26-00424: Baustein 5084.

Die ergänzende Audit-Abfrage zu `offer.created`, `offer.duplicated` und `offer.version_created` hat für diese Entwürfe keine Kopierherkunft belegt. Damit ist keine sichere Preisquelle nachgewiesen. Die drei Entwürfe wurden nicht geändert. Für die weitere Bearbeitung werden eine konkrete Preisvorlage oder die fachliche Entscheidung über die benötigten leeren Matrixbausteine benötigt; der bestätigte Preisstand von 3/166 gilt nicht automatisch für diese Angebote.


## 29.09.2026 – PDF-Sichtprüfung nachgeholt; Beschreibungsfehler eingegrenzt

Nach Anmeldung wurde `/system/offers/pdf?id=6` erneut geöffnet. Die PDF umfasst acht Seiten; Seite 2 zeigt alle vier Zeilen (1, 2, 3 Paletten und WP) mit fünf Zonen. Der dritte Preis in Zone 1 beträgt **63,21 EUR**. Die obige Dokumentation enthielt zuvor irrtümlich 63,11 EUR; ausschließlich dieser Übertragungsfehler in der Dokumentation wurde berichtigt, keine Preisänderung vorgenommen.

Die aktuelle Matrixbeschreibung zeigt einen serialisierten Editor.js-Inhalt mit einem leeren Absatz (`<br>`) als sichtbaren Text. Ursache im Code: `OfferFreightPdfRenderer` übergab die gespeicherte Beschreibung unverarbeitet an das HTML-escapende Matrixtemplate. Das ist ein Ausgabefehler und kein fehlender Matrixpreis.

Lokale Korrektur: Beschreibung mit dem bestehenden `editorjs_plain_text()` in Text umwandeln; leere Editor-Inhalte ergeben keine Beschreibung, vorhandene Zeilenumbrüche bleiben im PDF erhalten. Klartext bleibt escaped. Die Hilfsfunktionen werden auch beim isolierten Aufruf des Renderers geladen. Keine Datenbank-, Preis-, Mandanten- oder Archivänderung. Regressionen für leere und gefüllte Editor-Beschreibungen, Escaping, Unveränderlichkeit der Eingabe und Rendering ohne Datenbankzugriff erfolgreich, ebenso bestehende Matrixpreis-/Abmessungsprüfungen und die echte mehrseitige PDF-Erzeugung im Renderertest.

**Noch nicht produktiv bereitgestellt:** Die Plesk-Sitzung ist abgelaufen; erneute Anmeldung angefragt. Nach Bereitstellung der beiden Darstellungsdateien ist Seite 2 erneut auf verschwundenen JSON-Text und unveränderte Preise zu prüfen. Daher noch keine uneingeschränkte PDF-Endabnahme.

Die Web-Prüfseite wurde erfolgreich neu geladen: **596 Angebote, 35 aktive Frachtblöcke, 3.822 Positionen, 1.845 vollständig, 1.977 inaktiv, 0 manuell zu prüfen, 0 exakt reparierbar, 0 fehlende Mandantenzuordnungen**. Weiterhin drei Angebote mit insgesamt vier `missing_matrix_snapshot`-Befunden: 209 (zweimal), 210 und 430 (je einmal). Angebot 6 erscheint nicht mehr unter den Frachtstandbefunden. Die vorherigen 592 Angebote beziehen sich auf den älteren Prüflauf.


## 29.09.2026 – PDF-Ausgabekorrektur produktiv abgeschlossen

Nach wieder verfügbarer Plesk-Sitzung wurden ausschließlich `app/Views/OfferFreightPdfRenderer.php` und `app/Views/offers/freight/matrix-pdf.php` bereitgestellt. Beide produktiven Ausgangsdateien entsprachen exakt dem lokal getesteten Ausgangsstand. Der erste Versuch brach vor jeder Dateiänderung am falschen relativen Sicherungspfad ab; nach Prüfung des vorhandenen privaten Verzeichnisses wurde der Vorgang erfolgreich durchgeführt.

Sicherung beider unveränderten Ausgangsdateien samt Manifest außerhalb von `httpdocs`: `../private/pdf-matrix-description-20260929-163625/` (Pfad relativ zu `~/httpdocs`). Dateien und Manifest sind mit Modus 0600, der Sicherungsordner mit 0700 abgelegt. Ausgangsstand, Sicherungsinhalt und erzeugter Zielstand wurden per SHA-256 geprüft; PHP-Syntax vor Austausch validiert. Beide Serverdateien entsprechen bytegenau dem getesteten lokalen Zielstand:

| Datei | SHA-256 nach Bereitstellung |
| --- | --- |
| `app/Views/OfferFreightPdfRenderer.php` | `dd09354ea55d3986bc01def6c4b81aec57df4dce6dba7c6e52ab5c7c8999150e` |
| `app/Views/offers/freight/matrix-pdf.php` | `96cfedc78df6df1c8786023747a2b9c2acabf4ec7d59320e5df492c38cb61e00` |

Die produktive PDF von Angebot 6 wurde anschließend neu geladen. Visuelle Kontrolle von Seite 2: **kein JSON-Text mehr**, alle 20 Preise gegenüber der unmittelbar vorherigen Ausgabe unverändert (einschließlich 63,21 EUR bei 3 Paletten / Zone 1), vier Zeilen, fünf Zonen, weiterhin acht PDF-Seiten. Der offene Prüfpunkt zur Frachtmatrix-Ausgabe von Angebot 6 ist damit geschlossen. Es gab keine weiteren Datenänderungen, keinen Versand und keine Ersetzung archivierter PDFs. Diese Abnahme betrifft die Frachtmatrix und ist keine erneute Vollabnahme aller übrigen Angebotsinhalte.

Die letzten globalen Frachtprüfzahlen bleiben der zuvor dokumentierte Web-Lauf mit 596 Angeboten und den vier offenen Matrixständen in 209/210/430. Die Darstellungskorrektur ändert keine Frachtstanddaten; kein zusätzlicher Gesamtlauf erforderlich.


## 29.09.2026 – Nutzerentscheidung zu den verbleibenden Entwürfen

Die Entwürfe 209, 210 und 430 mit vier fehlenden Matrizen bleiben ausdrücklich offen und unverändert. Keine Deaktivierung, Preisübernahme oder Unterdrückung ihrer Prüfbefunde. Weitere Arbeit erfolgt unabhängig davon am Archiv-/Freigabeübergang; siehe [Archiv- und Freigabebestand](angebot-archiv-freigabe-bestand.md).
