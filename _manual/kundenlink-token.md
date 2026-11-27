# Kundenlink: Token-Form, Öffnen ohne Anmeldung, freier Empfänger (27.11.2026)

Status: lokal geprüft, im Projektordner bereitgestellt, **nicht hochgeladen**. Manifest: `_manual/kundenlink-token-upload.json`.

## Anlass

WEL26-01039 wurde per „Link senden“ verschickt. Der Kunde sah „Link nicht gültig“.

## Ursache (lokal reproduziert)

- Die Weiche `/angebot` wählt den Mandantenweg nur mit `OfferReadMode::enabled()`. In der Produktion braucht das einen Mandantenkontext, also einen angemeldeten Benutzer.
- Kunden sind nie angemeldet. Deshalb lief der Aufruf ins alte Wenzel-Portal, das `?link=` nicht kennt.
- Das betraf alle sicheren Kundenlinks (V4) aller Mandanten seit ihrer Einführung.
- Live war nur Link 2 (WEL26-01039) aktiv betroffen. Alte Wenzel-Token-Links (`?token=` mit 48 Zeichen) liefen und laufen weiter über den alten Weg.

## Änderung (Nutzerentscheidungen 27.11.2026, alle Mandanten)

1. Die öffentliche Kundenlink-Seite, der Download und die Kontaktfotos hängen nur noch an `TENANT_OFFER_READS` und `TENANT_PUBLIC_OFFER_LINKS` sowie an den Prüfungen am Link selbst: Hash, Ablauf, Widerruf, gebundenes PDF, Mandant aktiv und bereit, Mandantendomain. Diese Prüfungen sind unverändert.
2. Neue Links haben die Form `https://<Mandantendomain>/angebot?token=<64 Zeichen>`, **ohne Link-Nummer**. Der Server ermittelt Link, Angebot und Mandant über den eindeutigen Token-Hash.
3. Bereits versendete Links `?link=N#token=…` öffnen weiterhin.
4. Die Gültigkeit bleibt 90 Tage.
5. „Link senden“ akzeptiert jede gültige E-Mail-Adresse. Passt die Adresse zu einem aktiven Ansprechpartner des Kunden, wird er am Link vermerkt. Sonst steht `recipient_contact_id = 0`, und Name/E-Mail sind die eingegebene Adresse. Die Spalte hat keinen Fremdschlüssel, eine Migration ist nicht nötig.
6. Die Kundenansicht (`offers/public-portal`) ist unverändert. Ungültige Links zeigen die bestehende Seite „Link nicht gültig“.

Sicherheit (NIS2): Der Token steht jetzt in der Query und damit in Server-Zugriffslogs. Wie beim bisherigen Wenzel-Token gilt `Referrer-Policy: no-referrer`, und gespeichert wird weiter nur der Hash. Seitenaufrufe und Downloads werden wie bisher in `tenant_offer_customer_link_accesses` protokolliert.

## Prüfungen (lokal, isolierte Instanz, synthetische Daten)

- Vorher (unveränderter Stand, `APP_ENV=production`, ohne Anmeldung): `?link=` und `?token=` zeigen „Link nicht gültig“. Damit ist der Fehler reproduziert.
- Nachher: Token-Form öffnet das Portal, PDF-Download funktioniert, Annahme funktioniert (Weiterleitung bleibt bei `?token=`), alte Form öffnet, mobil ohne Querscrollen. Fremde Mandantendomain, unbekannter und abgelaufener Token ergeben 404 „Link nicht gültig“, ein abgelaufener Download 404.
- `tests/tenant_offer_link_portal_mariadb_test.php` ist grün. Neu geprüft: Produktion ohne Anmeldung, Token-Auflösung, Routing, Schalter.
- `tests/tenant_offer_link_mail_mariadb_test.php` ist mit neuen Fällen grün (URL nur mit Token, freier Empfänger, ungültige Adresse ohne Spuren). Lokal läuft er nur mit gelockerter, bereits vorher roter Referenzprüfung in `tenant_offer_mail_preparation_cases.php`; diese Lockerung wird nicht ausgeliefert.
- `tenant_public_offer_download/portal/notification/acceptance_archive_mariadb_test`, `monolith_growth_guard_test`, `router_declarative_permissions_test` und `tenant_route_policy_test` sind im unveränderten Stand an denselben Stellen rot. Das ist der Bestand, nicht diese Änderung.
- Nachweise: `_manual/nachweise/kundenlink-token-20261127/`.

## Nicht geprüft / offen

- Zielsystem nach dem Upload: Den Link von WEL26-01039 im privaten Fenster ohne Anmeldung öffnen.
- Der Button „Kundenlink“ auf der Angebotsseite bleibt bei Angeboten ohne alten Token ausgegraut. Ob es dafür eine interne Vorschau geben soll, ist offen.

Sicherung: `../WeConnect-Sicherungen/20261127-kundenlink-token/` (SHA-256, Rücksicherung im README).

## Nachtrag: Button „Kundenlink“ (27.11.2026, Paket `kundenlink-button`)

- Nutzerentscheidung: Der Button öffnet den **echten Kundenlink**, keine Vorschau.
- Token neuer Links = HMAC-SHA256 über Mandant, Angebot, Ersteller und Versandauftrag. Der Schlüssel wird per HKDF aus `APP_KEY` abgeleitet (Kontext `weconnect/offer-customer-link/token/v1`). Gespeichert bleibt nur der Hash.
- Sicherheit: Wer Datenbank und `APP_KEY` hat, kann Tokens ableiten. Das entspricht einer verschlüsselten Speicherung. Wird `APP_KEY` gewechselt, bleiben versendete Links gültig, der Button öffnet sie dann aber nicht mehr.
- Button: Ein alter Wenzel-Token hat Vorrang wie bisher. Sonst öffnet er den neuesten nicht widerrufenen, nicht abgelaufenen und vollständig gültigen Link mit ableitbarem Token, sonst bleibt er grau. Recht `customer_link.open` wie bisher.
- `/angebot` ist dem Bereich „Angebote“ zugeordnet und als mandantenfähig markiert. Nur so ist der Button auch bei weiteren Mandanten aktiv. Die öffentliche Route ist davon nicht betroffen, weil öffentliche Routen die Bereichsgrenze nicht durchlaufen.
- Geprüft (lokal): Workflow-Test mit neuen Fällen grün (abgeleiteter Token, anderer Schlüssel, Schalter, Widerruf, Zufallstoken). Browser: ohne Link grau, mit neuem Link öffnet der echte Link (`target=_blank`), Zufallstoken grau, mobil gleich. Den Token habe ich im Produktionsmodus ohne Anmeldung geöffnet.
- Offen: WEL26-01039 hat nur Links mit Zufallstoken (Link 2 und 3). Damit der Button öffnet, den Link nach dem Upload einmal neu senden.

## Nachtrag: Kundenlink vor dem Versand (27.11.2026, Paket `kundenlink-vor-versand`)

- Nutzerentscheidung: Ein Klick auf „Kundenlink“ legt einen echten Link an, wenn noch keiner geöffnet werden kann.
- Technik: Signiertes POST-Formular (`/system/offers/customer-link`, `offers.mail`, Rechte `customer_link.open` und `link.send`) mit demselben Anlageweg wie bisher (gebundenes PDF, 90 Tage, abgeleiteter Token). Liegt der Link auf dem aktuellen Host, wird relativ weitergeleitet (CSP `form-action 'self'`). Sonst zeigt die Seite den Link an.
- Empfänger am Link: Hauptansprechpartner des Angebots mit gültiger E-Mail-Adresse, sonst das eigene Benutzerkonto.
- Für versendete Angebote nutzt die Anlage den beim Versand gebundenen PDF-Stand (wie „Link senden“).
- Lokal geprüft: Workflow-Test grün. Browser: Klick öffnet das Portal im neuen Tab, es entsteht genau ein Link, der zweite Besuch öffnet denselben Link, mobil ohne Querscrollen, ein Entwurf mit Freigabepflicht bleibt grau. Die Testdatenbank brauchte dafür synthetisch ein Designprofil für Mandant 1 und den Schalter `tenant_customer_payment_rollout` (live vorhanden).
