---
slug: offers/send
title: Angebot als PDF oder Kundenlink versenden
summary: Empfänger, Absender, Mailinhalt und Versandart vor dem endgültigen Versand kontrollieren.
category: Angebote
keywords:
  - Angebot senden
  - PDF Mail
  - Kundenlink
  - interner Versand
permissions:
  - offers.mail
related:
  - offers/pdf-validation
  - offers/customer-response
verified_build: v1444
verified_at: 2026-07-17
---
# Angebot als PDF oder Kundenlink versenden

![Live-Ansicht: Angebot als PDF oder Kundenlink versenden](helpdesk:live-offer-detail-muster.png)

## Bedienreferenz

### Auf dieser Seite

- PDF-Versand sendet ein Dokument; Linkversand führt zum Kundenportal; interner Versand bleibt innerhalb Wenzel.
- Empfänger entstehen aus Hauptkontakt und aktivierten CC-Kontakten.
- Nur erlaubte Absenderkonten und freigegebene Fassungen dürfen verwendet werden.

### Funktionen und Schaltflächen

- **PDF senden** versendet die aktuelle PDF-Fassung.
- **Link senden** verschickt den Kundenportal-Link.
- **Intern senden** öffnet die interne Nachricht.
- Vorschau beziehungsweise PDF öffnen dient der letzten Kontrolle; endgültiges Senden protokolliert den Versand.

### Filter und Auswahlmöglichkeiten

- Absenderfilter zeigt verbundene und für Versand zugelassene Konten.
- Empfängerauswahl unterscheidet An, CC und gegebenenfalls interne Empfänger.
- Vorlagenfilter wählt den Mailtext; Anhänge beziehungsweise Versandart ergänzen die Auswahl.

### Querverweise

- [Mailkonten](/admin/help/article?slug=leads%2Fmail-accounts)
- [Angebotskontakte](/admin/help/article?slug=offers%2Fcustomer-contacts)
- [Kundenreaktion](/admin/help/article?slug=offers%2Fcustomer-response)


## Vor dem Versand

1. Prüfen Sie, ob eine erforderliche Freigabe erteilt wurde.
2. Öffnen Sie die aktuelle PDF-Vorschau.
3. Kontrollieren Sie Hauptempfänger und CC-Empfänger.
4. Wählen Sie den zulässigen Versandabsender.
5. Prüfen Sie Betreff und Mailtext.

## Versandarten

- **PDF senden:** Das Angebots-PDF wird als Anlage verschickt.
- **Kundenlink senden:** Der Kunde öffnet das Angebot im Kundenportal und kann dort reagieren.
- **Intern senden:** Das Angebot wird zur internen Abstimmung versendet, ohne Kundenversand auszulösen.

## Nach dem Versand

- Versandzeit und Empfänger werden protokolliert.
- Der Angebotsstatus wird aktualisiert.
- Das Angebot kann gegen unbeabsichtigte Bearbeitung gesperrt werden.
- Kundenreaktionen werden beim Angebot gespeichert.

## Typische Fehler

- **Empfänger fehlt:** E-Mail-Adresse und Empfängerkennzeichen prüfen.
- **Versand gesperrt:** Freigabe oder Angebotsprüfung abschließen.
- **Microsoft-Versand nicht möglich:** Mailkonto und Standardabsender prüfen.
