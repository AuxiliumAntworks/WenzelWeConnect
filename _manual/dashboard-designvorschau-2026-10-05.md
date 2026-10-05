# Dashboard-Designvorschau für globale Sysadmins

Stand: 05.10.2026. Nutzerentscheidung: Designvorschau über die vorhandene Mandantenauswahl; kein echter Arbeitsmandantenwechsel. Lokal geprüft, Paket im normalen Projektordner bereitgestellt. Upload durch den Nutzer und Abnahme im Zielsystem sind noch offen.

## Bedienung nach Upload

1. Als aktiver globaler Sysadmin `/system` aufrufen und normal neu laden.
2. Oben in der Kopfzeile auf das Arbeitsmandantenkürzel, derzeit **WZ**, klicken.
3. Unter **Designvorschau** beispielsweise **Global Mind · Vorschau** oder **WeCombi · Vorschau** auswählen.
4. Der Hinweis **Designvorschau · …** nennt das verwendete Designprofil. Das Kürzel oben bezeichnet weiterhin den echten Arbeitsmandanten. Angezeigt werden weiterhin die bisherigen Dashboarddaten einschließlich systemweiter Übersichten; diese sind keine Daten des Vorschau-Mandanten.
5. Über **Designvorschau beenden** zum normalen Dashboard zurückkehren. Auch jeder reguläre Link auf eine andere Seite beendet die Vorschau.

Die Vorschau verwendet die gespeicherten effektiven Designparameter einschließlich Grundwertvererbung und geschützter Medien. Fehlende eigene Werte stammen aus dem Grundwertprofil. Identische Profile können identisch aussehen. Änderungen am Design erfolgen weiterhin auf den vorhandenen Einstellungsseiten mit ihren Mandantenreitern. Es gibt keine Speicherung oder operative Aktivierung durch einen Vorschauaufruf.

## Uploadumfang und Reihenfolge

Nur diese sieben Laufzeitdateien an ihren gleichnamigen Pfaden unter `httpdocs` hochladen. Manifest mit SHA-256: `dashboard-designvorschau-upload.json`. Keine Tests, lokalen Vorschau-Router, Datenbankdateien oder Zugangsdaten hochladen.

1. `app/Tenancy/TenantDashboardDesignPreview.php` – neu
2. `app/Views/dashboard/design-preview-notice.php` – neu
3. `app/Tenancy/TenantDesignParameterContext.php`
4. `app/Views/dashboard/index.php`
5. `app/Views/tenancy/workspace-switch.php`
6. `app/Views/TenantWorkspaceRenderer.php`
7. `app/Http/Controller/DashboardController.php`

Vor dem Upload die fünf bisherigen Serverdateien sichern. Bestehende Serverbasen wurden am 05.10.2026 lesend per SHA-256 bestätigt; neue Pfade waren nicht vorhanden. Bei zwischenzeitlichen Fremdänderungen zuerst erneut abgleichen. Die vorbereiteten Dateien liegen im normalen Projektordner, nicht ausschließlich in einem temporären Paket. Benutzer laden selbst hoch.

Keine neue Migration und kein neuer Aktivierungsbefehl. Voraussetzungen sind die bereits vorhandenen Designparameter (Migration 381, importiertes Grundwertprofil, `TENANT_DESIGN_PARAMETERS=1`) und die vorhandene Mandantenauswahl (`TENANT_WORKSPACE_UI=1`). Die Designseiten waren im Zielsystem erreichbar. Keine Änderungen an `.env`, Mitgliedschaften, Microsoft-Rechten, Mailfreigaben, `access_enabled` oder Arbeitsbereichsfreigaben erforderlich.

## Berechtigungen und technische Begrenzung

Die gemeinsame Live-Prüfung `SysadminAccess` wird in der Auswahlabfrage und vor dem Rendern verwendet. Keine Einzelmitgliedschaft oder Hilfsgrants. Normalbenutzer, reine Superadmins, gesperrte Konten und entzogene Sysadminrollen erhalten keinen Vorschauzugriff. Bewusster Rollenansichtswechsel und Impersonation sperren die Vorschau. Ungültige Vorschauparameter werden abgewiesen. Vorschauantworten tragen `Cache-Control: private, no-store`.

Dashboarddaten werden unverändert vor Eintritt in den Designkontext geladen. Nur das Rendern erfolgt im vorhandenen `TenantDesignParameterContext`, der auch nach Ausnahmen zurückgesetzt wird. Keine neue Route: optionaler Leseparameter `design_preview` an `/system`. Kein Formularspeichern und keine neue Sitzungsauswahl. Echte Mandantenwechsel behalten ihre bestehenden CSRF-, Signatur-, Kontext- und Betriebsprüfungen.

## Prüfung und offene Abnahme

- Isolierte MariaDB-Regression mit aktiver Sysadminrolle ohne Mitgliedschaft, normalen Benutzern, Superadmin, Sperre/Rollenentzug, Ansichtswechsel/Impersonation, ungültigen Parametern, Featureabschaltung und unveränderten Sitzungs-/Freigabedaten bestanden.
- Echte Layout-Werte, eigener Medien-Scope, Grundwertvererbung, Wechsel zwischen zwei Profilen und Kontextbereinigung geprüft. Bestehende Workspace- und Submenütests sowie PHP-Syntax bestanden.
- Gemeinsame Mandantenauswahl `wc-tenant-menu`/`wc-tenant-dropdown`, vorhandene `wc-button`-Buttons und `wc-section` für den dauerhaften Hinweis verwendet. Keine CSS-/JavaScript-Änderung und deshalb keine neue Assetversion nötig.
- Vollständige echte Dashboard-View mit synthetischen Daten lokal auf 1440px Desktop und 390px Mobil visuell geprüft: Auswahl, Hinweis, lange Namen, Bestandsbereiche, Vorschauwechsel und Beenden. Keine horizontale Dokumentüberbreite. Produktive Logos und aktuelle Daten waren nicht Teil dieser isolierten Sichtprüfung; Medien-Scope ist technisch geprüft.
- **Offen:** Upload der sieben Dateien; danach normale Neuladung, Global-Mind-/WeCombi-Farben und Logos mit den gespeicherten Profilen vergleichen, Kürzel/aktiver Arbeitsmandant und Bestandsdaten kontrollieren, Auswahl/Beenden auf Desktop/Mobil prüfen. Kein produktiver Schreibtest oder Mailversand nötig. Bis dahin keine produktive Fertigmeldung.

Die umfassende Global-Mind-/WeCombi-Betriebsfreigabe und der separate Exchange-Senden-als-Nachweis gehören nicht zu diesem Paket und werden dadurch nicht erledigt.

## Rückweg

Die fünf gesicherten Bestandsdateien wiederherstellen, zuerst den DashboardController und den TenantWorkspaceRenderer. Die beiden neuen, dann unreferenzierten Dateien können zunächst liegen bleiben. Keine Datenbank zurückspielen und keine bestehenden Featureflags global abschalten. Das Paket schreibt keine Fach- oder Konfigurationsdaten. Zwischenzeitliche fremde Dateiänderungen vor einem Rückbau berücksichtigen.
