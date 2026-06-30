# v1382 – Translogica-Umsatzimportprofil

## Verbindliche Zuordnungslogik

- Translogica-Umsätze werden ausschließlich über `S_CUSTOMERNO` zugeordnet.
- `S_CUSTOMERNO` wird als `source_customer_number` normalisiert und mit der bei der jeweiligen Haupt-, Projekt- oder Subadresse gepflegten TL-Kundennummer abgeglichen.
- `S_ID_TRANSLOGICA_ADR` bleibt Referenz-/Prüfinformation und beeinflusst die automatische Zuordnung nicht.
- Mehrdeutige TL-Kundennummern werden nicht automatisch zugeordnet.
- Historische Translogica-Buchungen werden durch Migration 170 nach derselben Kundennummernlogik neu verknüpft.

## Importprofil

- Neues aktives Importprofil **Translogica Umsatzexport (Header-CSV)**.
- Feste Quelle `translogica`; `S_SOURCE` dient zusätzlich zur Strukturerkennung.
- Header-Parser für die bereinigte CSV-Struktur ohne fehleranfällige Binärspalten.
- Idempotente Verarbeitung und Updates erfolgen über `S_UMSATZ_ID`.
- Umsatz, Kosten, Deckungsbeitrag, DB-Prozent, Periode, Team, Disponent, Kundenname, Kundennummer und Translogica-Adressreferenz werden vollständig gemappt.
- `SOURCE_LINE` bleibt bewusst ungemappt und dient nur der technischen Rückverfolgung.
- Automatische Profilerkennung über Dateiname und Pflichtheader mit erhöhter Priorität.
- Fehlerquote oberhalb von 1 % stoppt den Import.

## Datenprüfung

Die bereitgestellte Datei `Translogica_Umsaetze_2010-2025.csv` wurde vollständig validiert:

- 35.483 Datensätze
- 3.588 unterschiedliche Werte in `S_CUSTOMERNO`
- keine fehlende `S_CUSTOMERNO`
- keine doppelte `S_UMSATZ_ID`
- gültige Monatsperioden von Mai 2020 bis Dezember 2025
- keine ungültigen Zahlenwerte

## Datenbank

- Neue idempotente Migration: `170_translogica_revenue_import_profile.sql`.
- Vorhandene Translogica-Umsätze werden vor der Neuverknüpfung kontrolliert von alten adressnummernbasierten Zuordnungen gelöst.

## Build

- Build-ID: `v1382_translogica_revenue_import_profile`
