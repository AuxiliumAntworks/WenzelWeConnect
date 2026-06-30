# v484 – Auftragsbaustein neu gedacht

## Designrichtung

Der Auftragskontakt ist kein klassischer Kontaktblock mehr, sondern eine **Editorial Corporate Operations Section**.

Umgesetzt:

- fast keine sichtbaren Boxen
- asymmetrisches Layout
- ultra-reduzierte Hairlines
- starke Typografie-Hierarchie
- mehr Weißraum / „Whitespace Luxury“
- E-Mail als primärer Fokus
- Telefon sekundär
- QR-Code nur als leises Utility-Element
- UIkit-Icon-Anmutung extrem reduziert
- keine laute Warning-/Alert-Optik

## Wartbarkeit

Die Texte bleiben vollständig im Baustein wartbar:

- Headline / Editorial-Titel
- Hinweistext
- Zusatzhinweis / Fußtext

Die Kontaktdaten bleiben zentral wartbar unter:

`Einstellungen → Ansprechpartner → Allgemeine Kontaktadresse für Auftragsbuchungen`

Dort zusätzlich vorhanden:

- QR-Ziel optional
- Fallback: QR aus E-Mail (`mailto:`) oder Telefon (`tel:`)

## QR-Code

Wenn `endroid/qr-code` installiert ist, wird ein echter SVG-QR-Code als Data-URI gerendert.

Ist die Bibliothek nicht vorhanden, erscheint nur ein dezenter QR-Platzhalter. Dadurch bleibt die PDF-Ausgabe stabil.
