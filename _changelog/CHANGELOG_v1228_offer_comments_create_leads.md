# v1228 – Angebotskommentare erzeugen Leads

## Neu
- Angebotsdetailseite erhält den Bereich **Kommentare / Leads zum Angebot**.
- Neuer Kommentar wird über `/admin/offers/comment-create` gespeichert.
- Jeder Kommentar erzeugt automatisch einen offenen Lead mit:
  - `lead_type_code = comment`
  - `source = offer_comment`
  - Verknüpfung zu `customer_id`
  - Verknüpfung zu `offer_id`
  - erstem Verlaufseintrag aus dem Kommentartext
- Kommentar-Leads werden direkt am Angebot angezeigt und können mit einem Klick im Lead-Detail geöffnet werden.

## Datenmodell
- Lead-Typ `comment` wird über Runtime-Schema-Ensure und Migration `143_offer_comment_leads.sql` angelegt.
- Keine separate Kommentartabelle: Kommentare bleiben im bestehenden Lead-/Verlaufssystem auswertbar.

## Zusätzlich
- Lead-Übersicht unterstützt Filter `offer_id`, damit „Leads zum Angebot“ korrekt eingeschränkt werden.
- Build-ID aktualisiert auf `v1228_offer_comments_create_leads`.
