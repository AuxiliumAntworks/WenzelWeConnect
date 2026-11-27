# Adresspool Paket 4a – Neuanlage aus dem Pool, Prüfkennzeichen und Angebotssperre

Stand 23.11.2026: bereitgestellt im Projektordner, lokal geprüft, nicht hochgeladen. Konzept `_docs/adresspool-konzept.md` (Entscheidungen 2, 3, 8, 13, 14, 19, 20, 22, P4-1 bis P4-6). Alle Mandanten.

## Ablauf

- **Schalter:** Die Neuanlage ist nach dem Upload ausgeschaltet (`offer_settings.customer_source_create_enabled = 0`, Migration 534).
  - Ausgeschaltet reiht der Translogica-Worker nur fehlende UIDs in die vorhandene VIES-Warteschlange ein (15 je Minute).
  - Eingeschaltet legt er je Aufruf höchstens 25 Unternehmen an. Cron-Status: `customer_source_creation`.
- **Gruppen:**
  - Pooladressen ohne Unternehmen mit unbekannter UID werden je UID zusammengefasst; die Anlage wartet auf das VIES-Ergebnis.
  - Adressen ohne UID werden je Quelle, Mandant und Kundennummer zusammengefasst.
  - Gibt es die UID inzwischen in WeConnect, wird nichts angelegt; die Zuordnung übernimmt der nächste Pool-Lauf.
- **Name:**
  - Bei gültiger UID gilt der VIES-Registername; unterscheidet er sich nur in der Groß- und Kleinschreibung, bleibt die Quellschreibweise.
  - Sonst gilt der Quellname.
- **Hauptadresse:**
  - Bei gültiger UID mit VIES-Adresse gilt die VIES-Adresse (Schreibregel vom 19.11.).
  - Sonst gilt die Systemadresse mit den meisten Rechnungen, danach die FiBu-Adresse.
  - Ist sie nicht eindeutig, wird das Kennzeichen „Abgleich offen“ gesetzt (nicht gesperrt).
  - Alle anderen Adressen bleiben Systemadressen.
  - Es werden keine Niederlassungen und keine Ansprechpartner angelegt.
- **Prüfung erforderlich (gesperrt):** gilt für Unternehmen ohne UID und mit laut VIES ungültiger UID.
- **Mandanten und Zahlung:**
  - Mandantenbeziehungen entstehen je Quellmandant, zusätzlich für den Bestandsmandanten.
  - Zahlungsziel und Skonto werden je Mandant aus Translogica übernommen, wenn sie abbildbar sind. Protokolliert wird das in `customer_tenant_audit` mit Akteur 0.
- **Nachweis:**
  - Die Anlage steht im Audit-Log als `customer.created` mit Quelle „Adresspool“; außerdem sind Stammdaten-Audit und Änderungsprotokoll befüllt und `customers.source_created_at` gesetzt.
  - Die Pooladressen erhalten `assignment_source = 'created'`; der Pool-Lauf behält diese Zuordnung auch ohne UID.

## Sperre und Freigabe

- **Angebot anlegen:**
  - Gilt für den Wenzel- und den Mandantenpfad sowie für Mail-Entwürfe.
  - Bei einem gesperrten Unternehmen bleibt das Formular mit allen Eingaben erhalten.
  - Das Unternehmensfeld wird rot markiert; es erscheinen eine Meldung mit „Unternehmensseite öffnen“, ein Sprung zum Feld und der Fokus.
  - Bestehende Angebote sind nicht betroffen.
- **Livesuche im Angebotsformular:** Gesperrte Unternehmen bleiben auswählbar, zeigen aber das Kennzeichen „Prüfung erforderlich – für Angebote gesperrt“ im vorhandenen Warnfeld der Auswahlkarte. Andere Livesuchen bleiben unverändert.
- **Unternehmensseite:**
  - Unter dem Seitenkopf erscheint ein gelber Hinweis mit Grund und Herkunft (Quelle, Mandant, Nummer) sowie dem Button „Prüfung abgeschlossen“ (Recht „Kunden bearbeiten“, Route `/system/customer-source/review-done`).
  - Benutzer und Zeitpunkt werden gespeichert; der Vorgang wird im Audit-Log festgehalten.
  - Ist die eingetragene UID laut letzter VIES-Prüfung gültig, gilt das Unternehmen automatisch als freigegeben.

## Vorschau (P4-3)

Die Vorschau liegt unter `../WeConnect-Vorschau/adresspool-neuanlage-vorschau-20261123.csv`, außerhalb des Projektordners. Grundlage sind echte Daten, die ich am 23.11.2026 lesend vom Server geholt und lokal mit dem Planungscode berechnet habe; die Wegwerf-Datenbank ist gelöscht.

| Ergebnis | Anzahl |
| --- | --- |
| sofort anlegbar | 710 |
| davon mit VIES-Hauptadresse | 416 |
| davon ohne UID | 181 |
| davon mit ungültiger UID | 112 |
| davon ohne VIES-Adresse | 1 |
| warten auf VIES | 827 |

Die vollständige Vorschau folgt, sobald VIES nach dem Upload geantwortet hat.

## Upload und Rückweg

Siehe `adresspool-paket-4a-upload.json`.
1. Migration 534 einzeln ausführen.
2. Die 16 Dateien hochladen.

Eingeschaltet wird erst nach der Vorschau-Freigabe, über eine eigene Migration.

Sicherung: `../WeConnect-Sicherungen/20261123-adresspool-paket-4a/`.

## Offen

- **Paket 4b:** Hinweiskarten „Hauptadresse weicht von Translogica/VIES ab“ und Filter in der Kundenliste. Für den Filter steht die Designfreigabe noch aus.
- **Prüfung im Zielsystem:** Feldfehler und Kennzeichen im Angebotsformular sind lokal nur über Server- und Renderlogik getestet, nicht visuell.
