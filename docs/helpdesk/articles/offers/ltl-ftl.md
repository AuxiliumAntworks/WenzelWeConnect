---
slug: offers/ltl-ftl
title: Frachtkosten Teil- und Komplettladung bearbeiten
summary: Relationen, Leistungsart und Frachtpreise für Teil- und Komplettladungen pflegen.
category: Angebote
keywords:
  - Frachtkosten Teilladung Komplettladung
  - Relation
  - Fracht Teilladung
  - Komplettladung
verified_build: v1444
verified_at: 2026-07-17
---
# Frachtkosten Teil- und Komplettladung bearbeiten

![Live-Ansicht: Frachtkosten Teil- und Komplettladung bearbeiten](helpdesk:live-offer-edit-muster.png)

## Bedienreferenz

### Auf dieser Seite

- Jede Relation beschreibt Absender, Empfänger, Leistungsart, Preis, Einheit und Bedingungen.
- Mehrere Relationen werden getrennt gespeichert und im PDF ausgegeben.
- Unvollständige Positionen erzeugen eine blockierende Angebotsprüfung.

### Funktionen und Schaltflächen

- Relation hinzufügen ergänzt eine Strecke; Entfernen löscht nur diese Relation.
- Speichern übernimmt alle Relationen; PDF öffnen prüft die Ausgabe.

### Filter und Auswahlmöglichkeiten

- Leistungsart unterscheidet Teilladung und Komplettladung; Ladeart umfasst seitlich, Heck, kombiniert oder Kran.
- ADR, B2C, Aviso, Ladebordwand und Lademitteltausch sind kombinierbare Leistungsmerkmale.
- Länderauswahl und Lademittel grenzen die zulässigen Eingaben ein.

### Querverweise

- [Angebotsbausteine](/admin/help/article?slug=offers%2Fblocks)
- [Schnell-Preisanfrage](/admin/help/article?slug=price-requests%2Fcreate)
- [Angebotsprüfung](/admin/help/article?slug=offers%2Fpdf-validation)


## Relation erfassen

1. Öffnen Sie den Baustein **Frachtkosten Teil- und Komplettladung**.
2. Legen Sie für jede angebotene Strecke eine Relation an.
3. Erfassen Sie Ausgangs- und Zielgebiet sowie die angebotene Leistungsart.
4. Hinterlegen Sie Frachtpreis, Einheit und preisrelevante Bedingungen.
5. Speichern Sie den Baustein.

## Bezeichnung im Angebot

Die Relation wird automatisch nummeriert. Für eine Teilladung-Fracht lautet die fachliche Bezeichnung beispielsweise:

```text
RELATION 01
Fracht Teilladung
```

Die Bezeichnung **Teilladung Tagespreis** gehört nicht in den regulären Baustein **Frachtkosten Teil- und Komplettladung**. Tagespreise werden im eigenen Tagespreisbaustein gepflegt.

## Pauschalpreis bis zu einer Menge

Aktivieren Sie unter dem Lademittel **Preis bis x Lademittel**, wenn der Preis für jede Menge bis zur eingetragenen Anzahl gleich bleibt. Bei Anzahl **7** und Lademittel **Lademeter** erscheint im Angebot **Bis 7 Lademeter**. Der Preis wird einmal als Pauschalpreis berechnet. Ohne Häkchen wird wie bisher Anzahl × Einzelpreis berechnet.

## Prüfung

- Jede Relation besitzt eine eindeutige Strecke.
- Teilladung und Komplettladung sind fachlich korrekt gewählt.
- Preis und Einheit passen zusammen.
- PDF zeigt die gewünschte Relationsbezeichnung.
