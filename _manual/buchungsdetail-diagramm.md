# Buchungsdetail: Kennzahlen als Diagramm (20.11.2026)

Status: lokal geprüft, im Projektordner bereitgestellt; nicht hochgeladen, nicht produktiv abgenommen. Alle Mandanten, alle Quellen (Nutzerentscheidung).

## Auftrag und Entscheidungen
Seite `/system/revenue/bookings/show`: Kennzahlen als Diagramm in Kombination mit den Quelldaten, Anteil Treibstoffzuschlag. Freigegebene Variante: Balken + gegliederte Quelldaten; Karten „Buchung“, „Interne Zuordnung“, „Import“ unverändert.

- Karte „Kennzahlen“: Umsatz groß, Balken „Kosten | Deckungsbeitrag“ mit Beträgen und Anteilen; bei Translogica zusätzlich „Fracht ohne Treibstoffzuschlag | Treibstoffzuschlag“ und die Zeile „Verrechnet · €/km · €/t“ (km = Gesamt-km der Tour anteilig, t aus Gewicht). Darunter nur noch abweichender berechneter DB und importierter DB-%, sonst keine doppelte Liste. Negativer DB wird rot ausgewiesen.
- Quelldaten bei Translogica gegliedert in „Auftrag“, „Leistung“ und „Belege“ (Tabelle mit Belegart, Datum, Betrag mit Vorzeichen, Summe „Verrechnet“; Gutschriftsanforderungen als „zählt nicht“). Andere Quellen behalten die Karte „Quelldaten“.

## Umsetzung
`TranslogicaRevenueDetail` liest die gespeicherten Rohdaten eines Auftrags (über die Auftragsnummer) und rechnet mit `TranslogicaRevenueRules` – kein Zugriff auf Translogica. `RevenueRenderer::bookingFigures()`/`bookingSourceData()`, CSS-Abschnitt „Buchungsdetail: Kennzahlen als Balken“ in `wc-design-system.css`.

## Prüfungen
Tests `revenue_navigation_renderer_test.php`, `revenue_module_decomposition_test.php`, `translogica_revenue_mariadb_test.php`, `composer check`. Browser lokal (synthetisch) 1440 und 390 px: Buchung mit Treibstoffzuschlag, mit Sammelrechnung/Storno/Neurechnung, Shipping.net mit negativem DB; kein horizontaler Seiten-Scroll (Belegtabelle scrollt mobil in ihrem Rahmen), keine JS-Fehler. Nachweise `nachweise/buchungsdetail-diagramm-20261120/`. Zielsystem nicht geprüft.

Sicherung: `../WeConnect-Sicherungen/20261120-buchungsdetail-diagramm/`. Manifest `buchungsdetail-diagramm-upload.json`.
