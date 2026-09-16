# 22 – Neuer Shipping.net-Umsatzimport: noch nicht freigegebenes Format

Stand: 09.09.2026. **Die neue Umsatzverarbeitung ist noch nicht implementiert.** Die gelieferte Datei `addresses.20260827233153.csv` enthält Unternehmensadressen, keine Umsatz-/Kosten-/Buchungsspalten. Sie definiert ausschließlich Funktion 1, siehe [Kapitel 21](21-shippingnet-unternehmen.md).

**Planungsergänzung 16.09.2026:** Künftig sollen zusätzlich Translogica-Umsätze über ausschließlich lesende Herstellerviews angebunden werden, mit eigenem Quelladapter. Der [Projektauftrag Mandantenfähigkeit, Abschnitt 3.9](../_docs/projektauftrag-mandantenfaehigkeit.md#39-datenherkunft-adressqualität-und-externe-systemnummern) definiert gemeinsame und mandantenspezifische Systemnummern. Eine gemeinsame TL-/BMD-Nummer identifiziert nicht den Umsatzmandanten. Laut Auftraggeber sind beide Umsatzquellen vollständig getrennt. Eine Mandantenkennzeichnung wird erwartet, muss jedoch an den tatsächlichen CSV-/View-Feldern bestätigt werden. Nach geprüfter Mandantenzuordnung und einheitlicher Betrags-/Periodendefinition können die Quellen addiert werden; gleichlautende Nummern verschiedener Quellen sind keine Dublette. CSV-/View-Details folgen, bestehender Betrieb bleibt unverändert.

Der bisherige generische Shipping.net-/Translogica-Importer, seine Profileditoren und der gemeinsame Import-Cron sind entfernt. Alte Cronaufgaben müssen beim Deployment deaktiviert werden. Bestehende Umsatzdaten und lesende Auswertungen bleiben verfügbar; sie sind kein Beleg für vollständige oder korrekt importierte Umsätze. Insbesondere werden Umsätze weiterhin nicht für Unternehmensfilter oder die Erkennung von Neukunden herangezogen.

## Benötigte Eingabedaten

**Quellen je Mandant:** Wenzel und WeCombi nutzen aktuell Shipping.net und Translogica, Global Mind derzeit nur Translogica. Weitere Kombinationen, insbesondere Shipping.net für Global Mind, sind über Konfiguration ohne Programmänderung vorzusehen. Jeder Umsatz benötigt weiterhin einen überprüfbaren Mandantenbezug; die Quellenfreigabe allein unterscheidet Wenzel und WeCombi innerhalb von Shipping.net nicht.

Vor Implementierung des neuen Umsatzparsers ist eine reale, gegebenenfalls anonymisierte Umsatz-CSV erforderlich, einschließlich Kopfzeile und mindestens eines Datensatzes. Zu klären sind:

- Separater Ordner für Umsatzdateien. Dateinamen dürfen variieren; keine Vermischung mit dem Adressverzeichnis.
- Kundennummer-Referenz zur `BusinessPartnerNumber`, eindeutiger Buchungsschlüssel, Buchungs-/Leistungsdatum beziehungsweise Periode.
- Bedeutung von Umsatz, Kosten, Deckungsbeitrag, Vorzeichen, Dezimal-/Tausendertrennzeichen, Währung und Netto-/Bruttowerten.
- Vollbestand oder Änderungen; Korrekturen/Stornos sowie Verhalten bei wiederholten oder überlappenden Dateien.
- Tatsächliches Trennzeichen, Encoding und Umgang mit ungültigen Zeilen.

## Verbindliche Umsetzung nach Vorliegen der Musterdatei

Eigener Controller, Berechnung, Repository, Ergebnisliste, Einstellungen und Cron-Wrapper; eigene Ordner `processing/success/error`, Sperre, Zeitplan und Benachrichtigungsempfänger. Kein Translogica-Zweig und keine Wiederverwendung alter Importprofile. Die Funktion liest ausschließlich die Shipping.net-Zuordnungen aus `customer_external_ids`, verändert diese niemals und legt keine Kunden oder Niederlassungen an.

Simulation und echter Lauf verwenden denselben Berechnungscode. Simulation liest die vollständige Datei und die Zuordnungen, erzeugt das vollständige Ergebnis, schreibt keine Daten und verschiebt keine Quelldateien. Tests müssen Schreibversuche verhindern und Vor-/Nachzustände prüfen. Erst nach Sichtprüfung darf ein manueller oder automatischer produktiver Import aktiviert werden. Die Fachregeln für Buchungs-Idempotenz und Korrekturen werden anhand der gelieferten Umsatzdatei festgelegt, nicht geraten.
