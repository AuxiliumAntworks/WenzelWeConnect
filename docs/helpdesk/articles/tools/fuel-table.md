---
slug: tools/fuel-table
title: Treibstofftabelle und Preisentwicklung
summary: Österreichische Treibstoffpreise prüfen, Datenstand erkennen und die zentrale Datenquelle aktualisieren.
category: Tools
keywords:
  - Treibstofftabelle
  - Treibstoffpreise
  - Diesel
  - Eurosuper
  - Heizöl
  - BMWET
  - Cache
verified_build: v1443
verified_at: 2026-07-17
---
# Treibstofftabelle und Preisentwicklung

![Live-Ansicht: Treibstofftabelle und Preisentwicklung](helpdesk:live-fuel-table.png)

## Bedienreferenz

### Auf dieser Seite

- Die Seite zeigt Treibstoffpreise, Datenquelle, Einlesezeitpunkt und Cachezustand.
- Aktuelle Werte stammen aus der zentral angebundenen Quelle; Fallback kennzeichnet gespeicherte Werte.
- Preisentwicklung ist nach Stichtag und Kraftstoffart zu lesen.

### Funktionen und Schaltflächen

- **Aktualisieren** lädt die Quelle unabhängig vom Cachealter neu.
- **Quelle** öffnet die fachliche Ursprungsquelle.

### Filter und Auswahlmöglichkeiten

- Die Tabelle selbst hat derzeit keine Eingabefilter. Stichtag, Kraftstoffart und Sortierung werden über die dargestellten Tabellenbereiche beziehungsweise Spalten gelesen.
- Bei fehlenden Tagen immer Datenstand und Fallbackhinweis prüfen.

### Querverweise

- [Navigation](/admin/help/article?slug=getting-started%2Fnavigation)
- [Angebotsbausteine](/admin/help/article?slug=offers%2Fblocks)


Die Treibstofftabelle zeigt die österreichischen Preiswerte der zentralen BMWET-Datenquelle für die letzten zwei Jahre. Diesel, Eurosuper 95, Super Plus und Heizöl werden tabellarisch sowie als zeitlicher Verlauf dargestellt.

## Datenstand prüfen

1. Prüfen Sie oberhalb der Tabelle den Zeitpunkt **Zuletzt eingelesen**.
2. Der Hinweis **Cache aktuell** bedeutet, dass die zentral gespeicherten Daten verwendet werden können.
3. **Cache älter als 1 Stunde / Fallback** weist darauf hin, dass zuletzt gespeicherte Werte angezeigt werden.
4. Vergleichen Sie bei Bedarf den gewünschten Stichtag und die Kraftstoffart in der Tabelle.

Die Treibstofftabelle und das Dashboard verwenden dieselben zwischengespeicherten Werte. Eine Aktualisierung wirkt daher systemweit.

## Preisentwicklung lesen

- Jede Farbe steht für eine Kraftstoff- oder Heizölart.
- Die horizontale Achse bildet den Zeitraum ab.
- Die vertikale Achse zeigt den Preis in Euro mit drei Nachkommastellen.
- Fehlende Werte werden nicht als Nullpreis in die Linie aufgenommen.

## Daten aktualisieren

Die Schaltfläche **Aktualisieren** ist ausschließlich für Superadmins sichtbar.

1. Klicken Sie auf **Aktualisieren**.
2. Das System liest die BMWET-Daten unabhängig vom aktuellen Cachealter erneut ein.
3. Prüfen Sie anschließend den neuen Einlesezeitpunkt und die angezeigten Werte.

Ohne manuelle Aktualisierung werden externe Daten frühestens nach einer Stunde erneut eingelesen. Über **Quelle** öffnen Sie die zugrunde liegende Seite des Ministeriums in einem neuen Browser-Tab.

## Warnungen und fehlende Daten

Kann die externe Quelle nicht gelesen werden, zeigt das System einen Hinweis. Sind ältere Cachewerte vorhanden, bleiben diese als Fallback sichtbar. Ohne verwendbare Cachewerte erscheint die Meldung, dass keine Treibstoffpreise für die letzten zwei Jahre vorhanden sind.

> Veraltete Fallbackwerte sind weiterhin ablesbar, sollten aber vor einer preisrelevanten Entscheidung anhand des Einlesezeitpunkts geprüft werden.
