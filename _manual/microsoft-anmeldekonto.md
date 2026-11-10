# Microsoft-Anmeldekonto für Konten mit freigegebenem Postfach (09.11.2026)

Stand 09.11.2026: hochgeladen (11 Dateien hashgleich). Produktiv bestätigt für Justyna Kaltzin (#30: Anmeldung auf der
WeCombi-Domain, Wenzel-Domain unverändert, Konten verknüpft). **Offen:** Anja Gödl (#31, Feld noch leer) und Postfachbindung.
Uploadliste: `microsoft-anmeldekonto-upload.json`. Sicherung: `../WeConnect-Sicherungen/20261109-microsoft-anmeldekonto/`.
Nachweise: `nachweise/microsoft-anmeldekonto-20261109/`.

## Anlass (produktiv lesend festgestellt, 09.11.2026)

Anja Gödl konnte sich auf `weconnect.wecombi-intermodal.com` nicht mit ihrem WeCombi-Konto (#31,
`a.goedl@wecombi-intermodal.com`) anmelden. `a.goedl@wecombi-intermodal.com` ist laut Nutzer ein freigegebenes Postfach
ihres Microsoft-Kontos `a.goedl@wenzel-logistics.com` und hat keine eigene Microsoft-Anmeldung.

- Audit 14:51:33: `login.microsoft_failed` „Für dieses Konto ist auf dieser Domain kein Arbeitsmandant freigegeben.“
  Zur selben Sekunde wurde beim **Wenzel-Konto #5** die Microsoft-Anmeldung `a.goedl@wenzel-logistics.com` eingetragen.
- Ursache: Die Microsoft-Anmeldung sucht das Konto zur Adresse, die Microsoft für die angemeldete Person meldet
  (`/me`), und nahm den ersten Treffer. Das war #5, und #5 hat bei WeCombi keinen Arbeitsmandanten. Konto #31 war über
  Microsoft nicht erreichbar.
- Justyna Kaltzin (#30, `j.kaltzin@wecombi-intermodal.com`, ebenfalls freigegebenes Postfach laut Nutzer) hatte sich
  noch nie bei WeCombi angemeldet. Für sie gilt dasselbe.

## Nutzerentscheidungen 09.11.2026

| Frage | Entscheidung |
| --- | --- |
| Grundregel | Es bleibt bei einem Benutzer je Mandant (`benutzer-ein-mandant.md`). Gelöst wird nur, dass sich eine Person mit ihrem Wenzel-Microsoft-Zugang bei WeCombi anmeldet und dort das freigegebene Postfach bindet. |
| Eigenständige Postfächer | Bleiben unverändert (z. B. `w.moritz@wecombi-intermodal.com` mit eigener Anmeldung). |
| Zuordnung | Neues Feld „Microsoft-Anmeldekonto“ im Benutzerformular, Abschnitt „Mandant“ |
| Bearbeiten | Nur aktive globale Sysadmins; für andere unsichtbar |
| Betroffene Konten | Anja Gödl (#31) und Justyna Kaltzin (#30): jeweils die Wenzel-Adresse eintragen |

## Verhalten

- **Feld:** „Microsoft-Anmeldekonto“ im bestehenden Raster (`wc-form-grid`) neben „Mandant“/„Rolle im Mandanten“,
  mobil einspaltig. Hilfetext: „Leer: Anmeldung mit der E-Mail-Adresse des Benutzers.“ Gespeichert wird in der
  vorhandenen Spalte `users.m365_email`, die die Microsoft-Anmeldung schon auswertet und bei jeder Anmeldung
  aktualisiert. Es gibt **keine Migration**.
- **Prüfungen beim Speichern:** gültige E-Mail-Adresse und für die Microsoft-Anmeldung freigegebene Domain
  (`auth_m365_allowed_domains`). Sysadmin-Live-Prüfung innerhalb der Transaktion, gesperrt bei Ansichtswechsel und
  Impersonation. Versionsschutz gegen zwischenzeitliche Änderungen. Dieselbe Adresse darf nicht zwei aktiven Konten
  desselben Mandanten gehören; Konten ohne Mitgliedschaft (Sysadmin) prüfen gegen alle. Fehler stehen am Feld (roter
  Rand, `aria-invalid`), Eingaben bleiben erhalten, das gesamte Speichern wird zurückgerollt. Unverändert gesendete
  Werte werden weder geprüft noch geschrieben. Protokoll: `user.microsoft_login_account_changed` mit altem und neuem
  Wert.
- **Anmeldung:** Liefert die Microsoft-Adresse genau ein aktives Konto, bleibt alles wie bisher. Bei mehreren Konten
  entscheidet dieselbe Mandantenprüfung wie bei der Anmeldung (`TenantLoginAccess::allows`) für die aufgerufene Domain:
  Auf der WeCombi-Domain wird #31 gewählt, auf der Wenzel-Domain #5. Bleiben mehrere zulässig oder keines, gilt das
  Konto, dessen eigene E-Mail-Adresse die Microsoft-Adresse ist. Danach laufen Mandantenprüfung, Geräteprüfung und MFA
  unverändert. Ist die Zuordnung mehrdeutig (zwei zulässige Konten, keines mit eigener Adresse), wird die Anmeldung mit
  einer Meldung abgelehnt statt willkürlich ein Konto zu wählen.
- **Verknüpfte Konten:** Das Wechsel-Icon wählt bei Microsoft das hinterlegte Anmeldekonto vor (`login_hint`). Ohne
  Microsoft-Anmeldung bleibt die Kontoadresse.
- **Postfach binden:** Ist Anja als #31 angemeldet, verbindet sie unter „Microsoft verbinden“ ihren Wenzel-Zugang. Das
  freigegebene Postfach `a.goedl@wecombi-intermodal.com` wird dort wie andere freigegebene Postfächer ausgewählt.
  Dieser Ablauf ist unverändert. Eine Microsoft-Verbindung ist je WeConnect-Benutzer eindeutig
  (`uq_user_m365_connection_identity`: Benutzer, Microsoft-Mandant, Microsoft-Benutzer), daher kann #31 denselben
  Microsoft-Zugang wie #5 verbinden. Die Versandfreigabe des Postfachs für WeCombi richtet sich wie bisher nach den
  Absenderfreigaben je Mandant.

## Nach dem Upload (durch einen Sysadmin, keine SQL)

1. Benutzer #31 (`a.goedl@wecombi-intermodal.com`) öffnen und im Feld „Microsoft-Anmeldekonto“
   `a.goedl@wenzel-logistics.com` eintragen, speichern.
2. Benutzer #30 (`j.kaltzin@wecombi-intermodal.com`) öffnen, `j.kaltzin@wenzel-logistics.com` eintragen, speichern.
3. Anja meldet sich auf `https://weconnect.wecombi-intermodal.com` mit Microsoft (`a.goedl@wenzel-logistics.com`) an.
   Erwartet: Anmeldung als WeCombi-Konto (Geräteprüfung wie bei jeder Erstanmeldung).
4. Optional: Im Wenzel-Profil die Verknüpfung mit WeCombi erneut starten.

## Prüfungen (lokal)

- `tests/microsoft_login_account_mariadb_test.php` (neu, isolierte MariaDB 10.11, native Prepares, Produktiv-`sql_mode`):
  Ausgangsbefund, Eingabeprüfung, Recht, Versionsschutz, Domainwahl Wenzel/WeCombi/fremd/ohne Domain, gesperrtes Konto,
  entzogene Mitgliedschaft, Eindeutigkeit, Mehrdeutigkeit, Leeren und Kontovorauswahl. Gegenprobe: Mit dem alten
  `MicrosoftLoginService` bzw. `AccountLinkService` schlägt der Test an der jeweiligen Stelle fehl.
- `tests/support/user_microsoft_login_editor_cases.php` (in `user_primary_tenant_mariadb_test.php`): vollständiger
  Speicherweg des Benutzerformulars mit Nicht-Sysadmin (abgelehnt, Rollback), Fehler am Feld, Speichern, Protokoll,
  Neuladen, unveränderter Wert, veralteter Stand und Ansicht.
- 15 betroffene Bestandstests vorher und nachher gleich. Fünf waren schon im Ausgangsstand rot:
  `contact_user_email_duplicate_test`, `external_access_allowed_removal_test`, `router_declarative_permissions_test`,
  `totp_secret_encryption_test` und `monolith_growth_guard_test` (styles.php).
- `composer check` grün; Grafikrichtlinien-Check mit 468 Signalen wie im Ausgangsstand, kein Treffer im geänderten Teil.
- Browser (Chromium, 1440 und 390 px): Prüfseite mit dem echten Abschnitt `app/Views/users/tenant-assignment.php` und
  echten Stylesheets. Geprüft: befüllt, leer, Fehler mit langer Adresse, Sysadmin-Ziel. Feldpaare fluchten, kein
  seitliches Überlaufen.

## Offen / nicht geprüft

- Vollständige Benutzerseite und echte Microsoft-Anmeldung im Browser: lokal nicht möglich (keine Microsoft-Anbindung,
  gemeinsame Web-Testinstanz wird von anderen Sitzungen genutzt). Die Abnahme erfolgt über die Schritte oben.
- Rücksprung-Check: Die Seite `/system/users/edit` wurde nur im Abschnitt „Mandant“ geändert; Seitenkopf und
  Rücksprung sind unberührt (nicht im Browser geprüft).
- Hinweis zum vorgeschlagenen zweiten Hilfesatz („Für freigegebene Postfächer das persönliche Microsoft-Konto der
  Person eintragen“): nicht übernommen, weil `_docs/grafik-und-designregeln.md` („Implementierungsregeln“) reine
  Bedienhinweise ausschließt. Auf Wunsch ergänzbar.

### NIS2

Betroffen: Zugriffsschutz (welcher Microsoft-Zugang welches Konto öffnet) und Protokollierung. Maßnahmen: Bearbeiten nur
durch aktive Sysadmins mit Live-Prüfung in der Transaktion, Eindeutigkeit je Mandant, Ablehnung mehrdeutiger
Anmeldungen, unveränderte Mandanten-, Geräte- und MFA-Prüfung nach der Kontowahl, Audit jeder Änderung. Die Zuordnung
gewährt keinen Zugang, den die Mandantenprüfung nicht ohnehin erlaubt. Keine NIS2-Konformität behauptet.
