# Ein Mandant je Benutzer (09.11.2026)

## Nutzerentscheidungen 09.11.2026
- Getrennte Benutzer je Unternehmen; ein Benutzer gehört genau einem Mandanten.
- Global-Mind-Zweitmitgliedschaften von w.moritz@wenzel-logistics.com, mpink, agoedl, jkaltzin entfernen.
- Die Mandantenrolle wird im Benutzerformular gesetzt, als eigenes Feld „Rolle im Mandanten“ (nicht aus der globalen Rolle abgeleitet).

## Änderungen
- **Benutzerformular** (`app/Views/users/tenant-assignment.php`, `user-tenant-assignment.js`): Abschnitt „Mandant“ mit den
  Pflichtfeldern „Mandant“ und „Rolle im Mandanten“ (zweispaltig, mobil einspaltig; Rollen nur des gewählten Mandanten).
  Ersetzt „Zulässige Mandanten“ und „Hauptmandant“. Bestehende Doppelmitgliedschaften werden als Hinweis angezeigt und
  beim Speichern auf den gewählten Mandanten reduziert. Pflichtfeldfehler nach gemeinsamem Muster (roter Rand,
  Meldung am Feld, Sprung/Fokus). Die globalen „Rollen“ bleiben unverändert.
- **Server** (`UserTenantAssignment::assign`): genau ein aktiver Mandant; der gewählte wird aktiv und Startmandant, andere
  aktive Mitgliedschaften werden deaktiviert (dortige Rollen bleiben gespeichert, ohne Wirkung). Rolle muss zum Mandanten
  gehören; Versionsschutz für Zuordnung und Rolle; Audit in `tenant_user_assignment_audit` (inkl. Rollen).
  Formulare, die vor dem Upload geöffnet wurden (`allowed_tenants[]`): mit genau einem Mandanten angenommen (Rolle
  unverändert), mit mehreren abgelehnt („Seite neu laden“).
- **Sysadmin-Ziel**: nur Startmandant, keine Mitgliedschaft oder Rolle (globale Sysadmin-Regel); Rollenfeld entfällt.
- **Mitgliedschaftsseite** (`TenantMembershipAdministration`): Aktivieren eines zweiten Mandanten wird abgelehnt;
  Rollenänderungen der bestehenden Mitgliedschaft bleiben möglich.
- **Microsoft-Zuordnung** im Benutzerformular folgt dem gewählten Mandanten.

## Reihenfolge
1. Dateien laut `benutzer-ein-mandant-upload.json` hochladen.
2. `_manual/benutzer-ein-mandant-bereinigung-2026-11-09.sql` ausführen (Kontrollabfrage ohne Ergebnis).
3. Benutzer j.kaltzin@wecombi-intermodal.com: Mandant WeCombi, Rolle im Mandanten „Innendienst“ speichern.

## Nachweis und Grenzen
Siehe Uploadliste; Screenshots unter `_manual/nachweise/benutzer-ein-mandant-20261109/`. Die vollständige Benutzerseite
und die Mitgliedschaftsseite wurden nicht im Browser geprüft (lokale Testinstanz defekt). Sicherung:
`../WeConnect-Sicherungen/20261109-benutzer-ein-mandant/`.
