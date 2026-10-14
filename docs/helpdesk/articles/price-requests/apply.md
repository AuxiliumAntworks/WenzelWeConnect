---
slug: price-requests/apply
title: Preisantwort in den Tagespreisbaustein übernehmen
summary: Konkrete Preisantwort auswählen, Werte übertragen und den zuständigen Disponenten speichern.
category: Preisanfragen
keywords:
  - Preis übernehmen
  - Tagespreisbaustein
  - Werte übernehmen
  - Disponent speichern
verified_build: v1444
verified_at: 2026-07-17
---
# Preisantwort in den Tagespreisbaustein übernehmen

![Live-Ansicht: Preisantwort in den Tagespreisbaustein übernehmen](helpdesk:live-price-request-create.png)

## Bedienreferenz

### Auf dieser Seite

- Die Übernahme kopiert nur eine konkrete beantwortete Preisantwort in den Tagespreisbaustein.
- Relation, Preis, Währung, Gültigkeit und Disponent müssen nach der Übernahme geprüft werden.
- Die Ursprungsanfrage bleibt als Nachweis verknüpft.

### Funktionen und Schaltflächen

- **Werte übernehmen** öffnet die Auswahl; **Übernehmen** kopiert die gewählte Antwort.
- Speichern übernimmt den Baustein; Abbrechen lässt ihn unverändert.

### Filter und Auswahlmöglichkeiten

- Statusfilter sollte auf Beantwortet stehen; Typ grenzt Teilladung, Stückgut oder Komplettladung ein.
- Kunde, Relation und Disponent helfen bei mehreren ähnlichen Antworten.
- Nur fachlich passende und noch gültige Antworten verwenden.

### Querverweise

- [Preisanfragen filtern](/admin/help/article?slug=price-requests%2Foverview)
- [Tagespreis bearbeiten](/admin/help/article?slug=offers%2Fspot-price)
- [Spot bis Auftrag](/admin/help/article?slug=workflows%2Fspot-to-order)


## Voraussetzungen

- Die Preisanfrage ist beantwortet.
- Der Tagespreisbaustein gehört zum richtigen Angebot.
- Strecke und Leistungsumfang der Antwort passen zum Angebot.

## Übernahme

1. Öffnen Sie im Tagespreisbaustein **Werte aus Schnell-Preisanfrage übernehmen**.
2. Suchen Sie die konkrete beantwortete Anfrage.
3. Wählen Sie die Antwort.
4. Prüfen Sie alle übernommenen Relations- und Preiswerte.
5. Speichern Sie den Baustein.

## Disponentenlogik

Der Bearbeiter der jüngsten ausgewählten Antwort ist führend. Ist kein Bearbeiter gespeichert, wird ein zugeordneter Disponent der Anfrage verwendet. Die Zuordnung wird zusätzlich im Angebot gespeichert und für die Benachrichtigung bei Kundenannahme verwendet.

## Manuelle Preiseingabe

Wurde kein konkreter Preis übernommen, muss der Disponent im Tagespreisbaustein manuell über das Suchfeld ausgewählt werden.

## Typische Fehler

- **Anfrage nicht gefunden:** Status, Kunde und Angebotsbezug prüfen.
- **Falscher Disponent:** ausgewählte Preisantwort und Bearbeiter kontrollieren.
- **Alte Werte bleiben sichtbar:** Baustein nach Übernahme speichern und neu öffnen.
