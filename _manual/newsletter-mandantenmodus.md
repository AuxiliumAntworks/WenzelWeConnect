# Newsletter-Mandantenmodus aktivieren

Stand 26.11.2026: hochgeladen und Migration 561 ausgeführt. Per Hash und lesender Datenbankabfrage geprüft: Modus aktiv, Versandarten 1 = alle, 2/3 = Firmenvorstellung, Spalten vorhanden, 37 Bestandskampagnen ohne Mandanten-ID. Produktive Abnahme der Oberfläche offen.

## Entscheidungen (26.11.2026)

- **N1:** Die Aktivierung erfolgt über Migration 561 statt über `tools/tenant-newsletter-rollout.php`. Das Werkzeug zeigt nur noch den Stand an.
- **N2:** Der Bestandsmandant (Wenzel) erhält alle vier Versandarten, alle weiteren bestehenden Mandanten nur „Firmenvorstellung“. Später angelegte Mandanten erhalten keine; ein Sysadmin pflegt sie unter `/system/settings/newsletter-types`.
- **N3:** Die Newsletter-Seiten (`/system/newsletters`, `/system/settings/newsletters`) und „Vorstellung senden“ (`/system/leads/introduction`) gehören für weitere Mandanten zum Bereich „Leads“. 43 Routen sind `tenantReady`.

## Ist-Stand vor dem Paket (live, 26.11.2026)

- Der mandantenfähige Code vom 06.10. lag vollständig auf dem Server (33/33 Dateien), war aber nie aktiviert.
- Von Migration 384 fehlte der ALTER-Teil; die Bindung war leer.
- Bestand: 37 Kampagnen (keine offen), 5 Vorlagen, 3 Listen, keine Zuordnungskonflikte.

## Migration 561

- Zieht den fehlenden ALTER-Teil von 384 nach.
- Bindet den Bestandsmandanten aus `tenant_operation_primary`; es gibt keine fest codierten Mandanten-Codes.
- Setzt die Versandarten nur dort, wo noch keine bestehen.
- Schaltet den Modus nur ein, wenn keine Kampagne oder Vorlage einer Lead-Zuordnung eines anderen Mandanten widerspricht. Andernfalls bleibt der Modus aus, und die Migration kann nach der Klärung erneut laufen.
- Bestehende Datensätze bleiben unverändert und gehören ohne Mandanten-ID weiter dem Bestandsmandanten.
- Die Aktivierung ist eine Einbahnstraße (siehe `newsletter-versandarten.md`, Rückweg).

## Ablauf

1. Migration 561 einzeln ausführen, während keine Newsletter-Warteschlange läuft.
2. Prüfen, dass `tenant_newsletter_binding.is_active = 1` ist.
3. Die 3 Dateien laut `newsletter-mandantenmodus-upload.json` hochladen.
4. Optional `TENANT_NEWSLETTER_POLICY_UI=1` in der Server-`.env` und lokal setzen, damit die Sysadmin-Seite „Newsletter-Versandarten“ sichtbar wird.

Die Reihenfolge Migration vor Dateien ist sicher: Mit der Migration allein arbeitet Wenzel unverändert, und weitere Mandanten bleiben gesperrt.

## Lokal geprüft (Testdatenbank mit Live-Schema, synthetische Daten)

- **Migration:** wiederholbar (3 Läufe). Bei einem Lead-Konflikt bleibt der Modus aus; nach Bereinigung schaltet er ein. Bestandskampagnen bleiben ohne Mandanten-ID.
- **Wenzel:** Newsletter-Übersicht, Vorlagen, Kampagneneditor, Einstellungen, Kundenseite (Leads) und „Vorstellung senden“ zeigen vor und nach der Aktivierung denselben Text, Knöpfe, Links und Felder (Desktop und Mobil). Abweichend ist nur die Uhrzeit in der Fußzeile.
- **WeCombi (Sysadmin):**
  - Seiten erreichbar; eine Vorstellungsvorlage angelegt (Mandant 3).
  - Auf der Kundenseite ist „Vorstellung senden“ freigeschaltet. Vorbereiten öffnet den Editor vorbelegt; der gespeicherte Entwurf gehört Mandant 3 (Art Firmenvorstellung).
  - Es wurde nichts versendet.
- **Trennung:** Wenzel sieht keine WeCombi-Daten, WeCombi keine Wenzel-Daten. Eine fremde Kampagne per direkter Adresse wird als „nicht gefunden“ abgewiesen.
- **Tests:** Newsletter-, Vorstellungs- und Routentests haben dasselbe Ergebnis wie die Basis; die MariaDB-Tests für Richtlinien und Laufzeit bestehen.

## Offen und Hinweise

- Eine unbekannte oder fremde Kampagnen-ID führt zu Fehler 500 („Die Kampagne wurde nicht gefunden.“), bei Wenzel schon heute. Das wurde nicht geändert.
- Die Beschränkung normaler Benutzer auf „Firmenvorstellung“ ist durch MariaDB-Tests belegt, nicht im Browser. Lokal gibt es keinen normalen Benutzer mit Zugangsdaten.
- GlobalMind und WeCombi müssen eigene Vorlagen, Absender und Signatur einrichten. Wenzel-Inhalte werden nicht übernommen.
- Wenzels Newsletter-Einstellungen kommen weiter aus `offer_settings`. Die Umstellung auf den Mandantenspeicher (GM-3b-1, Newsletter-Teil) bleibt zurückgestellt.
- `migrate.php --dry-run` gegen den Projektstand ist nicht ausgeführt, weil die Projekt-`.env` auf Produktion zeigt. Geprüft wurden die direkte Ausführung und die Zerlegung durch `MigrationRunner` (15 Anweisungen).
