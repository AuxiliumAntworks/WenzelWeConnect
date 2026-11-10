# Angebotsversand im Mandantenweg – Kundenportal (Paket C-II-a)

Stand 05.11.2026: lokal isoliert geprüft, hochgeladen, lesend nachgeprüft (20/20 Hashes, PHP-Syntax, Schalter produktiv aus, Fehlerlog ohne Befund) und im Wenzel-Kundenportal vom Nutzer abgenommen. Das Portal für weitere Mandanten bleibt bis zur gesonderten Freischaltung inaktiv. Konzept, Entscheidungen V1–V5 und Prüfstand: `_docs/mandantenfaehigkeit/paket-c2a-versand-konzept-2026-11-05.md`.

## Was sich ändert

- **Weitere Mandanten:** Der Kundenlink (`/angebot?link=…`) öffnet nach der Link-Prüfung das bestehende Kundenportal mit Download, Annehmen/Änderung/Ablehnen und Ansprechpartnern. Jeder Aufruf prüft den Link erneut (Ablauf, Widerruf, Mandantendomain). Gestaltung aus dem Mandantendesign; ohne eigene Werte Mandantenname, keine Links, kein Logo.
- **Wenzel (sofort nach Upload sichtbar):** Im Kundenportal ist die Schaltfläche „Angebot herunterladen“ im Kopf wieder sichtbar und „PDF herunterladen“ erscheint in der Primärfarbe; der Status „approved“ heißt „Freigegeben“. Sonst unverändert.
- Keine Migration, keine `.env`-Änderung. Die Schalter `TENANT_OFFER_DELIVERY` und `TENANT_PUBLIC_OFFER_LINKS` bleiben aus.

## Upload

Uploadliste mit SHA-256: `angebote-versand-c2a-upload.json` (20 Dateien). Zuerst `app/Tenancy/TenantOfferLinkGrant.php` und `app/Tenancy/TenantOfferPortalDesign.php`, dann die übrigen. Sicherung: `../WeConnect-Sicherungen/20261105-angebote-versand-c2a/`.

## Vor der Freischaltung für Global Mind (gesonderter Schritt)

Domain-Sperre `TenantDomain::enforceSetupLock` für `weconnect.global-mind.at`, Schalter, Mail-Konfiguration je Mandant (Migration 380, Bindung aktiv) und Versandweg von Global Mind, Portal-Design von Global Mind, Prüfliste „Texte mit Wenzel“. Details im Konzept.
