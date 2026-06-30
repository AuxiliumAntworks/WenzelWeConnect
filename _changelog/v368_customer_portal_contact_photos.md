# v368 – Kundenportal: Foto Innen- & Außendienst

## Geändert
- Kundenportal zeigt bei den internen Ansprechpartnern jetzt die gepflegten Fotos für Innendienst und Außendienst an.
- Darstellung der Ansprechpartner-Karten überarbeitet: Foto/Initial links, Rolle als Badge, Name, Funktion, E-Mail und Telefon rechts.
- Wenn kein Foto gepflegt ist, wird automatisch ein runder Initial-Platzhalter angezeigt.

## Technisch
- Neuer öffentlicher, token-geschützter Foto-Endpunkt `/angebot/contact-photo?token=...&id=...`.
- Zugriff auf Fotos ist nur möglich, wenn der Ansprechpartner dem konkreten Angebot als Innendienst oder Außendienst zugeordnet ist.
- Bestehender Admin-Endpunkt `/admin/offers/contact-asset` bleibt unverändert und weiterhin login-geschützt.
