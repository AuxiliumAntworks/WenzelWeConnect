# Vorbelegung neuer Angebote je Benutzer und Mandant (26.11.2026)

Nutzerauftrag 26.11.2026, Beispiel: Benutzer Klaus Kurzmann legt im Mandanten WeCombi ein Angebot an → automatisch
er selbst als Innendienst und Disponent, alle Funktionen im PDF aus, Ansprechpartner im PDF nur Innendienst.

## Entscheidungen (26.11.2026)

| Punkt | Entscheidung |
| --- | --- |
| Mandanten | Alle Mandanten, generisch je Benutzer **und** Mandant (Wenzel- und Mandantenpfad) |
| Pflege | Eigenes Profil (`/system/profile`, „Persönliche Einstellungen“), nur durch den Benutzer selbst |
| Personen | Nur der mit dem Benutzer verknüpfte Ansprechpartner (`users.wenzel_contact_id`) |
| Rollen | Innendienst, Disponent, Kundenbetreuer (keine Lagerverwaltung) |
| Zulässigkeit | Nur Rollen anbieten, für die der eigene Ansprechpartner im Mandanten auswählbar ist; bei der Neuanlage erneut live geprüft |
| Vorrang Kunde | Kunden-Standard (Innendienst/Kundenbetreuer am Kunden) vor Benutzervorbelegung |
| Vorrang Vorlage | Benutzervorbelegung der PDF-Schalter vor den PDF-Vorgaben der Vorlage, auch beim Vorlagenwechsel |
| Wenzel-Automatik | Gespeicherte Vorbelegung ersetzt die automatische Ersteller-Vorbelegung; ohne Vorbelegung bleibt sie |
| Zeitpunkt | Nur Neuanlage (auch Mail → Angebot); Kopie, Version, Preiserhöhung und Bestand unverändert |
| Profil-UI | Abschnitt „Vorbelegung für neue Angebote“, je Mandant ein `wc-accordion` mit Schalter „Vorbelegung für diesen Mandanten verwenden“; ohne Schalter Felder ausgeblendet |

## Umsetzung

- Migration `554_user_offer_defaults.sql`: neue Tabelle `user_offer_defaults` (PK Benutzer+Mandant, Rollen-Flags,
  `pdf_roles_json`, `function_display_json`). Ein Datensatz besteht nur bei aktivierter Vorbelegung.
- `App\Services\UserOfferDefaultsService`: Laden, zulässige Rollen (gleiche Kandidaten wie im Angebotsformular:
  Mandantenpfad `tenant_internal_contacts` ∩ Rollenoptionen, Bestandsmandant Rollenoptionen), Speichern im Profil
  (Transaktion, nicht aktivierte Mandanten werden entfernt), Audit `user.offer_defaults.updated`.
- `OfferFormDataService`: nur bei `offerId = 0`; Kunden-Standards zuerst, danach leere Rollen mit dem eigenen
  Ansprechpartner, wenn er in der Rollenliste des Formulars steht. Kundenbetreuer nur mit bestehender
  Zuordnungsberechtigung (`SalesAssignmentPolicy::canManage()`), wie bisher.
- `OfferContactPdfDefaults::withUserDefaults()`: PDF-Rollen aus der Vorbelegung, als ausdrückliche Auswahl
  markiert (Vorlagenwechsel setzt sie nicht zurück). „Funktion im PDF“ aus der Vorbelegung.
- Speichern des Angebots unverändert über `OfferContactAssignmentService::save` / `OfferContactPdfService::save`.
- Profil: Abschnitt nur mit Recht `offers.edit`; Mandanten aus `TenantAccess::availableForUser()` (Sysadmins: alle
  freigegebenen Mandanten). Skript `public/assets/admin/user-offer-defaults.js` mit Inhalts-Hash eingebunden.

Hinweis zum Bestand (unverändert, nur festgestellt): Bei Kundenwahl im Formular übernimmt das JS nur den
Kunden-Standard für den Kundenbetreuer; ein Kunden-Standard-Innendienst wird nur serverseitig berücksichtigt, wenn
der Kunde beim Öffnen bereits feststeht (`?customer_id=`). Eine Benutzervorbelegung für Innendienst bleibt daher bei
späterer Kundenwahl stehen.

## Prüfungen (lokal, isoliert)

- `tests/user_offer_defaults_mariadb_test.php` (23 Prüfungen, synthetische MariaDB): Migration zweimal, zulässige
  Rollen, Bestandsverhalten ohne Vorbelegung (Mandant und Wenzel-Automatik), Speichern/Entfernen, Vorbelegung
  Mandantenpfad, Kunde vor Benutzer, Wenzel-Pfad ersetzt Automatik, Funktionen. Aufruf:
  `UOD_RUNTIME=<isolierte Instanz> UOD_SOURCE=<synthetische DB> php tests/user_offer_defaults_mariadb_test.php`.
- Browser (Playwright, lokaler Server, synthetische Daten): Profil Desktop 1440 px und Mobil 390 px (kein
  horizontaler Überlauf, langer Mandantenname bricht ohne Überlagerung um), Aktivieren/Ausblenden, Speichern und
  Neuladen, „Neues Angebot“ (Wenzel-Pfad) mit Vorbelegung, Vorlagenwechsel über 2 Vorlagen ändert PDF-Schalter
  nicht, keine JS-Fehler. Nachweise: `_manual/nachweise/angebot-vorbelegung-benutzer-20261126/`.
- Migration 554 direkt zweimal gegen die isolierte MariaDB ausgeführt (wiederholbar). `tools/migrate.php migrate --dry-run` bricht in der synthetischen Datenbank am Registereintrag `001_local_tenant_foundation.sql` ab (Register der Testdatenbank, unabhängig von 554) – Probelauf daher **nicht** möglich.
- `composer check` grün; `tools/graphics-guidelines-check.php` unverändert 468 Signale (wie Ausgangsstand).
- Vergleich von 71 bestehenden Tests mit dem Ausgangsstand: keine Abweichung. Viele davon sind in dieser Umgebung in
  beiden Ständen rot (gemeinsame MariaDB-/Web-Laufzeit fehlt, strenge Pfadwächter) und damit **nicht ausgeführt**,
  u. a. `offer_contact_pdf_defaults_mariadb_test`, `offer_creation_template_*`, `mail_offer_draft_mariadb_test`.

## Offen / nicht geprüft

- Speichern eines vollständig ausgefüllten neuen Angebots im Browser (gespeichertes `contact_pdf_roles_json`) nicht
  durchgeführt; der Speicherweg selbst ist unverändert.
- Mandantenpfad im Browser (`TENANT_OFFER_READS`) nicht geprüft; fachlich per MariaDB-Test abgedeckt.
- Produktive Abnahme nach Upload offen.

## Upload

Manifest `_manual/angebot-vorbelegung-benutzer-upload.json`. Migration 554 einzeln ausführen (Inhalt der Datei),
nicht `tools/migrate.php migrate`. Reihenfolge: Migration zuerst, dann Dateien (der Code arbeitet ohne Tabelle
unverändert weiter). Sicherung: `../WeConnect-Sicherungen/20261126-angebot-vorbelegung-benutzer/`.

## Nachtrag 26.11.2026 – Bereiche zugeklappt

Nutzerauftrag: „Persönliche Einstellungen: alle Bereiche zuklappen“ (alle Mandanten). Jede Gruppe ist ein `wc-accordion`
(geschlossen beim Öffnen der Seite); geöffnete Bereiche werden je Browser-Tab gemerkt und nach dem Speichern wieder
geöffnet; das Sprungziel `#offer-defaults` öffnet die Vorbelegung. Mandanten innerhalb der Vorbelegung als flache
Unterkarten (`wc-card`, Titel `uk-h5 uk-text-bold`), da Akkordeons nicht verschachtelt werden. Browser-Prüfung
(Desktop 1440 px, Mobil 390 px, kein Überlauf, keine JS-Fehler, neuer Tab wieder zugeklappt): Nachweise 6–9.
Stand Vorgängerpaket (lesend geprüft): hochgeladen, Migration 554 ausgeführt; Manifest `profil-bereiche-zuklappen-upload.json`.
