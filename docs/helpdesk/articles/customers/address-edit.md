---
slug: customers/address-edit
title: Zusätzliche Kundenadresse erfassen
summary: Abhol-, Zustell-, Rechnungs- oder sonstige Standorte einem Kunden zuordnen.
category: Kunden
keywords:
  - Adresse anlegen
  - Abholadresse
  - Zustelladresse
  - Niederlassung
permissions:
  - customers.edit
verified_build: v1444
verified_at: 2026-07-17
---
# Zusätzliche Kundenadresse erfassen

![Live-Ansicht: Zusätzliche Kundenadresse erfassen](helpdesk:live-address-create-muster.png)

## Bedienreferenz

### Auf dieser Seite

- Die Adresse wird einem Kunden und einem fachlichen Adresstyp zugeordnet.
- Länderauswahl und Region bestimmen die geografische Zuordnung.
- Externe Systemnummern verbinden die Adresse mit Vorsystemen.

### Funktionen und Schaltflächen

- **Speichern** übernimmt die Adresse; **Abbrechen** verwirft die Eingaben.

### Filter und Auswahlmöglichkeiten

- **Adresstyp**: Haupt-, Projekt-, Rechnungs-, Versand-, Lade-, Zustell-, Lager-, Niederlassungs- oder sonstige Adresse.
- **Land suchen** grenzt Länder ein; die Regionsliste wird passend zum Land aktualisiert.
- **Standardadresse für diesen Typ** macht die Adresse zur bevorzugten Auswahl für diesen Zweck.

### Querverweise

- [Kundendetail](/admin/help/article?slug=customers%2Fdetail)
- [Kundenunternehmen bearbeiten](/admin/help/article?slug=customers%2Fcreate-edit)
- [Schnell-Preisanfrage](/admin/help/article?slug=price-requests%2Fcreate)


## Adresse anlegen

1. Wählen Sie das Kundenunternehmen.
2. Legen Sie den Adresstyp fest.
3. Erfassen Sie Bezeichnung, Straße, Postleitzahl, Ort und Land.
4. Ergänzen Sie externe Adressnummern, sofern verfügbar.
5. Speichern Sie die Adresse.

## Verwendung

Zusätzliche Adressen stehen anschließend bei Leads, Angeboten, Preisanfragen und Entfernungsberechnungen zur Verfügung.

## Typische Fehler

- **Adresse ist nicht auswählbar:** Kundenbezug und Aktivstatus prüfen.
- **Land wird falsch interpretiert:** gültigen ISO-Ländercode beziehungsweise die angebotene Länderauswahl verwenden.
- **Doppelte Niederlassung:** bestehende Adressen zuerst durchsuchen.
