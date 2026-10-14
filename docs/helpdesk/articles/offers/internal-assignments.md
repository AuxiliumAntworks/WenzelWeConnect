---
slug: offers/internal-assignments
title: Disponenten und Bereichsleiter im Angebot zuordnen
summary: Interne Ansprechpartner anhand der benötigten Bereiche korrekt bestimmen.
category: Angebote
keywords:
  - Disponent zuordnen
  - Bereichsleiter
  - Bereich
  - Auftragskontakt
verified_build: v1444
verified_at: 2026-07-17
---
# Disponenten und Bereichsleiter im Angebot zuordnen

![Live-Ansicht: Disponenten und Bereichsleiter im Angebot zuordnen](helpdesk:live-offer-edit-muster.png)

## Bedienreferenz

### Auf dieser Seite

- Innendienst, Kundenbetreuer, Disponenten und Bereichsleiter erfüllen unterschiedliche Zuständigkeitsrollen.
- Bereichsleiter können aus den gewählten Leistungsbereichen automatisch abgeleitet werden.
- Auftragskontakte werden nach Annahme für die operative Übergabe verwendet.

### Funktionen und Schaltflächen

- Auswahlfelder fügen interne Kontakte hinzu oder entfernen sie.
- Speichern übernimmt Zuständigkeiten; Kundenstamm öffnen zeigt mögliche Standardvorgaben.

### Filter und Auswahlmöglichkeiten

- Kontaktlisten lassen sich nach Funktion, Bereich oder Rolle eingrenzen, sofern die jeweilige Auswahl eine Suche anbietet.
- Mehrere Disponenten sind möglich, wenn mehrere Leistungsbereiche angeboten werden.

### Querverweise

- [Angebot bearbeiten](/admin/help/article?slug=offers%2Fedit)
- [Tagespreis und Disponent](/admin/help/article?slug=offers%2Fspot-price)
- [Kundenreaktion](/admin/help/article?slug=offers%2Fcustomer-response)


## Disponenten auswählen

1. Wählen Sie nur jene Disponenten, deren Bereiche für das Angebot benötigt werden.
2. Prüfen Sie die daraus ermittelten Zuständigkeitsbereiche.
3. Speichern Sie die Zuordnung.

## Bereichsleiterlogik

Bereichsleiter ergeben sich aus den Bereichen der ausgewählten Disponenten. Ist ein Bereichsleiter für mehrere benötigte Bereiche zuständig, wird er nur einmal ausgegeben. Bei ihm werden alle für dieses Angebot benötigten Bereiche zusammengefasst.

Beispiel: Ein Bereichsleiter ist für A, B und C zuständig. Die gewählten Disponenten arbeiten in B und C. Der Bereichsleiter erscheint einmal mit den Bereichen B und C; A wird nicht angedruckt.

## Auftragskontakte

Auftragskontakte werden ebenfalls anhand der tatsächlich benötigten Disponentenbereiche ermittelt. Ein nicht benötigter Bereich darf nicht allein aufgrund einer allgemeinen Zuständigkeit ausgegeben werden.

## Fehlerbehebung

- **Zu viele Auftragskontakte:** Bereichszuordnung der gewählten Disponenten prüfen.
- **Bereichsleiter fehlt:** Bereich des Disponenten und Bereichsleiter-Zuordnung prüfen.
- **Bereichsleiter doppelt:** dieselbe Person darf in der Ausgabe nur einmal gruppiert werden.
