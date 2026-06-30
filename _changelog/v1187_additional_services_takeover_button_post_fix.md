# v1187 – Zusatzleistungen: Übernahme-Button zuverlässig auslösen

## Problem
Beim Baustein „Zusatzleistungen“ löste der Button „Leistungen übernehmen und bearbeiten“ die Snapshot-Erstellung nicht zuverlässig aus. Dadurch blieb nach dem Klick weiterhin der Hinweis zur zentralen Leistungsdatenbasis sichtbar.

## Ursache
Die Übernahme war zu stark an die Submit-Button-Erkennung bzw. `formaction` gebunden. Je nach Browser/Formularzustand konnte der POST im normalen Speichern landen, ohne den Übernahmezweig auszulösen.

## Lösung
- Der Button setzt zusätzlich den eindeutigen Marker `takeover_additional_services_marker=1`.
- Ein Hidden-Fallback mit Wert `0` verhindert unbeabsichtigte Übernahmen bei normalem Speichern.
- Der Button setzt außerdem `w_save_action=takeover_additional_services`.
- Der Server erkennt die Übernahme über mehrere robuste Marker.
- `formaction` wurde auf die normalisierte Route ohne trailing slash gestellt.

## Ergebnis
Klick auf „Leistungen übernehmen und bearbeiten“ erzeugt jetzt die Angebotskopie und öffnet danach dieselbe Maske mit editierbaren Zusatzleistungen.
