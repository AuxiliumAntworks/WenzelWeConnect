---
slug: customers/create-edit
title: Kundenunternehmen anlegen und bearbeiten
summary: Stammdaten, Nummern, Zahlungsbedingungen und Unternehmensstruktur vollständig erfassen.
category: Kunden
keywords:
  - Kunde anlegen
  - Unternehmen bearbeiten
  - Kundennummer
  - Zahlungsbedingungen
permissions:
  - customers.edit
verified_build: v1444
verified_at: 2026-07-17
---
# Kundenunternehmen anlegen und bearbeiten

![Live-Ansicht: Kundenunternehmen anlegen und bearbeiten](helpdesk:live-customer-create.png)

## Bedienreferenz

### Auf dieser Seite

- Die Maske gliedert Stammdaten, Hauptadresse, Registerdaten, Unternehmensprofil, Zahlungsbedingungen, externe Nummern, Konzernstruktur, Angebotsvorgaben und Status.
- Eine leere Hauptkundennummer wird aus dem Nummernkreis erzeugt.
- Standard-Innen- und Kundenbetreuer werden bei neuen Angeboten dieses Kunden vorgeschlagen.

### Funktionen und Schaltflächen

- **Speichern** beziehungsweise **Änderungen speichern** validiert und übernimmt die Eingaben.
- **Prüfen** führt die UID-/Stammdatenprüfung aus.
- **Verein suchen** und **OpenFirmenbuch öffnen** unterstützen die Registerprüfung.
- **Skontostufe** ergänzt eine weitere Skontoregel.
- **Abbrechen** verwirft nicht gespeicherte Änderungen.

### Filter und Auswahlmöglichkeiten

- **Land suchen** grenzt die Länderauswahl ein; die Region hängt vom gewählten Land ab.
- Die Unternehmenssuche bei der Muttergesellschaft verhindert Dubletten in der Konzernstruktur.
- **Status**: aktiv ist regulär nutzbar; inaktiv wird nicht mehr vorgeschlagen; gesperrt verhindert operative Verwendung; archiviert kennzeichnet abgeschlossene Altbestände.

### Querverweise

- [Kundenliste und Filter](/admin/help/article?slug=customers%2Foverview)
- [Zusätzliche Adresse](/admin/help/article?slug=customers%2Faddress-edit)
- [Ansprechpartner anlegen](/admin/help/article?slug=customers%2Fcontact-edit)


## Vor dem Anlegen

1. Suchen Sie unter **Kunden → Unternehmen** nach Firmenname, Ort und Kundennummer.
2. Öffnen Sie einen vorhandenen Treffer, statt ein zweites Unternehmen anzulegen.
3. Prüfen Sie bei verbundenen Unternehmen, ob eine übergeordnete Gesellschaft verwendet werden soll.

## Stammdaten erfassen

1. Erfassen Sie den offiziellen Firmennamen.
2. Ergänzen Sie Straße, Postleitzahl, Ort und Land.
3. Hinterlegen Sie UID-Nummer und verfügbare externe Kundennummern.
4. Ergänzen Sie allgemeine Kommunikationsdaten und interne Hinweise.
5. Speichern Sie das Unternehmen.

## Kundenspezifische Angebotsdaten

Hinterlegen Sie Zahlungsziel, Skontostufen und weitere kundenspezifische Zahlungsbedingungen. Diese Werte können später innerhalb der Offert- und Übernahmebedingungen im Angebots-PDF ausgegeben werden.

## Ergebnis prüfen

- Das Unternehmen erscheint in der Kundensuche.
- Ansprechpartner und weitere Adressen können zugeordnet werden.
- Das Unternehmen kann bei Leads, Angeboten und Ausschreibungen ausgewählt werden.

## Typische Fehler

- **Unternehmen bereits vorhanden:** bestehenden Datensatz öffnen und ergänzen.
- **UID-Prüfung weicht ab:** offizielle Schreibweise und Anschrift prüfen.
- **Übergeordnete Firma unzulässig:** eine zyklische Unternehmensstruktur ist nicht erlaubt.
