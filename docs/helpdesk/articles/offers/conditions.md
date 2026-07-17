---
slug: offers/conditions
title: Offertbedingungen und Zahlungsbedingungen pflegen
summary: Angebotsbedingungen bearbeiten und kundenspezifische Zahlungsbedingungen über die vorgesehene Variable einbetten.
category: Angebote
keywords:
  - Offertbedingungen
  - Übernahmebedingungen
  - Zahlungsbedingungen
  - offer.customer_payment_terms
verified_build: v1444
verified_at: 2026-07-17
---
# Offertbedingungen und Zahlungsbedingungen pflegen

## Bedingungen bearbeiten

1. Öffnen Sie den verwendeten Baustein für Offert- und Übernahmebedingungen.
2. Prüfen Sie, ob die Bedingungen zum angebotenen Modul passen.
3. Bearbeiten Sie nur angebotsspezifische Inhalte, die nicht zentral vorgegeben sind.
4. Fügen Sie die Variable für kundenspezifische Zahlungsbedingungen an der fachlich vorgesehenen Stelle ein.
5. Speichern und prüfen Sie die PDF-Ausgabe.

## Variable

```text
{offer.customer_payment_terms}
```

Die Variable erzeugt die Überschrift **Kundenspezifische Zahlungsbedingungen:** und die beim Kunden gespeicherten Werte. Die Ausgabe verwendet dieselbe Schriftgröße wie der gesamte Bedingungen-Baustein.

## Wichtige Regel

Zahlungsbedingungen erscheinen nicht als eigener PDF-Baustein. Der technische Altbaustein `logistics.payment_terms` bleibt deaktiviert.

## Typische Fehler

- **Keine Zahlungsbedingungen sichtbar:** Kundenstamm und Variable prüfen.
- **Bedingungen erscheinen doppelt:** separaten Altbaustein deaktivieren.
- **Falsche Bedingungen:** zum Frachtmodul passende Bedingungsvariante wählen.
