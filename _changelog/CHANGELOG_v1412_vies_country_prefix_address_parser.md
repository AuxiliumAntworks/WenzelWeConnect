# v1412 – VIES-Adressparser: Länderpräfix vor PLZ

## Fehlerbild
- Eindeutige VIES-Adressen wie `AT-8960 Öblarn` wurden nicht automatisch zerlegt.
- Der bisherige Parser erwartete bei österreichischen Adressen ausschließlich `8960 Öblarn`.

## Korrektur
- Zweistellige Länderpräfixe vor der Postleitzahl werden nun optional erkannt, beispielsweise:
  - `AT-8960 Öblarn`
  - `DE-80331 München`
  - `FR-75001 Paris`
  - `PL-00-001 Warszawa`
- Leerzeichen sowie kurze, mittlere und lange Bindestriche zwischen Länderpräfix und PLZ werden unterstützt.
- Das Länderpräfix wird nicht in die PLZ übernommen.
- Griechische VIES-Präfixe `EL` und interne Länderkennung `GR` bleiben kompatibel.
- Einzeilige VIES-Adressen mit Straße und anschließender Postzeile werden weiterhin unterstützt.

## Ergebnis für den gemeldeten Fall
- Straße: `Niederöblarn 72/Top 2`
- PLZ: `8960`
- Ort: `Öblarn`
- Land: `AT`

## Datenbank
- Keine Migration erforderlich.
