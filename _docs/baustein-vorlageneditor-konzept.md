# Konzept für einen visuellen Baustein und PDF Vorlageneditor

Stand: 14.10.2026. Status: Idee für spätere Wiederaufnahme, auf Nutzerwunsch gespeichert. Kein Umsetzungsauftrag und keine Freigabe zur Änderung bestehender Oberflächen, PDF-Layouts oder fachlicher Abläufe.

## Ziel und Nutzerwunsch

Bausteinvorlagen sollen frei gestaltet werden können: mit Texteditor, Variablenauswahl und präzisen Koordinaten. Ergänzend wünscht der Nutzer einfache Programmierregeln wie Wenn–Dann–Sonst und „Variable leer, dann …“. Die folgenden Funktionen und Umsetzungsschritte sind Vorschläge zur späteren Entscheidung.

## Gestaltung und Bedienung

Ein visueller Editor innerhalb der bestehenden Vorlagenreiter verbindet eine Seitenvorschau mit einer Elementliste und Eigenschaftenfeldern. Vorlagen wie Jahresofferte und Tagespreisofferte erhalten unabhängig wartbare Einstellungen. Ein Vorlagenwechsel verändert keine gespeicherten Angebotsbausteine.

| Element | Vorgeschlagene Gestaltung |
| --- | --- |
| Text und Variablen | Formatierter Text, durchsuchbare Variablenauswahl, Beispielwerte |
| Logo, Titel und feste Angaben | Verschieben sowie X/Y, Breite und Höhe in Millimetern; Koordinatenursprung ausdrücklich festlegen |
| Anschrift und Einleitung | Automatische Höhe und relative Abstände zum vorherigen Element |
| Tarif- und Leistungstabellen | Spaltenbreiten, Überschriften und Gestaltung; dynamische Zeilen und Seitenumbrüche |
| Kopf und Fuß | Geltung für erste Seite, Folgeseiten oder alle Seiten |

Feste Koordinaten und dynamischer Seitenfluss müssen zusammenwirken. Beispielsweise soll „10 mm unter dem Kundenblock“ ebenso möglich sein wie „Y = 80 mm“. Lange Namen, mehrere Ansprechpartner und umfangreiche Tabellen dürfen weder überlappen noch abgeschnitten oder stillschweigend unlesbar verkleinert werden. Ausgeblendete Elemente können ihren Platz freigeben oder bewusst reservieren.

Zusätzliche Ideen: Raster und Hilfslinien, bündiges Ausrichten, gleiche Abstände, Gruppierung, gesperrte Positionen, Rückgängig/Wiederholen und gezieltes Kopieren zwischen Vorlagen mit Änderungsübersicht. Auf Mobilgeräten bleiben Elementliste und Zahlenfelder bedienbar; Drag-and-drop ist eine Ergänzung.

## Bedingungen und einfache Regeln

Jedes Element und jede Gruppe kann Bedingungen erhalten. Ein Regelbaukasten bietet Wenn–Dann–Sonst ohne frei ausführbaren Programmcode.

| Wenn | Dann | Sonst |
| --- | --- | --- |
| Kundenlogo vorhanden | Logo anzeigen | Element ausblenden und Platz freigeben |
| Projekttitel ausgefüllt | Projekttitel unter Angebotstitel anzeigen | Zeile samt Abstand entfernen |
| Ansprechpartner vorhanden | Ansprechpartner ausgeben | Nur Firmenanschrift anzeigen |
| Variable leer | Ersatztext verwenden | Variablenwert anzeigen |
| Liste enthält Einträge | Tabelle mit Überschrift anzeigen | Gesamten Bereich ausblenden |
| Zuschlag größer als 0 | Zuschlagszeile anzeigen | Zeile ausblenden |

Die Beispiele beschreiben mögliche Regeln, keine beschlossene Änderung der aktuellen Ausgabe. Fachlich erforderliche Angaben und Hinweise müssen erhalten bleiben.

Für die erste Stufe vorgeschlagen:

- Prüfungen: leer/nicht leer, gleich/ungleich, größer/kleiner sowie Liste leer/enthält Einträge.
- Verknüpfungen: alle Bedingungen treffen zu (UND), mindestens eine trifft zu (ODER).
- Aktionen: Element oder Gruppe anzeigen/ausblenden, Ersatztext einsetzen, erlaubte Formatierung wählen.
- Platzverhalten: zusammenrücken oder Platz reservieren.
- Erklärung in der Bearbeitungsvorschau, beispielsweise „Ausgeblendet, weil Projekttitel leer ist“.

„Leer“ bedeutet bei Texten: fehlender Wert, leerer Text oder ausschließlich Leerzeichen. Die Zahl 0 ist nicht leer. Boolesche Werte, leere Listen und nicht verfügbare Variablen benötigen eigene eindeutige Regeln. Unbekannte Variablen und ungültige Typvergleiche sollen verständlich gemeldet werden. Tiefer verschachtelte Regeln können später ergänzt werden; zunächst bleiben Bedingungen überschaubar.

## Technische Umsetzungsidee

Layouts und Regeln als strukturierte, versionierte Daten je PDF-Vorlage und Baustein speichern. Ein Element beschreibt Typ, Variablenbindung, Position oder Bezugselement, Formatierung, Umbruchregeln und Bedingungen. Ein serverseitiger Validator prüft erlaubte Elemente, Variablen, Operationen, Wertebereiche und widersprüchliche oder zyklische Bezüge. Kein eval, PHP oder frei ausführbares JavaScript in Vorlagen; keine beliebigen externen Ressourcen laden.

Variablen müssen im jeweiligen Baustein tatsächlich auflösbar sein. Bilder, Listen und Tabellen sind eigene typisierte Elemente. Regeln steuern die Darstellung; Preisberechnung, Zugriffsrechte und fachliche Freigaben verbleiben in den bestehenden Diensten. Neue Implementierung in benannten Controllern, Services, Views und abgegrenzten Assets unter app/ beziehungsweise public/assets/, ohne Fachlogikerweiterung des Frontcontrollers oder der Übergangs-Handler.

Anknüpfungspunkte aus der lokalen Prüfung vom 14.10.2026:

- `app/Services/OfferBlockPdfTemplatePanel.php`: Vorlagenreiter für Deckblatt und Einleitung.
- `app/Services/OfferPdfCoverLayout.php`: gespeicherte Geometrie und Typografie des Deckblatts.
- `app/Services/OfferPdfTemplateLayout.php`: vorlagenspezifischer Seitenfluss von Deckblatt und Einleitung.
- `app/Services/EditorVariableCatalogService.php`: vorhandene Variablenmetadaten; kein pauschaler Nachweis der Verfügbarkeit in jedem PDF-Kontext.
- `app/Services/OfferPdfTemplateSettings.php`: bestehende Vorlagenpflege.
- `app/Tenancy/TenantOfferPdfRenderer.php`: PDF-Ausgabe aus erfasstem Datenstand.

Der tatsächlich ausgelieferte Produktivstand wurde für diese Ideenprüfung nicht aufgenommen. Vor späterer Umsetzung müssen diese Anknüpfungspunkte erneut gegen den aktuellen Stand geprüft werden.

mPDF unterstützt feste Positionen, schränkt jedoch unter anderem verschachtelte feste Positionierungen ein. Überlauf kann sichtbar bleiben, abgeschnitten oder automatisch verkleinert werden. Deshalb dynamische Inhalte im Seitenfluss halten und die tatsächliche PDF-Ausgabe als verbindliche Vorschau verwenden. Quelle: [mPDF zu festen Positionen](https://mpdf.github.io/what-else-can-i-do/fixed-position-blocks.html).

## Vorschau und Versionierung

Eine schnelle Bearbeitungsansicht wird durch eine echte PDF-Vorschau mit demselben Renderer wie die spätere Ausgabe ergänzt. Synthetische Prüfdaten sollen kurze/lange Namen, fehlende Werte, mehrere Kontakte und mehrseitige Tabellen abdecken. Überläufe, unaufgelöste Variablen und Regelentscheidungen werden sichtbar erklärt.

Entwurf und aktive Layoutversion getrennt halten; Änderungen vergleichen und frühere Layoutversionen gezielt wieder auswählen können. Historische PDFs, Archive und eingefrorene Angebotsstände unverändert erhalten. Die Wirkung neuer Layoutversionen auf bearbeitbare Bestandsangebote ist vor Umsetzung ausdrücklich festzulegen. Keine zusätzliche Angebotsfreigabe oder Änderung des bestehenden Versandablaufs aus diesem Konzept ableiten.

## Sicherheit und spätere Abnahme

Bestehende Mandantentrennung, aktuelle Konto- und Rollenprüfung, globale Sysadmin-Regel, CSRF/Formularbindung, Revisionskonflikterkennung und atomare Protokollierung erhalten. Auch Vorschauen und verwendete Medien benötigen die passenden Zugriffsprüfungen. Layoutregeln dürfen keine Daten außerhalb des autorisierten Angebotskontexts auflösen.

Die spätere Umsetzung berücksichtigt die projektweiten NIS2-Vorgaben mit passenden Nachweisen für sichere Eingabeverarbeitung, Abhängigkeiten, Protokollierung, Verfügbarkeit und datenerhaltenden Rückweg. Dieses Konzept trifft keine rechtliche Betroffenheitsentscheidung und behauptet keine NIS2-Konformität.

Vor Aktivierung: bestehende Ausgaben erfassen, isoliert entwickeln, Speichern/Neuladen und Rechte einschließlich Rollenentzug prüfen, PDFs mit langen und leeren Inhalten sowie Seitenumbrüchen vergleichen, mPDF und nativen Fallback fachlich absichern und die Oberfläche auf Desktop/Mobil prüfen. Bereitstellung, Aktivierung und produktive Abnahme bleiben getrennte Schritte.

## Wiederaufnahme und offene Entscheidungen

Empfohlener erster Umfang: Deckblatt und Einleitung einer ausgewählten PDF-Vorlage mit Variablen, Koordinaten, automatischen Höhen, einfachen Bedingungen und echter PDF-Vorschau. Danach Tabellen und komplexere Leistungsbausteine. Der größte Aufwand liegt im verlässlichen Seitenfluss und in der Übereinstimmung von Editor und PDF.

Vor einer Umsetzung entscheiden:

1. Welche Vorlage und welche Bausteine zuerst? Jahresofferte, Tagespreisofferte oder beide unabhängig? Auswirkungen auf andere PDF-Vorlagen ausdrücklich klären.
2. Welcher Texteditor soll verwendet werden? Noch keine Editorwahl getroffen.
3. Welche Layoutfreiheiten und Regelaktionen sind im ersten Umfang gewünscht, welche Pflichtinformationen bleiben geschützt?
4. Wie werden neue Layoutversionen aktiviert, und wie wirken sie auf bearbeitbare Bestandsangebote?

Bis zur Wiederaufnahme bleibt dies ein gespeichertes Konzept ohne Laufzeitänderung, Migration oder Aktivierung.
