# v1226 – Offer-Warnungen hart abgesichert

## Fix

- Angebotsseite: Kundenkarte gibt `email`/`phone` nicht mehr über direkte Array-Keys aus.
- Angebotsseite: `sentEditOverride` wird im Show-Kontext robust initialisiert und in Formularen nicht mehr direkt geprüft.
- Für Baustein-Vorlage und Baustein-Auswahl wird ein vorab berechneter Hidden-Input-String verwendet.
- Build-Marker `WENZEL_BUILD:v1226_offer_warning_hard_guard` in der HTML-Ausgabe ergänzt, damit nach Deployment geprüft werden kann, ob wirklich der neue Stand aktiv ist.

## Hinweis

Die gemeldeten Apache-Zeilen 22233 / 22345 / 22385 entsprechen dem alten Codepfad vor v1225. In v1226 ist Zeile 22233 nicht mehr die alte Kundenkarten-Ausgabe.
