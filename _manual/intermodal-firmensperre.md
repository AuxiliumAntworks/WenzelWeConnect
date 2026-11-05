# Intermodal-Firmensperre (Schalter)

Stand 05.11.2026 – Schalter hochgeladen (5 Dateien, lesend hashgleich bestätigt, produktiv noch nicht
gesichtet). Nachtrag Navigationseintrag lokal geprüft, bereitgestellt, **nicht hochgeladen**.

## Erreichbarkeit (Nachtrag 05.11.2026)

Eintrag „Intermodal-Einstellungen“ in der Gruppe „Bausteine & Preise“ direkt vor
„Intermodal-Umschlagplätze“ – über `SettingsNavigationCatalog` gleichermaßen in der Einstellungsübersicht
`/system/settings/offers` und im Einstellungsmenü (Desktop/Mobil). Kein Geltungsbereich-Kennzeichen
(G/M), solange dazu keine Nutzerentscheidung vorliegt.

## Zweck

Intermodal-Leistungen dürfen grundsätzlich nur über eine anbietende Firma mit der Leistungsregel
„Nur Intermodal“ angeboten werden (Meldung: „Intermodal-Leistungen dürfen ausschließlich über eine
dafür konfigurierte Intermodal-Firma angeboten werden.“). Solange der Intermodal-Mandant nicht
betriebsbereit ist, kann diese Sperre über einen globalen Schalter aufgehoben werden, damit die
Bausteinkonfiguration möglich ist (Nutzerauftrag 05.11.2026).

## Bedienung

Einstellungen → Intermodal (`/system/settings/intermodal#company-lock`), Abschnitt
„Intermodal-Firmensperre“:

- **Gesperrt – nur über Intermodal-Firma** (Standard, auch bei fehlendem/ungültigem Wert)
- **Sperre aufgehoben – auch über andere Firmen**

Ändern dürfen nur aktive Sysadmins in ihrer eigenen Rollenansicht (kein Ansichtswechsel, keine
Impersonation). Andere Benutzer mit Seitenzugriff sehen den Zustand schreibgeschützt.

## Wirkung bei aufgehobener Sperre (Nutzerentscheidungen 05.11.2026)

- Aufgehoben wird nur die Richtung „Intermodal-Leistung bei Firma ohne Intermodal-Regel“, und zwar
  überall, wo diese Regel geprüft wird: Bausteine/Leistungsgruppen anlegen und speichern,
  Logistik-Übernahme, Firmenwechsel im Angebotsformular, PDF-Erzeugung/-Anhang und Mail-Entwurf.
- Unverändert gesperrt: Standardleistungen (Komplett-/Teilladung, Stückgut, Lager, See …) bei einer
  Intermodal-Firma.
- Die Angebotsprüfung zeigt weiterhin den roten Punkt „Falsches Unternehmen für Intermodal“.
- Gilt global für alle Mandanten und Angebote; keine mandantenspezifische Logik, keine automatische
  Rücknahme. Nach Betriebsbereitschaft wieder auf „Gesperrt“ stellen.

## Technik und Protokoll

- `App\Services\IntermodalCompanyLockOverride` – Schlüssel `offer_settings.offer_intermodal_company_lock_lifted`
  (nur `'1'` bei aktivem Datensatz hebt auf). Speichern in einer Transaktion mit erneuter
  `SysadminAccess`-Prüfung (Zeilensperre), Revisionsvergleich (veraltetes Formular → Hinweis) und
  atomarem Audit `settings.intermodal_company_lock.changed` (vorher/nachher). Fehlgeschlagenes Audit
  verwirft die Änderung.
- `OfferCompanyService::assertServiceScopeAllowsRows()` liest den Schalter nur, wenn tatsächlich eine
  Intermodal-Leistung auf eine Standardfirma trifft – im Normalfall keine zusätzliche Abfrage.
- Keine Migration, keine neue Route (bestehende POST-Route `/system/settings/intermodal`, Aktion
  `company_lock`), keine `.env`-/Cron-Änderung, kein neuer Menüpunkt.

## Prüfungen

- `php tests/intermodal_company_lock_override_test.php` (Standard gesperrt, Sysadmin/Superadmin/normaler
  Benutzer/gesperrtes Konto/Rollenentzug/Ansichtswechsel, Audit, Revisionskonflikt, fail closed,
  Gegenrichtung, Verdrahtung aller Aufrufer).
- Bestehend grün: `offer_company_service_scope_test`, `offer_companies_test`,
  `offer_block_previous_save_test`, `offer_pdf_attachment_service_test`, `sysadmin_device_policy_test`.
- Browser lokal (synthetische Webkopie): Speichern/Neuladen beider Zustände, Desktop 1440 px und Mobil
  390 px, fluchtende Feldpaare, kein horizontales Scrollen. Nachweise:
  `_manual/nachweise/intermodal-firmensperre-20261105/`.
- Nicht geprüft: produktive Darstellung nach Upload; Angebotsabläufe mit aufgehobener Sperre im
  Browser (durch Dienst-Test abgedeckt).

Uploadliste: `intermodal-firmensperre-upload.json`. Sicherung:
`../WeConnect-Sicherungen/20261105-intermodal-firmensperre/`.
