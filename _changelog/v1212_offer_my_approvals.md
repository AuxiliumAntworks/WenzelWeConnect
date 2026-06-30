# v1212 – Angebote: Meine Freigaben

## Neu
- Neue Angebots-Unterseite im Angebotsmenü: **Meine Freigaben**.
- URL: `/admin/offers?scope=approvals`.
- Zeigt Angebote, bei denen der angemeldete Benutzer als Freigabeverantwortlicher hinterlegt ist.

## Logik
- Grundlage ist die bestehende Freigabelogik der Angebote.
- Gefiltert wird auf:
  - `approval_status = requested`
  - `approval_responsible_contact_id` entspricht dem mit dem User verknüpften Wenzel-Ansprechpartner.
- Fallback: Wenn kein `wenzel_contact_id` am User vorhanden ist, wird der Wenzel-Ansprechpartner zusätzlich über die User-E-Mail gesucht.

## UI
- Neuer Menüpunkt unter **Angebote**: `Meine Freigaben`.
- Neuer Button in der Angebotsliste: `Meine Freigaben`.
- In der Liste erscheint pro Eintrag ein Button `Freigabe`, der direkt zur Freigabeseite führt.
- Hinweisbox, wenn kein Wenzel-Ansprechpartner mit dem Benutzer verknüpft ist.

## Nicht verändert
- Kein Datenmodellwechsel.
- Keine Änderung an Logo/Header/Fehlerseiten.
- Keine Änderung an Paginierung oder Listenlayout außerhalb der Angebotsliste.
