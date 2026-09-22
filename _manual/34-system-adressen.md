# 34 – Anwendungsadressen unter /system

Seit 22.09.2026 ist `/system` das URL-Präfix der angemeldeten Anwendung. Beispielsweise wird `/admin/offers/?scope=mine` zu `/system/offers/?scope=mine`. Die Umstellung umfasst Menüs, Formulare, AJAX-Aufrufe, interne Links in neu erzeugten Nachrichten, Anmeldung, 2FA und Geräteprüfung. Öffentliche Angebotslinks, `/mail`, `/anfrage`, Cron- und Webhook-Pfade bleiben eigenständige Endpunkte.

## Kompatibilität und Zugriff

Alte `/admin`-Adressen werden vor Session- und Formularverarbeitung mit HTTP **307** auf `/system` weitergeleitet. Die HTTP-Methode und ein vorhandener POST-Body bleiben dadurch beim Client erhalten. Querystrings werden unverändert übernommen, einschließlich Mandant, Filter, OAuth-State und URL-Kodierung. `Cache-Control: no-store` verhindert dauerhaft gespeicherte Weiterleitungen. Alte physische `index.php`-Adressen werden auf ihre Verzeichnisadresse normalisiert. Es erfolgt keine Verarbeitung oder Speicherung eines Formulars vor der Weiterleitung.

Alle bisherigen deklarativen Routen behalten Zugriffsregel, Controller und Mandantenfreigabe. Die bisher physisch ausgeführten Login-, Passwort-, 2FA-, Geräteprüfungs- und Browser-Testzugänge werden über `DirectAuthenticationController` mit den bestehenden Session-, CSRF- und Drosselungsprüfungen aufgerufen. Alte gespeicherte Rücksprungziele nach Anmeldung werden auf das neue Präfix normalisiert. Rollen wie Sysadmin/Superadmin werden durch die URL-Umstellung nicht umbenannt oder geändert.

Technische Quellverzeichnisse (`app/Admin`, `public/admin`, `public/assets/admin`) behalten ihre Namen. Das sind Implementierungs- bzw. Assetpfade, keine Bezeichnung des Anwendungsbereichs. `public/admin` enthält weiterhin Kompatibilitätseinstiege und die wiederverwendeten Authentifizierungsdateien; beim Deployment nicht entfernen.

## Microsoft-Rückrufadressen

Die drei bereits registrierten Entra-Redirect-URIs bleiben absichtlich unverändert:

- `/admin/login/microsoft/callback`
- `/admin/leads/microsoft/callback`
- `/admin/settings/mail/oauth/callback`

Microsoft darf diese bisherigen Adressen weiterhin aufrufen; die Anwendung leitet zum entsprechenden `/system`-Controller weiter. Für den Tokenaustausch wird dieselbe bisher registrierte `redirect_uri` verwendet. Bestehende App-Registrierungen müssen deshalb für dieses Deployment nicht geändert werden. Die Redirect-URIs in Entra nicht isoliert auf `/system` umstellen oder die bisherigen Einträge löschen. Eine spätere Umstellung dieser Integrationsadressen muss Konfiguration und Code gemeinsam ändern und Anmeldung sowie Kalender-/Mail-Verbindungen mit Microsoft prüfen.

## Deployment

1. Gesamtes zusammengehöriges Änderungspaket aus `app/`, `public/` und beiden `.htaccess`-Dateien gemeinsam ausliefern. Ein isoliertes Menü- oder CSS-Update reicht nicht.
2. Bei Apache die vorhandene Rewrite-Konfiguration beibehalten; beide Document-Root-Varianten unterstützen `/system`. Bei vorgeschaltetem Nginx/Proxy etwaige auf `/admin` beschränkte Routing-/Zugriffsregeln auch auf `/system` anwenden. Alte Pfade müssen die Anwendung weiterhin erreichen können.
3. PHP-OPcache im üblichen Deploymentablauf erneuern. Geänderte JavaScript-Dateien erhalten aktualisierte Assetversionen.
4. `/system/login/`, Passwortanmeldung, einen alten Angebotslink mit Querystring sowie einen gültigen Formular-POST prüfen. Mandant und Berechtigung müssen unverändert wirken. Danach Microsoft-Anmeldung und persönliche/System-Mail-Verbindungen prüfen.

Keine Datenbankmigration und keine neuen Secrets erforderlich. Bereits gespeicherte Links bleiben über die Kompatibilitätsweiterleitung erreichbar. Für einen Rückbau das komplette vorherige Codepaket zusammenhängend wiederherstellen; neue `/system`-Lesezeichen sind in einer alten Version ohne diesen Router nicht verfügbar. Die Umstellung wurde lokal vorbereitet, nicht auf dem Produktivserver bereitgestellt.

## Regression

`php tests/system_url_test.php` prüft Pfad-/Query-Erhaltung, technische Assetpfade, Rücksprungziele und die Authentifizierungsrouten einschließlich CSRF. `python3 tests/system_url_http_test.py` prüft GET/HEAD/POST-Weiterleitungen, Anmeldung und geschützte Listen ausschließlich gegen die markierte synthetische lokale Instanz. Zusätzlich laufen die bestehenden Router-, Mandanten-, CSRF-, OAuth- und Navigationstests mit `/system`.

Verifikation am 22.09.2026: 592 PHP-Dateien und 72 JavaScript-Dateien syntaktisch geprüft; 16 gezielte PHP-Regressionen bestanden. Der Vergleich aller 694 bisherigen Routendefinitionen bestätigt unveränderte Zugriffsregeln und Mandantenfreigaben. HTTP-Regression sowie Browser-Regression der Angebotsdetailnavigation bestanden. Der separate bestehende `navigation_panel_browser_test.js` endet beim Sichtbarwerden des Kunden-Menüs nach Hover in einem Timeout; dieser vollständige Menü-Hover-Lauf ist damit nicht erfolgreich bestätigt.
