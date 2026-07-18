---
slug: offers/ltl-ftl
title: Frachtkosten LTL/FTL bearbeiten
summary: Relationen, Leistungsart und Frachtpreise für Teil- und Komplettladungen pflegen.
category: Angebote
keywords:
  - Frachtkosten LTL FTL
  - Relation
  - Fracht LTL
  - Komplettladung
verified_build: v1444
verified_at: 2026-07-17
---
# Frachtkosten LTL/FTL bearbeiten

![Live-Ansicht: Frachtkosten LTL/FTL bearbeiten](helpdesk:live-offer-edit-muster.png)

## Bedienreferenz

### Auf dieser Seite

- Jede Relation beschreibt Absender, Empfänger, Leistungsart, Preis, Einheit und Bedingungen.
- Mehrere Relationen werden getrennt gespeichert und im PDF ausgegeben.
- Unvollständige Positionen erzeugen eine blockierende Angebotsprüfung.

### Funktionen und Schaltflächen

- Relation hinzufügen ergänzt eine Strecke; Entfernen löscht nur diese Relation.
- Speichern übernimmt alle Relationen; PDF öffnen prüft die Ausgabe.

### Filter und Auswahlmöglichkeiten

- Leistungsart unterscheidet LTL und FTL; Ladeart umfasst seitlich, Heck, kombiniert oder Kran.
- ADR, B2C, Aviso, Ladebordwand und Lademitteltausch sind kombinierbare Leistungsmerkmale.
- Länderauswahl und Lademittel grenzen die zulässigen Eingaben ein.

### Querverweise

- [Angebotsbausteine](/admin/help/article?slug=offers%2Fblocks)
- [Schnell-Preisanfrage](/admin/help/article?slug=price-requests%2Fcreate)
- [Angebotsprüfung](/admin/help/article?slug=offers%2Fpdf-validation)


## Relation erfassen

1. Öffnen Sie den Baustein **Frachtkosten LTL/FTL**.
2. Legen Sie für jede angebotene Strecke eine Relation an.
3. Erfassen Sie Ausgangs- und Zielgebiet sowie die angebotene Leistungsart.
4. Hinterlegen Sie Frachtpreis, Einheit und preisrelevante Bedingungen.
5. Speichern Sie den Baustein.

## Bezeichnung im Angebot

Die Relation wird automatisch nummeriert. Für eine LTL-Fracht lautet die fachliche Bezeichnung beispielsweise:

```text
RELATION 01
Fracht LTL
```

Die Bezeichnung **LTL Tagespreis** gehört nicht in den regulären Baustein **Frachtkosten LTL/FTL**. Tagespreise werden im eigenen Tagespreisbaustein gepflegt.

## Prüfung

- Jede Relation besitzt eine eindeutige Strecke.
- LTL und FTL sind fachlich korrekt gewählt.
- Preis und Einheit passen zusammen.
- PDF zeigt die gewünschte Relationsbezeichnung.
