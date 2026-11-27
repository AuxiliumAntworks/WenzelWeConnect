# Kundenlink-Versand im Mandantenweg: bestehendes Formular „Angebotslink per E-Mail senden“

Stand: 25.11.2026

## Anlass

Angebot GM26-00002 (ID 1081, Global Mind): Unter `/system/offers/send-link-mail` erschien bei weiteren Mandanten nicht das Wenzel-Formular „Angebotslink per E-Mail senden“, sondern die eigene Seite „Kundenlinks“. Dort wurde zuerst ein Link angelegt, die Gültigkeit gewählt und danach einmalig ein vereinfachtes Mailformular angezeigt, nur für die anlegende Person.

## Entscheidungen des Nutzers (25.11.2026)

1. Formular wie bei Wenzel: Empfänger, Absender, Vorlage, Betreff, Text, Reply-To, CC/BCC, Benutzerkopie.
2. Gilt für alle Mandanten im Mandanten-Angebotsweg (gemeinsamer Code). Wenzel (bisheriger Weg) bleibt unverändert.
3. Link-Art: Entscheidung V4 vom 05.11.2026 bleibt – sicherer Kundenlink (`tenant_offer_customer_links`, nur Hash gespeichert, Ablauf, Zugriffsprotokoll). Er wird beim Senden automatisch für den Empfänger „An“ angelegt und an die Stelle von `{offer.portal_url}` gesetzt.
4. Gültigkeit fest 90 Tage, kein zusätzliches Feld.
5. „An“ muss ein aktiver Ansprechpartner des Kunden sein, sonst Feldfehler am Empfängerfeld.
6. CC/BCC wie bei Wenzel erlaubt; alle erhalten denselben Link.
7. Fehlt `{offer.portal_url}` im Text, wird „Angebot sicher öffnen:“ mit Link am Textende angehängt.
8. Die Seite „Kundenlinks“ (Liste, Zugriffe, Widerruf) entfällt. Ein Widerruf ist in der Oberfläche nicht mehr möglich; Daten bleiben erhalten.
9. Button „Kundenlink“ auf der Angebotsseite: bei weiteren Mandanten ausgegraut („Kundenportal nicht verfügbar“), da der Link nur als Hash gespeichert ist.

## Umsetzung

- `send-link-mail` (GET/POST) im Mandantenweg → `TenantOfferMailController::mail('link')` mit der bestehenden View `offers/send-mail`.
- Versand über denselben zusammengesetzten Mandantenversand wie die PDF-Mail (`TenantOfferDelivery::sendComposedLink`): Versandnachweis, Prüfung vor dem Transport, Status „gesendet“, Archiv, Lead-Ereignis, Kundenbetreuer-Information, Benutzerkopie, Mailverlauf. Die Mail hat keinen Anhang; das freigegebene PDF liegt hinter dem Kundenlink.
- Der Kundenlink entsteht in derselben Transaktion wie der Versandnachweis; schlägt etwas vor dem Transport fehl, wird er zurückgerollt. Das Token wird nicht gespeichert, nur im Mailtext übertragen.
- Rechte: Linkversand prüft `link.send` (nicht `pdf.send`). Ein signiertes PDF-Formular berechtigt nicht zum Linkversand und umgekehrt.
- Nachweise behalten die bestehenden Auditcodes `pdf.send.*`; die Versandart steht im Vorbereitungsnachweis (`mail_mode: link`, `link_id`).

## Offene Punkte / Grenzen

- Die Klärung eines ungeklärten Linkversands läuft über die bestehende Klärungsseite von „PDF senden“; diese setzt weiterhin das PDF-Versandrecht voraus.
- Die Routen `send-link-mail/deliver` und `/reconcile` des früheren Ablaufs sind noch registriert, aber über die Oberfläche nicht mehr erreichbar (keine Daten: 0 Zustellversuche produktiv am 25.11.2026).
- Der bestehende Kundenlink Nr. 1 zu Angebot 1081 ist widerrufen; er bleibt als Datensatz erhalten.

## Nachtrag 27.11.2026

Geänderte Nutzerentscheidungen (siehe `_manual/kundenlink-token.md`):
- „An“ muss kein Ansprechpartner des Kunden mehr sein; jede gültige E-Mail-Adresse ist erlaubt (ersetzt Entscheidung 6).
- Die Link-URL enthält nur noch den Token (`/angebot?token=…`) statt `?link=N#token=…`.
- Öffnen ohne Anmeldung korrigiert; vorher scheiterten die Links beim Kunden.
