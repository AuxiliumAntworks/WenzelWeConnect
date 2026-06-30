# v1279 – Frachtkosten SPOT: nur Direktwerte oder Übernahme aus Preisanfrage

## Fachliche Korrektur

Im Angebotsbaustein `freight.spot` wird keine neue Tagespreis-Preisanfrage mehr an die Disposition gesendet.

Zulässig im Baustein sind nur noch:

- direkte Eingabe der Werte
- Übernahme aus einer bestehenden Schnell-Preisanfrage

## Hintergrund

Preisanfragen sind eigenständige Vorgänge unter `Angebote → Preisanfragen`. Der Angebotsbaustein dient nur zur finalen Angebotskalkulation beziehungsweise zur Übernahme vorhandener Preisanfrage-Ergebnisse.

## Technisch

- UI-Bereich „Preisanfrage Tagespreis an Disposition“ aus `freight.spot` entfernt.
- Server-Fallback für alte Submit-Buttons verhindert die Erstellung neuer Preisanfragen aus dem Baustein.
- Hinweis im Baustein ergänzt.
- Bestehende Schnell-Preisanfrage und Übernahmefunktion bleiben unverändert.

## Build

`v1279_spot_offer_takeover_only`
