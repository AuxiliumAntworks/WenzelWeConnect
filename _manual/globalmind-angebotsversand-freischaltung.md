# Angebotsversand für weitere Mandanten freischalten (GlobalMind) – Prüfstand 25.11.2026

Lesend am Produktivsystem geprüft (DB, nicht geheime `.env`-Schalter, Server-Hashes). Nichts geändert, nichts versendet.

## Entscheidungen Nutzer 25.11.2026

1. Mandanten: **alle** – globaler Schalter `TENANT_OFFER_DELIVERY=1` (keine Freigabe je Mandant). Wenzel bleibt auf dem bisherigen Weg.
2. Kundenlinks ebenfalls: `TENANT_PUBLIC_OFFER_LINKS=1`.
3. Liste der Texte mit „Wenzel“ (unten) – Pflege durch den Nutzer in den Einstellungen.
4. Testfall: Angebot GM26-00001 (ID 1077, „Testangebot“). Nutzer hat den Kunden auf „Muster GmbH“ (Testkunde, ID 1) geändert;
   Ansprechpartner Maximilian Mustermann mit internem WeConnect-Postfach (prod geprüft 25.11.2026). Status danach `draft` –
   vor dem Kundenversand erneut freigeben. Achtung: Unternehmens-E-Mail der Muster GmbH ist eine externe Agenturadresse;
   beim Versand nur den Ansprechpartner als Empfänger wählen.
5. Archiv-BCC von GlobalMind an das Wenzel-Archivpostfach **bleibt** (Nutzerentscheidung 25.11.2026).
6. Die `.env`-Schalter trägt der Nutzer selbst ein (lokal und Server); der Agent prüft danach lesend.

## Ist-Stand Produktiv

| Punkt | GlobalMind (2) | WeCombi (3) |
| --- | --- | --- |
| Arbeitsbereich / Bereich Angebote | frei / frei | frei / frei |
| Mailfreigabe (`tenant_mail_releases`) | aktiv | fehlt |
| Transport | `microsoft_graph_system` | `microsoft_graph_system` |
| Microsoft-Verbindung (Token vorhanden) | ja (Gültigkeit ungeprüft) | nein |
| Portal-Design (Bezeichnung, Webseite, Impressum, Logo) | leer → Rückfall V5: Mandantenname, keine Links, kein Logo | nicht geprüft |
| Bisherige Versände (`tenant_offer_deliveries`) | 0 | 0 |

Schalter produktiv: `TENANT_OFFER_READS=1`, `TENANT_OFFER_DELIVERY` und `TENANT_PUBLIC_OFFER_LINKS` nicht gesetzt.
Bindungen `tenant_mail_configuration_binding` und `mail_template_binding` aktiv.
Folge für WeCombi nach dem Setzen: Versand bricht mit „Mailversand für diesen Mandanten ist nicht eingerichtet oder nicht freigeschaltet.“ ab, es wird nichts zugestellt.

## Texte mit „Wenzel“ bei GlobalMind

Einstellungen → Mailvorlagen (Mandant GlobalMind):

| Vorlage (Schlüssel) | Fundstelle |
| --- | --- |
| `offer_customer_reminder_body` – Kundenerinnerung Angebot | „Freundliche Grüße / Wenzel Logistics“ |
| `offer_sales_reminder_body` – Erinnerung Kundenbetreuer | „Wenzel WeConnect“ |
| `offer_approval_granted_body` – Angebotsfreigabe erteilt | „Freundliche Grüße / Wenzel WeConnect“ |
| `system_mail_template_eyebrow` – Überzeile Systemmails | „WENZEL WeConnect“ |
| `user_invitation_mail_subject` – Einladung Betreff | „Ihr Zugang zum Wenzel Angebots- und Kalkulationstool“ |
| `user_invitation_mail_body` – Einladung Text | „… Zugang zur Wenzel WeConnect angelegt.“ |
| `user_invitation_mail_eyebrow` – Einladung Überzeile | „WENZEL WeConnect“ |
| `lead_responsible_update_body` – Lead-Verantwortlicher | „Freundliche Grüße / Wenzel WeConnect“ |
| `public_request_customer_subject` – externe Anfrage Betreff | „Ihre {request.kind} bei Wenzel Logistics …“ |

Maileinstellungen GlobalMind: **Archiv-BCC** `archive_bcc` = Archivpostfach von Wenzel – jede GlobalMind-Mail ginge in Kopie an das Wenzel-Archiv. Klären, ob gewollt.

Nicht betroffen: Angebotsmail PDF/Link/intern (`offer_mail_default_*`, `offer_mail_link_*`, `offer_mail_internal_*`), Mandantendesign (keine Fundstelle).
Nicht geprüft: Signaturen der einzelnen Benutzer, PDF-Inhalte des Testangebots.

## Freischaltung (erst nach ausdrücklicher Online-Freigabe)

1. In `.env` lokal und am Server ergänzen: `TENANT_OFFER_DELIVERY=1`, `TENANT_PUBLIC_OFFER_LINKS=1`.
2. Lesend prüfen: Schalter, Versandpfade antworten nicht mehr mit 403 (Mandantenpfad), Wenzel unverändert.
3. Testversand GM26-00001 an festgelegten Empfänger, Kundenlink öffnen, Rückmeldung prüfen.

Rückweg: beide Zeilen entfernen bzw. auf `0` setzen – Versandpfade sind sofort wieder gesperrt. Keine Migration, keine Datenänderung.
