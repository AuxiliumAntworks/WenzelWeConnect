# Geräte-Registrierung je Mandantendomain (WebAuthn) – 23.11.2026

## Anlass
Auf `weconnect.wecombi-intermodal.com` meldete die Geräte-Registrierung: „The relying party ID is not a registrable
domain suffix of, nor equal to the current domain …“. Ursache (im Code belegt, Serverstand per Hash identisch):
`App\Auth\WebAuthn` setzte RP-ID und Origin fest auf `weconnect.wenzel-logistics.com`. Ein Browser lässt eine
fremde RP-ID nur zu, wenn sie zur aufgerufenen Domain gehört. Dasselbe galt für `weconnect.global-mind.at`.

## Entscheidungen (Nutzer 23.11.2026)
- Lösung „Gerät je Domain“: Ein Gerät gilt nur auf der Domain, auf der es registriert wurde.
- Alle Mandanten. Gemeinsamer Code, generisch über die eingetragenen Domains, keine mandantenspezifischen Zweige.

## Verhalten
- RP-ID = aufgerufener Host, wenn er als Einstiegsdomain (`app_tenants.entry_domain`) oder Zusatzdomain
  (`tenant_domains`) eingetragen ist; sonst wie bisher `weconnect.wenzel-logistics.com`. Origin = `https://<RP-ID>`.
- Geräte (`user_webauthn_credentials.rp_id`) und offene Geräteanträge (`device_registration_requests.rp_id`) speichern
  ihre Domain; `NULL` = bisherige Wenzel-Domain. Bestehende 7 Geräte gelten unverändert auf der Wenzel-Domain.
- Geräteprüfung beim Login, Login-Weiche („Geräte-Registrierung erforderlich“), Registrierungslink und Geräteantrag
  berücksichtigen nur Geräte der aufgerufenen Domain. Eine Registrierung kann die Domain zwischen Start und Abschluss
  nicht wechseln. Bei Freigabe übernimmt das Gerät die Domain des Antrags.
- Folge: Wer sich auf WeCombi bzw. GlobalMind mit Geräteprüfung anmelden muss, braucht dort ein eigenes registriertes
  Gerät. Der Registrierungslink gilt für die Domain, auf der ihn der Administrator erzeugt (unverändert
  `ApplicationUrlService::absoluteAdmin`, aktueller Host). Für ein WeCombi-Gerät den Link also auf der WeCombi-Domain
  erzeugen bzw. den Geräteantrag dort stellen.
- Ohne Migration 531 arbeitet der neue Code exakt wie bisher (feste Wenzel-RP-ID).
- Keine Oberflächenänderung. Die Geräteliste und die Antragsliste zeigen die Domain nicht an.

## Dateien
`app/Auth/WebAuthn.php`, `public/admin/device-verify/index.php`, `app/Services/LoginSessionService.php`,
`app/Services/DeviceRegistrationRequestService.php`, `app/Services/DevicePairingService.php`,
`app/Http/Controller/AuthenticationController.php`, Migration `531_webauthn_rp_per_domain.sql`,
Test `tests/webauthn_rp_per_domain_mariadb_test.php`. Uploadliste `webauthn-geraet-je-domain-upload.json`.

## Prüfungen (lokal, isolierte Arbeitskopie + isolierte MariaDB 10.11)
- Neu `webauthn_rp_per_domain_mariadb_test.php`: Verhalten vor 531 unverändert; 531 Vorschau/Anwendung/Wiederholung,
  Bestand bleibt `NULL`; RP-ID für Einstiegs-/Zusatzdomain, Groß-/Kleinschreibung, :443; unbekannte Hosts/Ports →
  bisherige RP-ID; echte P-256-Attestation: WeCombi-Link registriert mit WeCombi-RP, Wenzel-gebundener Schlüssel auf
  WeCombi abgelehnt, Domainwechsel in der Zeremonie abgelehnt, Wenzel speichert weiter `NULL`; Login-Weiche je Domain;
  Geräteantrag + Sysadmin-Freigabe übernehmen die Domain.
- Unverändert grün: `device_pairing_service_test`, `device_registration_requests_mariadb_test`,
  `user_login_services_test`, `device_registration_request_login_test`, `user_device_session_policy_test`,
  `sysadmin_device_policy_test`, `security_csrf_shared_test`, `composer check`.
- Bereits im unveränderten Stand rot (identischer Fehler, nicht durch dieses Paket): `monolith_growth_guard_test`,
  `router_declarative_permissions_test`, `device_registration_requests_http_test` („Sysadmin sees request“).
- Nicht durchgeführt: echte Browser-Registrierung mit Face ID/Touch ID auf den Produktivdomains (nur nach Upload möglich).

## NIS2 / Sicherheit
RP-Bindung bleibt streng: Origin und RP-Hash werden gegen genau die Domain geprüft, auf der die Zeremonie begonnen
hat; nur eingetragene Mandantendomains werden RP-ID (Host-Header allein genügt nicht). Kein geteilter Schlüssel
über Domains, keine Lockerung der CSP, keine `.well-known/webauthn`-Freigabe.

## Sicherung
`../WeConnect-Sicherungen/20261123-webauthn-domain/` (6 Dateien vor der Änderung, SHA256SUMS, README mit Rückweg).
Keine Datensicherung nötig (nur neue NULL-Spalten).
