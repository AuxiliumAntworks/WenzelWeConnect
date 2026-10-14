---
slug: workflows/spot-to-order
title: Von der Schnell-Preisanfrage zur Auftragsannahme
summary: Tagespreis kalkulieren, im Angebot übernehmen und die automatische Benachrichtigung nach Kundenannahme sicherstellen.
category: Arbeitsabläufe
keywords:
  - Preisanfrage zu Auftrag
  - Tagespreis Ablauf
  - Auftragsannahme
  - Disponent Benachrichtigung
related:
  - price-requests/create
  - price-requests/respond
  - price-requests/apply
  - offers/customer-response
verified_build: v1444
verified_at: 2026-07-17
---
# Von der Schnell-Preisanfrage zur Auftragsannahme

![Live-Ansicht: Von der Schnell-Preisanfrage zur Auftragsannahme](helpdesk:live-price-request-create.png)

## Bedienreferenz

### Auf dieser Seite

- Der Prozess verbindet Preisanfrage, Disponentenantwort, Tagespreisbaustein, Angebot, Kundenannahme und interne Übergabe.
- Die gespeicherte Disponentenzuordnung ist für die Benachrichtigung nach Annahme wesentlich.
- Gültigkeit, Relation und Bedingungen müssen in Anfrage, Baustein und PDF übereinstimmen.

### Funktionen und Schaltflächen

- Preisanfrage senden, Antwort speichern, Werte übernehmen, Angebot prüfen/freigeben/senden und Kundenreaktion verarbeiten sind die Hauptaktionen.
- Jede Aktion ist im verlinkten Einzelartikel mit Buttons und Status beschrieben.

### Filter und Auswahlmöglichkeiten

- Preisanfragen: Status plus Typ; Antworten: Bearbeiter und Gültigkeit; Angebote: Status und Zuständigkeit.
- Filter wirken nur auf die jeweilige Liste und verändern keine gespeicherten Daten.

### Querverweise

- [Preisanfrage anlegen](/admin/help/article?slug=price-requests%2Fcreate)
- [Antwort übernehmen](/admin/help/article?slug=price-requests%2Fapply)
- [Tagespreis](/admin/help/article?slug=offers%2Fspot-price)
- [Kundenreaktion](/admin/help/article?slug=offers%2Fcustomer-response)


## 1. Preisanfrage erstellen

1. Erfassen Sie Kunde, Strecke, Termine und vollständige Sendungsdaten.
2. Wählen Sie Teilladung, Komplettladung oder Stückgut entsprechend dem Transport.
3. Ordnen Sie die fachlich zuständigen Disponenten zu.
4. Senden Sie die Anfrage.

## 2. Preis beantworten

1. Der Disponent prüft Strecke und Leistungsumfang.
2. Er erfasst Preis, Gültigkeit und Bedingungen.
3. Die Antwort wird als beantwortet gespeichert.
4. Der tatsächliche Bearbeiter wird für die spätere Zuständigkeit vorgemerkt.

## 3. Preis ins Angebot übernehmen

1. Öffnen Sie den Tagespreisbaustein des richtigen Angebots.
2. Wählen Sie die konkrete beantwortete Anfrage.
3. Übernehmen und kontrollieren Sie alle Werte.
4. Speichern Sie den Baustein.
5. Prüfen Sie, ob der Disponent im Angebot gespeichert ist.

Falls der Preis manuell erfasst wurde, wählen Sie den Disponenten im Tagespreisbaustein ebenfalls manuell.

## 4. Tagespreisangebot prüfen und senden

1. Prüfen Sie die speziellen Offert- und Übernahmebedingungen für Tagespreise.
2. Kontrollieren Sie Preis, Relation und Gültigkeit im PDF.
3. Schließen Sie eine erforderliche Freigabe ab.
4. Senden Sie das Angebot vorzugsweise mit Kundenlink, wenn die digitale Reaktion verwendet wird.

## 5. Kundenannahme verarbeiten

1. Der Kunde nimmt das Angebot im Kundenportal an.
2. Die Reaktion wird beim Angebot protokolliert.
3. Verfasser beziehungsweise Innendienst, Kundenbetreuer und gespeicherter Disponent erhalten automatisch eine Nachricht.
4. Die intern verantwortlichen Personen öffnen das angenommene Angebot und starten den Auftragsprozess.

## Fehlerkontrolle

- **Disponent erhält keine Mail:** Disponentenzuordnung im Angebot prüfen.
- **Falscher Disponent:** Bearbeiter der übernommenen Preisantwort kontrollieren.
- **Tagespreisbedingungen fehlen:** passenden Bedingungsbaustein ergänzen.
- **Angebot ist bereits abgelaufen:** Gültigkeit und automatische Ablehnungslogik prüfen.
