# v1158 Angebot: Ansprechpartner-Hinweis bei deaktiviertem PDF-Andruck

## Änderung

Auf der Angebotsdetailseite werden Wenzel-Ansprechpartner jetzt unabhängig vom PDF-Andruckstatus als ausgewählt angezeigt.

Wenn ein Kontakt ausgewählt ist, aber nicht im PDF angedruckt werden soll, erscheint der Hinweis:

> Ausgewählt, aber nicht im PDF angedruckt.

## Betroffen

- `/admin/offers/show/?id=...`
- Innendienst-Karte
- Außendienst-Karte

## Technisch

- Neue Hilfsfunktion `offer_wenzel_contact_assignment_by_role()` liest die Kontaktzuordnung ohne PDF-Filter.
- Bestehende Funktion `offer_wenzel_contact_by_role()` bleibt unverändert für PDF-/sichtbarkeitsabhängige Verwendungen.
- Neue Render-Hilfsfunktion `wenzel_offer_contact_card_html()` vereinheitlicht die Kontaktkarten.
