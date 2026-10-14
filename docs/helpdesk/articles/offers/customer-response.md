---
slug: offers/customer-response
title: Kundenannahme, Ablehnung und Änderungswunsch verarbeiten
summary: Reaktionen aus dem Kundenportal verstehen und die automatisch informierten Personen prüfen.
category: Angebote
keywords:
  - Angebot angenommen
  - Auftragsannahme
  - Kunde lehnt ab
  - Änderungswunsch
  - Benachrichtigung
verified_build: v1444
verified_at: 2026-07-17
---
# Kundenannahme, Ablehnung und Änderungswunsch verarbeiten

![Live-Ansicht: Kundenannahme, Ablehnung und Änderungswunsch verarbeiten](helpdesk:live-offer-detail-muster.png)

## Bedienreferenz

### Auf dieser Seite

- Im Kundenportal kann der Kunde annehmen, ablehnen oder eine Änderung anfordern.
- Die Reaktion wird mit Zeitpunkt und Angebot protokolliert.
- Bei Annahme werden die vorgesehenen internen Zuständigen informiert.

### Funktionen und Schaltflächen

- **Annehmen** bestätigt das Angebot; **Ablehnen** dokumentiert die Absage; **Änderung anfordern** eröffnet die Überarbeitung.
- Interne Detailaktionen öffnen Angebot, Kommentar und nächste Bearbeitung.

### Filter und Auswahlmöglichkeiten

- Reaktionsstatus kann Angebotslisten auf Angenommen, Abgelehnt oder Änderung angefordert begrenzen.
- Zeit- und Zuständigkeitsfilter helfen bei offenen Folgeaktionen.

### Querverweise

- [Angebot versenden](/admin/help/article?slug=offers%2Fsend)
- [Interne Zuständigkeiten](/admin/help/article?slug=offers%2Finternal-assignments)
- [Spot bis Auftrag](/admin/help/article?slug=workflows%2Fspot-to-order)


## Mögliche Kundenaktionen

- **Annehmen:** Der Kunde bestätigt das Angebot.
- **Änderung wünschen:** Eine Begründung ist erforderlich.
- **Ablehnen:** Eine Begründung ist erforderlich.

Die Reaktion wird mit Name, E-Mail-Adresse, Zeitpunkt und Begründung beim Angebot gespeichert.

## Automatische Benachrichtigung bei Annahme

Folgende Personen werden automatisch informiert, soweit sie im Angebot vorhanden sind:

- Innendienst beziehungsweise Verfasser des Angebots
- Kundenbetreuer
- der für das Tagespreisangebot gespeicherte Disponent

Doppelte E-Mail-Adressen werden nur einmal angeschrieben.

## Interner Folgeprozess

1. Öffnen Sie das Angebot aus der Benachrichtigung.
2. Prüfen Sie Kundenreaktion und angebotenen Leistungsumfang.
3. Kontrollieren Sie den zuständigen Disponenten und die Auftragskontakte.
4. Starten Sie den internen Übergabe- beziehungsweise Auftragsprozess.

## Typische Fehler

- **Disponent wurde nicht informiert:** prüfen, ob im Tagespreisbaustein ein Disponent gespeichert wurde.
- **Kundenreaktion fehlt:** Kundenlink und Portalstatus prüfen.
- **Mehrfachbenachrichtigung erwartet:** identische Empfängeradressen werden zusammengeführt.
