# Excel-Matriximport: freie Kopftexte und wählbare Preisbasis

Stand: 08.10.2026. Isoliert umgesetzt und lokal geprüft; abgegrenztes Paket im normalen Projektordner für Nutzerupload bereitgestellt. Kein Upload und keine produktive Schreib-/Importaktion durch den Agenten.

## Verhalten

Nutzerauftrag: Titelzeilen und freie Texte vor „Zone 1“ ignorieren. Land und Lademittel stammen bei diesen Zonentabellen aus der ausgewählten Matrix. Der vorgelegte Text mit `dfgdfgfd`, zusätzlicher IBC-Titelzeile, sieben PLZ-Zeilen und separater `Pal.`-Spalte wird erkannt. Titelmaße und Titelgewichte überschreiben keine Matrixdaten.

Im Excel-Import steht neben dem Absendeort die verpflichtende Auswahl **Palettenpreise** / **Sendungspreise**, zunächst ohne Vorauswahl:

- Palettenpreise (FP): Quellbetrag je Palette unverändert übernehmen.
- Sendungspreise (VP): Quellbetrag durch die Menge der jeweiligen Staffel teilen, mit der bestehenden Rundung auf zwei Nachkommastellen. Beispiel: 45,34 EUR für zwei Paletten ergeben 22,67 EUR je Palette.

Die Auswahl gilt bei Vorschau, anschließender Bestätigung und Direktimport mit Text oder CSV-Datei. In der Vorschau wird sie als versteckter Formularwert weitergegeben. Beim Speichern wird der unveränderte Quelltext mit derselben Auswahl neu geprüft; bereits umgerechnete Vorschauwerte werden nicht erneut geteilt. Der bestehende Direktimport-Button wird auch bei mitgesendeter Vorschau-Aktion richtig zugeordnet.

Die übermittelte Vorlage ergibt sechs Staffeln, sechs Zonen und 36 Preise. PLZ-Zuordnung:

| Zone | PLZ-Bereiche |
| --- | --- |
| 1 | 80–85, 74–75 |
| 2 | 23–28, 70–73, 86–89, 90–94 |
| 3 | 10–15, 20–22, 30–37, 40, 43–46, 50–52, 95–98 |
| 4 | 38–39, 41–42, 47, 53–57 |
| 5 | 60–64, 48–49, 99 |
| 6 | 65–69 |

Bestehende numerische Zonen/FP/VP/WP-Formate und technische LDM-/Gewichtsspalten bleiben unterstützt. Die neue ausdrückliche Preisbasis überschreibt FP/VP-Vorgaben der Quelle; WP-Zusatzpreise bleiben Zusatzpreise. Bei LDM-Staffeln wird ein ausgewählter Sendungspreis durch den tatsächlichen LDM-Wert geteilt, nicht durch die interne Zeilennummer. Bereits geöffnete alte Formulare und bestehende interne Aufrufer ohne neuen Auswahlwert behalten ihren bisherigen Importvertrag; sie werden durch die Bereitstellung nicht ungültig. Ein vorhandener, aber leerer oder unbekannter Auswahlwert wird abgewiesen.

## Upload und Rückweg

Ausschließlich die zehn Laufzeitdateien aus [matrix-import-preisbasis-upload.json](matrix-import-preisbasis-upload.json) in der dort angegebenen Reihenfolge hochladen. Die neuen Klassen/Teilviews und Parser-/Servicedateien kommen vor Controller und Formularen. Bestehende Dateien vor Austausch sichern. Tests und Dokumentation müssen nicht auf den Produktivserver.

Keine Datenbankmigration, Einstellung, neue Runtime-Abhängigkeit oder Asset-Datei erforderlich. Neue Formulare nach normalem Neuladen verwenden die Auswahl. Bestehende Berechtigungs-, CSRF-, Speicher- und Zonenmodellprüfungen bleiben an ihren bisherigen Stellen.

Rückweg: die acht gesicherten vorhandenen Laufzeitdateien als zusammengehörigen Stand wiederherstellen. Die dann unbenutzten zwei neuen Dateien können liegen bleiben. Keine Datenbank zurückspielen; bereits importierte Preise liegen im unveränderten bestehenden Speicherformat vor.

## Prüfungen

- Ausgangsfehler mit dem exakten Nutzerbeispiel reproduziert.
- Beide Preisarten, alle 36 Werte, sechs PLZ-Zuordnungen, Quellzeilen, Wiederholung, Tabulator/Semikolon/Markdown/quotierte Zellen, UTF-8/Windows-1252, BOM/CRLF, geschützte Leerzeichen und gekürzte Leerzellen geprüft.
- Freie/fehlende Kopftexte sowie widersprechende Titel-/Metazeilen ignoriert. Fehlende Preise, ungültige Preise/Einheiten, doppelte Zonen, fehlende PLZ und Zusatzspalten abgewiesen.
- Native MariaDB ausschließlich über eine lokale Instanz ohne Netzwerk und mit temporären synthetischen Datenbanken: beide Preisarten speichern/neuladen/ersetzen/aktualisieren/wiederholen, vorhandenes Zonenmodell wiederverwenden, Fehler ohne Preisänderung. Eine ausgewählte DE-/IBC-Matrix bleibt trotz AT-/Paletten-Quelltext DE/IBC; Vorschau zeigt das gewählte Lademittel. Testdatenbanken anschließend gelöscht.
- Bisherige Euro-/Einweg-/1100-kg-, Einzelpreis-, Zonenblock-, LDM-, Format-, Speicher-, Schema- und Auslagerungsregressionen bestanden. Architekturtest auf den neuen Importauswahl-Service angepasst.
- Tatsächliche Formular-/Vorschau-Views in synthetischer Browserhülle bei 1440 und 390 px geprüft: gesamtes Formular, Pflichtauswahl, beide Auswahlzustände, langer Standortname, fluchtende Feldoberkanten/-höhen, mobile Einspaltigkeit, Vorschau/Bestätigung, Fehlerdarstellung und Direktimport per Datei. Die Browserhülle simuliert die HTTP-Koordination; den echten Speicherweg decken die MariaDB-Tests ab.
- Lesend gesicherter Server-Altstand und neuer Stand lokal visuell verglichen. Bestehende Preise-/Kopier-/Filterbereiche erhalten; keine neue CSS-/JS-Datei. Globales `wc-form-grid`/`wc-field` verwendet. Rücksprünge der drei bearbeiteten Seiten über `page_back_action()` im gemeinsamen Kopf, doppelte Rücksprünge entfernt, Ziele erhalten.
- PHP-Syntax und `tools/graphics-guidelines-check.php` ausgeführt. Im betroffenen Bereich meldet der Check nur das unveränderte vorhandene `w-matrix-hero`-Muster.
- Neun bestehende Dateien aus Parser-/Controller-/Viewpfad vor Umsetzung und vor Bereitstellung lesend per SFTP abgeglichen, ohne Abweichung zum lokalen Ausgangsstand. Keine Serverdatei geschrieben.

## Grenzen und offene Abnahme

**Bereitgestellt, nicht hochgeladen oder produktiv abgenommen.** Zielsystemprüfung bleibt nach Nutzerupload offen. Abschlusskriterium: Nach normalem Neuladen erscheint die Auswahl im echten Importformular; beide Preisarten werden in Vorschau und Bestätigung korrekt übertragen, Land/Lademittel bleiben bei der gewählten Matrix. Desktop und Mobil sowie den tatsächlich angemeldeten Ablauf kontrollieren. Keine operative Matrix allein zu Testzwecken überschreiben.

Die Browserprüfung nutzt echte Views und gemeinsame Styles, aber keine vollständig angemeldete Produktivsitzung. Kein erneuter vollständiger Rollen-/Sysadmin-Audit, keine operative Schreibprobe. Bestehende Scrolltabellen und alte Accordion-/Textimportgestaltung wurden nicht allgemein umgebaut; mobile Umbrüche alter Accordion-Kennzeichnungen und das vorhandene schlichte Textimportfeld bleiben Bestandsabweichungen außerhalb der neuen Auswahl. Deshalb keine allgemeine Designrichtlinienkonformität der gesamten Seite behauptet.
